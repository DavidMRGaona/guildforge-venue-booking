<?php

declare(strict_types=1);

namespace Modules\VenueBookings\Tests\Feature\Filament\Resources;

use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Modules\VenueBookings\Filament\Resources\BookingResource;
use Modules\VenueBookings\Filament\Resources\BookingResource\Pages\EditBooking;
use Modules\VenueBookings\Infrastructure\Persistence\Eloquent\Models\BookingModel;
use Modules\VenueBookings\Notifications\BookingCancelledNotification;
use Modules\VenueBookings\Notifications\BookingMovedNotification;
use Modules\VenueBookings\Tests\Support\MakesBookings;
use Modules\VenueBookings\Tests\Support\OpensResourceEveryDay;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Modules\InteractsWithModulePanel;
use Tests\Support\Modules\ModuleTestCase;

/**
 * What the edit page saves at once (the times, the status and the rest) is saved whole or not at all, and
 * nobody is told of what was not saved (venue-booking#218).
 */
final class SavingScheduleAndStatusTogetherTest extends ModuleTestCase
{
    use InteractsWithModulePanel;
    use MakesBookings;
    use OpensResourceEveryDay;

    protected ?string $moduleName = 'venue-bookings';

    protected bool $autoEnableModule = true;

    private UserModel $member;

    private string $booking;

    protected function setUp(): void
    {
        parent::setUp();

        $this->registerOnAdminPanel([BookingResource::class]);
        $this->travelTo(CarbonImmutable::create(2026, 3, 10, 13, 0, 0, self::VENUE_TIMEZONE));
        $this->setUpRoom();
        $this->openEveryDay($this->room->id, '08:00', '22:00');
        $this->member = UserModel::factory()->create();
        $this->booking = $this->confirmed('2026-03-09');
        $this->actingAs(UserModel::factory()->admin()->create());
        Notification::fake();
    }

    /** @param  array<string, string>  $data */
    #[DataProvider('refusedStatuses')]
    public function test_a_refused_status_leaves_the_booking_as_it_was_and_tells_nobody(string $day, array $data, string $said): void
    {
        BookingModel::query()->whereKey($this->booking)->update(['date' => $day]);
        $before = $this->stored();

        $this->save([...$data, 'admin_notes' => 'No debe guardarse'])->assertNotified($said);

        $this->assertEquals($before, $this->stored());
        Notification::assertNothingSent();
    }

    /** @return iterable<string, array{string, array<string, string>, string}> */
    public static function refusedStatuses(): iterable
    {
        $notEnded = 'Solo se puede completar una reserva que ya ha terminado';

        yield 'completed on a day to come' => ['2026-03-09', ['date' => '2026-03-17', 'status' => 'completed'], $notEnded];
        yield 'completed with only its end still to come' => ['2026-03-10', ['end_time' => '14:00', 'status' => 'completed'], $notEnded];
        yield 'a no-show on a day to come' => ['2026-03-09', ['date' => '2026-03-17', 'status' => 'no_show'], 'Solo se puede marcar como no presentada una reserva que ya ha empezado'];
    }

    /** After the refusal the page goes on with what is stored, not with what was undone */
    public function test_the_page_can_be_saved_right_after_a_refusal(): void
    {
        $page = $this->save(['date' => '2026-03-17', 'status' => 'completed']);
        $this->assertSame('2026-03-09', $page->instance()->getRecord()->getAttribute('date')->format('Y-m-d'));

        $page->fillForm(['date' => '2026-03-08'])->call('save')->assertHasNoFormErrors();

        $this->assertSame(['2026-03-08', 'completed'], $this->dayAndStatus());
    }

    #[DataProvider('statusesOfThePast')]
    public function test_its_day_is_corrected_for_another_past_one_with_its_status(string $status): void
    {
        // Somebody else had the room then: a finished booking takes up no slot
        $this->confirmed('2026-03-06');

        $this->save(['date' => '2026-03-06', 'start_time' => '10:30', 'end_time' => '11:45', 'status' => $status, 'admin_notes' => 'Vinieron el viernes'])
            ->assertHasNoFormErrors();

        $this->assertSame(['2026-03-06', $status], $this->dayAndStatus());
        $this->assertSame('Vinieron el viernes', BookingModel::query()->findOrFail($this->booking)->admin_notes);
        // A correction of the record, as in two steps
        Notification::assertNothingSent();
    }

    /** @return iterable<string, array{string}> */
    public static function statusesOfThePast(): iterable
    {
        yield 'completed' => ['completed'];
        yield 'a no-show' => ['no_show'];
    }

    public function test_a_range_that_is_none_is_told_on_its_field_when_completing_too(): void
    {
        $before = $this->stored();

        $this->save(['start_time' => '12:00', 'status' => 'completed', 'admin_notes' => 'No debe guardarse'])->assertHasFormErrors(['start_time']);

        $this->assertEquals($before, $this->stored());
    }

    /** One still active keeps its checks */
    public function test_it_is_still_not_moved_to_the_past_without_finishing_it(): void
    {
        $this->save(['date' => '2026-03-06'])->assertHasFormErrors(['start_time']);

        $this->assertSame(['2026-03-09', 'confirmed'], $this->dayAndStatus());
    }

    public function test_whoever_has_it_is_told_of_the_move_and_then_of_the_cancellation(): void
    {
        $this->save(['date' => '2026-03-17', 'status' => 'cancelled', 'cancellation_reason' => 'Obras'])->assertHasNoFormErrors();

        $this->assertSame(['2026-03-17', 'cancelled'], $this->dayAndStatus());
        Notification::assertSentToTimes($this->member, BookingMovedNotification::class, 1);
        Notification::assertSentToTimes($this->member, BookingCancelledNotification::class, 1);
    }

    /** It was theirs when it was moved, though it is somebody else's by the time all of it is saved */
    public function test_a_move_that_also_hands_it_over_is_told_to_whoever_had_it(): void
    {
        $other = UserModel::factory()->create();

        $this->save(['date' => '2026-03-17', 'user_id' => $other->id])->assertHasNoFormErrors();

        $this->assertSame($other->id, BookingModel::query()->findOrFail($this->booking)->user_id);
        Notification::assertSentToTimes($this->member, BookingMovedNotification::class, 1);
        Notification::assertNotSentTo($other, BookingMovedNotification::class);
    }

    /** The slot is free again for whoever comes next, whatever happened to the save */
    public function test_the_locks_are_let_go_after_a_refusal(): void
    {
        $this->save(['date' => '2026-03-17', 'status' => 'completed']);
        $this->save(['date' => '2026-03-17', 'user_id' => UserModel::factory()->create(['anonymized_at' => now()])->id]);

        // Only the test's own
        $this->assertSame(1, DB::transactionLevel());
        foreach (["user:{$this->member->id}", "resource:{$this->room->id}"] as $key) {
            $lock = Cache::lock("venue-bookings:booking-lock:{$key}", 5);
            $this->assertTrue($lock->get());
            $lock->release();
        }
    }

    private function confirmed(string $date): string
    {
        return BookingModel::query()->create([
            'resource_id' => $this->room->id,
            'user_id' => $this->member->id,
            'date' => $date,
            'start_time' => '10:00',
            'end_time' => '12:00',
            'status' => 'confirmed',
        ])->id;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return Testable<EditBooking>
     */
    private function save(array $data): Testable
    {
        return Livewire::test(EditBooking::class, ['record' => $this->booking])->fillForm($data)->call('save');
    }

    private function stored(): object
    {
        $row = BookingModel::query()->toBase()->find($this->booking);
        $this->assertIsObject($row);

        return $row;
    }

    /** @return array{string, string} */
    private function dayAndStatus(): array
    {
        $booking = BookingModel::query()->findOrFail($this->booking);

        return [$booking->date->format('Y-m-d'), $booking->status->value];
    }
}
