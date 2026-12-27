<?php

declare(strict_types=1);

namespace Modules\VenueBookings\Tests\Feature;

use App\Domain\PeriodActivities\ValueObjects\ActivityPeriod;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Carbon\CarbonImmutable;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Livewire\Livewire;
use Modules\VenueBookings\Application\DTOs\CreateBookingDTO;
use Modules\VenueBookings\Application\DTOs\MoveBookingDTO;
use Modules\VenueBookings\Application\Services\BookingServiceInterface;
use Modules\VenueBookings\Console\Commands\CompletePastBookingsCommand;
use Modules\VenueBookings\Domain\Exceptions\BookingNotEndedException;
use Modules\VenueBookings\Domain\Exceptions\SlotUnavailableException;
use Modules\VenueBookings\Filament\Resources\BookingResource;
use Modules\VenueBookings\Filament\Resources\BookingResource\Pages\CreateBooking;
use Modules\VenueBookings\Filament\Resources\BookingResource\Pages\EditBooking;
use Modules\VenueBookings\Infrastructure\Activity\BookingActivitySource;
use Modules\VenueBookings\Infrastructure\PeriodTotals\BookingPeriodTotalsSource;
use Modules\VenueBookings\Infrastructure\Persistence\Eloquent\Models\BookingModel;
use Modules\VenueBookings\Infrastructure\Persistence\Eloquent\Models\OperatingScheduleModel;
use Modules\VenueBookings\Tests\Support\MakesBookings;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Modules\InteractsWithModulePanel;
use Tests\Support\Modules\ModuleTestCase;

/**
 * The hours of a space are free text, and PostgreSQL takes and gives back `24:00:00`: what is stored is always
 * read, and `24:00` as an end is the same moment as `00:00` (venue-booking#216).
 */
final class BookingsUntilMidnightTest extends ModuleTestCase
{
    use InteractsWithModulePanel;
    use MakesBookings;

    private const string DAY = '2026-11-10';

    protected ?string $moduleName = 'venue-bookings';

    protected bool $autoEnableModule = true;

    private UserModel $member;

    protected function setUp(): void
    {
        parent::setUp();

        $this->registerOnAdminPanel([BookingResource::class]);
        $this->app->make(Kernel::class)->registerCommand($this->app->make(CompletePastBookingsCommand::class));
        Notification::fake();
        $this->setUpRoom();
        config()->set('modules.settings.venue-bookings.min_advance_minutes', 0);
        config()->set('modules.settings.venue-bookings.max_future_days', 30);
        config()->set('modules.settings.venue-bookings.auto_complete_enabled', true);
        config()->set('modules.settings.venue-bookings.auto_complete_after_hours', 1);
        config()->set('modules.settings.venue-bookings.predefined_fields', []);
        config()->set('modules.settings.venue-bookings.custom_fields', []);
        $this->travelTo(CarbonImmutable::parse(self::DAY.' 09:00', self::VENUE_TIMEZONE));
        $this->member = UserModel::factory()->create();
    }

    public function test_a_block_until_midnight_is_offered_and_taken_once_booked(): void
    {
        $this->openInBlocks(['18:00', '24:00']);

        $this->assertSame([['18:00', '24:00', true]], $this->slots());

        $this->stored('confirmed');

        $this->assertSame([['18:00', '24:00', false]], $this->slots());
    }

    /** What a page of slots could read before, it still does */
    #[DataProvider('writtenOtherwise')]
    public function test_hours_written_otherwise_never_break_the_slots(string $open, string $close): void
    {
        $this->openInBlocks([$open, $close], ['18:00', '20:00']);

        $this->assertCount(2, $this->slots());
    }

    /** @return iterable<string, array{string, string}> */
    public static function writtenOtherwise(): iterable
    {
        yield 'a dot at the opening' => ['9.00', '14:00'];
        yield 'a dot at the closing' => ['09:00', '14.00'];
        yield 'the same hour in two ways' => ['09:00', '9.00'];
        yield 'the whole day' => ['00:00', '24:00'];
    }

    #[DataProvider('midnights')]
    public function test_the_staff_book_a_block_until_midnight_in_the_panel(string $midnight): void
    {
        $this->openInBlocks(['18:00', '24:00']);
        $this->actingAs(UserModel::factory()->admin()->create());

        Livewire::test(CreateBooking::class)
            ->fillForm(['resource_id' => $this->room->id, 'user_id' => $this->member->id, 'date' => self::DAY, 'start_time' => '18:00', 'end_time' => $midnight])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertSame($midnight, BookingModel::query()->sole()->end_time);
        $this->assertSame([['18:00', '24:00', false]], $this->slots());
    }

    /** @return iterable<string, array{string}> */
    public static function midnights(): iterable
    {
        yield 'as the block says it' => ['24:00'];
        yield 'as a clock does' => ['00:00'];
    }

    public function test_a_member_books_a_block_until_midnight_on_the_website(): void
    {
        $this->openInBlocks(['18:00', '24:00']);

        $this->actingAs($this->member)
            ->post(route('bookings.store'), ['resource_id' => $this->room->id, 'date' => self::DAY, 'start_time' => '18:00', 'end_time' => '24:00'])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('bookings.my-bookings'));

        $this->assertSame('24:00', BookingModel::query()->sole()->end_time);
    }

    public function test_hourly_slots_until_midnight_are_booked_with_either_midnight(): void
    {
        $this->openBy('time_slots', ['20:00', '24:00']);

        foreach (['24:00', '00:00'] as $midnight) {
            $booked = $this->service()->createBookingAsStaff(new CreateBookingDTO($this->room->id, $this->member->id, self::DAY, '22:00', $midnight));
            $this->assertSame($midnight, $booked->endTime);
            BookingModel::query()->delete();
        }
    }

    public function test_a_stored_booking_until_midnight_is_on_the_calendar_until_midnight(): void
    {
        $this->stored('confirmed');

        $this->getJson(route('bookings.api.events', ['resource_id' => $this->room->id, 'start' => '2026-11-01', 'end' => '2026-11-30']))
            ->assertOk()
            ->assertJsonFragment(['start' => '2026-11-10T18:00', 'end' => '2026-11-11T00:00']);
    }

    public function test_it_is_among_the_bookings_of_whoever_made_it_and_opens(): void
    {
        $booking = $this->stored('confirmed');
        $this->actingAs($this->member);

        $this->get(route('bookings.my-bookings'))
            ->assertOk()
            ->assertInertia(static fn (AssertableInertia $page): AssertableInertia => $page->where('bookings.0.end_time', '24:00')->etc());
        $this->getJson(route('bookings.api.show', ['booking' => $booking]))->assertOk()->assertJsonFragment(['end_time' => '24:00']);
    }

    #[DataProvider('statuses')]
    public function test_only_its_notes_are_saved(string $status): void
    {
        $booking = $this->stored($status);
        $this->actingAs(UserModel::factory()->admin()->create());

        Livewire::test(EditBooking::class, ['record' => $booking])
            ->fillForm(['admin_notes' => 'Trajeron sus mesas'])
            ->call('save')
            ->assertHasNoFormErrors();

        $stored = BookingModel::query()->findOrFail($booking);
        $this->assertSame('Trajeron sus mesas', $stored->admin_notes);
        $this->assertSame('24:00', $stored->end_time);
    }

    /** @return iterable<string, array{string}> */
    public static function statuses(): iterable
    {
        yield 'confirmed' => ['confirmed'];
        yield 'completed' => ['completed'];
    }

    public function test_it_is_completed_by_itself_once_midnight_and_the_margin_have_passed(): void
    {
        $booking = $this->stored('confirmed');
        $other = $this->makeBooking('confirmed', $this->member, self::DAY, '10:00', '12:00')->id;

        $this->travelTo(CarbonImmutable::parse('2026-11-11 00:59', self::VENUE_TIMEZONE));
        $this->assertSame(0, Artisan::call(CompletePastBookingsCommand::class));
        $this->assertSame(['confirmed', 'completed'], [$this->statusOf($booking), $this->statusOf($other)]);

        $this->travelTo(CarbonImmutable::parse('2026-11-11 01:00', self::VENUE_TIMEZONE));
        $this->assertSame(0, Artisan::call(CompletePastBookingsCommand::class));
        $this->assertSame('completed', $this->statusOf($booking));
    }

    public function test_it_counts_in_the_activity_at_midnight_and_in_the_totals_of_its_day(): void
    {
        $booking = $this->stored('completed');

        $facts = $this->app->make(BookingActivitySource::class)->facts($booking);
        $this->assertCount(1, $facts);
        $this->assertSame(CarbonImmutable::parse('2026-11-11 00:00', self::VENUE_TIMEZONE)->getTimestamp(), $facts[0]->occurredAt->getTimestamp());

        $zone = new DateTimeZone(self::VENUE_TIMEZONE);
        $totals = $this->app->make(BookingPeriodTotalsSource::class)->totals(new ActivityPeriod(new DateTimeImmutable('2026-11-10', $zone), new DateTimeImmutable('2026-11-11', $zone)));
        $this->assertSame([1, 1], [$totals[0]->count, $totals[1]->count]);
    }

    public function test_it_takes_up_the_space_until_midnight_and_not_after(): void
    {
        $this->openBy('time_slots', ['00:00', '24:00']);
        $this->stored('confirmed');

        $next = $this->service()->createBookingAsStaff(new CreateBookingDTO($this->room->id, $this->member->id, '2026-11-11', '00:00', '01:00'));
        $this->assertSame('00:00', $next->startTime);

        $this->expectException(SlotUnavailableException::class);
        $this->service()->createBookingAsStaff(new CreateBookingDTO($this->room->id, $this->member->id, self::DAY, '23:00', '24:00'));
    }

    /** A completed booking with the same moment written otherwise has not moved, and midnight has to have passed */
    public function test_a_completed_booking_until_midnight_is_corrected_with_the_same_rule(): void
    {
        $booking = $this->stored('completed');

        $same = $this->service()->moveBookingAsStaff(new MoveBookingDTO($booking, $this->room->id, self::DAY, '18:00', '00:00'));
        $this->assertSame('00:00', $same->endTime);

        $this->travelTo(CarbonImmutable::parse('2026-11-11 00:00', self::VENUE_TIMEZONE));
        $this->assertSame('24:00', $this->service()->moveBookingAsStaff(new MoveBookingDTO($booking, $this->room->id, self::DAY, '19:00', '24:00'))->endTime);

        $this->travelTo(CarbonImmutable::parse(self::DAY.' 23:59:59', self::VENUE_TIMEZONE));
        $this->expectException(BookingNotEndedException::class);
        $this->service()->moveBookingAsStaff(new MoveBookingDTO($booking, $this->room->id, self::DAY, '17:00', '24:00'));
    }

    private function service(): BookingServiceInterface
    {
        return $this->app->make(BookingServiceInterface::class);
    }

    private function statusOf(string $id): string
    {
        return BookingModel::query()->findOrFail($id)->status->value;
    }

    /** From 18:00 to midnight, as the table keeps it */
    private function stored(string $status): string
    {
        $id = $this->makeBooking($status, $this->member, self::DAY)->id;
        DB::table('venuebookings_bookings')->where('id', $id)->update(['end_time' => '24:00:00']);
        $this->assertSame('24:00:00', DB::table('venuebookings_bookings')->where('id', $id)->value('end_time'));

        return $id;
    }

    /** @param  array{string, string}  ...$blocks */
    private function openInBlocks(array ...$blocks): void
    {
        $this->openBy('time_blocks', ...$blocks);
    }

    /** @param  array{string, string}  ...$hours */
    private function openBy(string $mode, array ...$hours): void
    {
        $days = [];

        foreach (range(0, 6) as $day) {
            foreach ($hours as [$open, $close]) {
                $days[] = ['day_of_week' => $day, 'open_time' => $open, 'close_time' => $close, 'is_enabled' => true];
            }
        }

        OperatingScheduleModel::create([
            'id' => (string) Str::uuid(),
            'resource_id' => $this->room->id,
            'scheduling_mode' => $mode,
            'slot_duration_minutes' => 60,
            'min_consecutive_slots' => 1,
            'max_consecutive_slots' => 8,
            'day_schedules' => $days,
        ]);
    }

    /** @return list<array{string, string, bool}> */
    private function slots(): array
    {
        $slots = $this->getJson(route('bookings.api.slots', ['resource_id' => $this->room->id, 'date' => self::DAY]))->assertOk()->json();
        $this->assertIsArray($slots);

        return array_map(static fn (array $slot): array => [$slot['start_time'], $slot['end_time'], $slot['is_available']], array_values($slots));
    }
}
