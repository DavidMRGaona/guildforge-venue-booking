<?php

declare(strict_types=1);

namespace Modules\VenueBookings\Tests\Feature\Filament\Resources;

use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Carbon\CarbonImmutable;
use Filament\Forms\Components\Select;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Modules\VenueBookings\Application\Services\ModuleIntegrationServiceInterface;
use Modules\VenueBookings\Filament\Resources\BookingResource;
use Modules\VenueBookings\Filament\Resources\BookingResource\Pages\CreateBooking;
use Modules\VenueBookings\Filament\Resources\BookingResource\Pages\EditBooking;
use Modules\VenueBookings\Infrastructure\Persistence\Eloquent\Models\BookableResourceModel;
use Modules\VenueBookings\Infrastructure\Persistence\Eloquent\Models\BookingModel;
use Modules\VenueBookings\Infrastructure\Persistence\Eloquent\Models\OperatingScheduleModel;
use Modules\VenueBookings\Notifications\BookingMovedNotification;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Modules\InteractsWithModulePanel;
use Tests\Support\Modules\ModuleTestCase;

/**
 * Changing the resource, date or times of a booking in the panel goes through BookingService:
 * an active booking keeps clear of other bookings and fits the schedule, without the settings
 * rules; a finished one is corrected freely, but for a completed one or a no-show ahead of time.
 */
final class BookingResourceMoveTest extends ModuleTestCase
{
    use InteractsWithModulePanel;

    private const string VENUE_TIMEZONE = 'Europe/Madrid';

    protected ?string $moduleName = 'venue-bookings';

    protected bool $autoEnableModule = true;

    private BookableResourceModel $bookableResource;

    private UserModel $admin;

    private UserModel $member;

    protected function setUp(): void
    {
        parent::setUp();

        $this->registerOnAdminPanel([BookingResource::class]);

        config()->set('modules.settings.venue-bookings.timezone', self::VENUE_TIMEZONE);
        $this->travelTo(CarbonImmutable::create(2026, 3, 1, 9, 0, 0, self::VENUE_TIMEZONE));

        $this->bookableResource = $this->createResource('test-room');

        $this->admin = UserModel::factory()->admin()->create();
        $this->member = UserModel::factory()->create();

        config()->set('modules.settings.venue-bookings.max_active_bookings_per_user', 1);
        config()->set('modules.settings.venue-bookings.min_advance_minutes', 120);
        config()->set('modules.settings.venue-bookings.max_future_days', 30);
        config()->set('modules.settings.venue-bookings.predefined_fields', [
            'activity_name' => ['enabled' => false, 'required' => false, 'visibility' => 'public'],
            'num_participants' => ['enabled' => false, 'required' => false, 'visibility' => 'public'],
            'contact_phone' => ['enabled' => false, 'required' => false, 'visibility' => 'public'],
            'notes' => ['enabled' => false, 'required' => false, 'visibility' => 'public'],
        ]);
        config()->set('modules.settings.venue-bookings.custom_fields', []);
    }

    public function test_it_moves_an_active_booking_to_a_free_range(): void
    {
        $booking = $this->createBookingOf($this->member, '2026-03-16', '10:00', '12:00');
        $this->actingAs($this->admin);

        Livewire::test(EditBooking::class, ['record' => $booking])
            ->fillForm(['date' => '2026-03-17', 'start_time' => '14:00', 'end_time' => '16:00', 'admin_notes' => 'Cambio pedido por el grupo'])
            ->call('save')
            ->assertHasNoFormErrors();

        $booking = BookingModel::query()->findOrFail($booking);
        $this->assertSame('2026-03-17', $booking->date->format('Y-m-d'));
        $this->assertSame('14:00', substr($booking->start_time, 0, 5));
        $this->assertSame('16:00', substr($booking->end_time, 0, 5));
        $this->assertSame('Cambio pedido por el grupo', $booking->admin_notes);
        $this->assertSame('confirmed', $booking->status->value);
    }

    public function test_it_refuses_a_move_onto_another_booking(): void
    {
        $booking = $this->createBookingOf($this->member, '2026-03-16', '10:00', '12:00');
        $this->createBookingOf($this->admin, '2026-03-17', '14:00', '16:00');
        $this->actingAs($this->admin);

        Livewire::test(EditBooking::class, ['record' => $booking])
            ->fillForm(['date' => '2026-03-17', 'start_time' => '15:00', 'end_time' => '17:00', 'admin_notes' => 'No debe guardarse'])
            ->call('save')
            ->assertHasFormErrors(['start_time']);

        $booking = BookingModel::query()->findOrFail($booking);
        $this->assertSame('2026-03-16', $booking->date->format('Y-m-d'));
        $this->assertNull($booking->admin_notes);
    }

    public function test_a_booking_may_grow_over_its_own_range(): void
    {
        $booking = $this->createBookingOf($this->member, '2026-03-16', '10:00', '12:00');
        $this->actingAs($this->admin);

        Livewire::test(EditBooking::class, ['record' => $booking])
            ->fillForm(['start_time' => '09:00', 'end_time' => '13:00'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('13:00', substr(BookingModel::query()->findOrFail($booking)->end_time, 0, 5));
    }

    public function test_it_refuses_a_range_outside_the_schedule(): void
    {
        $booking = $this->createBookingOf($this->member, '2026-03-16', '10:00', '12:00');
        $this->actingAs($this->admin);

        Livewire::test(EditBooking::class, ['record' => $booking])
            ->fillForm(['start_time' => '21:00', 'end_time' => '23:00'])
            ->call('save')
            ->assertHasFormErrors(['start_time']);
    }

    public function test_the_settings_rules_do_not_bind_a_move(): void
    {
        // Beyond the 30 days ahead, and the member already holds the one active booking allowed
        $booking = $this->createBookingOf($this->member, '2026-03-16', '10:00', '12:00');
        $this->actingAs($this->admin);

        Livewire::test(EditBooking::class, ['record' => $booking])
            ->fillForm(['date' => '2026-04-20'])
            ->call('save')
            ->assertHasNoFormErrors();

        // Within the two hours of advance (09:00 now)
        Livewire::test(EditBooking::class, ['record' => $booking])
            ->fillForm(['date' => '2026-03-01', 'start_time' => '10:00', 'end_time' => '11:00'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('2026-03-01', BookingModel::query()->findOrFail($booking)->date->format('Y-m-d'));
    }

    public function test_it_refuses_a_new_start_that_has_passed(): void
    {
        // 09:00 now
        $booking = $this->createBookingOf($this->member, '2026-03-16', '10:00', '12:00');
        $this->actingAs($this->admin);

        Livewire::test(EditBooking::class, ['record' => $booking])
            ->fillForm(['date' => '2026-03-01', 'start_time' => '08:00', 'end_time' => '10:00'])
            ->call('save')
            ->assertHasFormErrors(['start_time']);
    }

    public function test_a_booking_under_way_may_be_lengthened_or_change_room(): void
    {
        $booking = $this->createBookingOf($this->member, '2026-03-01', '08:00', '10:00');
        $otherRoom = $this->createResource('other-room');
        $this->actingAs($this->admin);

        Livewire::test(EditBooking::class, ['record' => $booking])
            ->fillForm(['end_time' => '11:00'])
            ->call('save')
            ->assertHasNoFormErrors();

        Livewire::test(EditBooking::class, ['record' => $booking])
            ->fillForm(['resource_id' => $otherRoom->id])
            ->call('save')
            ->assertHasNoFormErrors();

        $booking = BookingModel::query()->findOrFail($booking);
        $this->assertSame($otherRoom->id, $booking->resource_id);
        $this->assertSame('11:00', substr($booking->end_time, 0, 5));
    }

    public function test_it_refuses_a_move_to_an_inactive_resource(): void
    {
        $booking = $this->createBookingOf($this->member, '2026-03-16', '10:00', '12:00');
        $closed = $this->createResource('closed-room', status: 'inactive');
        $this->actingAs($this->admin);

        Livewire::test(EditBooking::class, ['record' => $booking])
            ->fillForm(['resource_id' => $closed->id])
            ->call('save')
            ->assertHasFormErrors(['resource_id']);
    }

    public function test_a_finished_booking_is_corrected_freely(): void
    {
        // Cancelled, so it takes up no slot: moved onto another booking and into the past
        $booking = $this->createBookingOf($this->member, '2026-03-16', '10:00', '12:00', 'cancelled');
        $this->createBookingOf($this->admin, '2026-02-20', '10:00', '12:00');
        $this->actingAs($this->admin);

        Livewire::test(EditBooking::class, ['record' => $booking])
            ->fillForm(['date' => '2026-02-20', 'start_time' => '10:30', 'end_time' => '11:30'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('2026-02-20', BookingModel::query()->findOrFail($booking)->date->format('Y-m-d'));
    }

    /** @param  array<string, string>  $schedule */
    #[DataProvider('schedulesAheadOfTime')]
    public function test_it_refuses_a_finished_booking_ahead_of_time_and_leaves_it_as_it_was(string $status, array $schedule, string $said): void
    {
        $booking = $this->createBookingOf($this->member, '2026-02-20', '10:00', '12:00', $status);
        $this->actingAs($this->admin);
        $before = BookingModel::query()->toBase()->find($booking);

        $page = Livewire::test(EditBooking::class, ['record' => $booking])
            ->fillForm([...$schedule, 'admin_notes' => 'No debe guardarse'])
            ->call('save')
            ->assertHasFormErrors(['date']);

        $this->assertSame($said, $page->errors()->first('data.date'));
        $this->assertEquals($before, BookingModel::query()->toBase()->find($booking));
    }

    /** @return iterable<string, array{string, array<string, string>, string}> */
    public static function schedulesAheadOfTime(): iterable
    {
        yield 'completed, past midnight without the nought' => ['completed', ['date' => '2026-02-28', 'start_time' => '22:00', 'end_time' => '9:30'], 'Esta reserva está completada: solo puede pasar a un horario que ya haya terminado.'];
        // 09:00 on 2026-03-01 now
        yield 'completed, another day' => ['completed', ['date' => '2026-03-16'], 'Esta reserva está completada: solo puede pasar a un horario que ya haya terminado.'];
        yield 'completed, under way' => ['completed', ['date' => '2026-03-01', 'start_time' => '08:00', 'end_time' => '10:00'], 'Esta reserva está completada: solo puede pasar a un horario que ya haya terminado.'];
        yield 'a no-show' => ['no_show', ['date' => '2026-03-01', 'start_time' => '10:00', 'end_time' => '12:00'], 'Esta reserva está marcada como no presentada: solo puede pasar a un horario que ya haya empezado.'];
    }

    public function test_a_completed_booking_moves_to_hours_written_without_their_nought(): void
    {
        $booking = $this->createBookingOf($this->member, '2026-02-20', '10:00', '12:00', 'completed');
        $this->actingAs($this->admin);

        Livewire::test(EditBooking::class, ['record' => $booking])
            ->fillForm(['date' => '2026-02-28', 'start_time' => '9:00', 'end_time' => '10:00'])
            ->call('save')
            ->assertHasNoFormErrors();

        $booking = BookingModel::query()->findOrFail($booking);
        $this->assertSame(['09:00', '10:00'], [substr($booking->start_time, 0, 5), substr($booking->end_time, 0, 5)]);
    }

    #[DataProvider('notHours')]
    public function test_what_is_not_an_hour_is_told_on_its_field(string $field, string $written): void
    {
        $booking = $this->createBookingOf($this->member, '2026-02-20', '10:00', '12:00', 'completed');
        $this->actingAs($this->admin);
        $before = BookingModel::query()->toBase()->find($booking);

        $page = Livewire::test(EditBooking::class, ['record' => $booking])
            ->fillForm([$field => $written, 'admin_notes' => 'No debe guardarse'])
            ->call('save')
            ->assertHasFormErrors([$field]);

        $this->assertSame('Escribe la hora como HH:MM, por ejemplo 09:30.', $page->errors()->first("data.{$field}"));
        $this->assertEquals($before, BookingModel::query()->toBase()->find($booking));
    }

    /** @return iterable<string, array{string, string}> */
    public static function notHours(): iterable
    {
        yield 'a word' => ['start_time', 'tarde'];
        yield 'an hour there is not' => ['end_time', '25:00'];
        yield 'with a dot' => ['end_time', '13.30'];
    }

    public function test_the_space_and_notes_of_a_completed_booking_on_a_day_to_come_can_still_be_corrected(): void
    {
        $booking = $this->createBookingOf($this->member, '2026-03-16', '10:00', '12:00', 'completed');
        $other = $this->createResource('other-room');
        $this->actingAs($this->admin);

        Livewire::test(EditBooking::class, ['record' => $booking])
            ->fillForm(['resource_id' => $other->id, 'admin_notes' => 'Era en la otra sala'])
            ->call('save')
            ->assertHasNoFormErrors();

        $booking = BookingModel::query()->findOrFail($booking);
        $this->assertSame([$other->id, 'Era en la otra sala', '2026-03-16'], [$booking->resource_id, $booking->admin_notes, $booking->date->format('Y-m-d')]);
    }

    public function test_editing_other_fields_of_a_booking_under_way_runs_no_check(): void
    {
        $booking = $this->createBookingOf($this->member, '2026-03-01', '08:00', '10:00');
        $this->actingAs($this->admin);

        Livewire::test(EditBooking::class, ['record' => $booking])
            ->fillForm(['admin_notes' => 'Llegan tarde'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('Llegan tarde', BookingModel::query()->findOrFail($booking)->admin_notes);
    }

    public function test_moving_a_booking_tells_its_owner_once_by_default(): void
    {
        Notification::fake();
        $booking = $this->createBookingOf($this->member, '2026-03-16', '10:00', '12:00');
        $this->actingAs($this->admin);

        Livewire::test(EditBooking::class, ['record' => $booking])
            ->assertFormSet(['notify_owner' => true])
            ->fillForm(['date' => '2026-03-17', 'start_time' => '14:00', 'end_time' => '16:00'])
            ->call('save')
            ->assertHasNoFormErrors();

        Notification::assertSentToTimes($this->member, BookingMovedNotification::class, 1);
    }

    public function test_the_staff_may_save_a_move_without_telling_the_owner(): void
    {
        Notification::fake();
        $booking = $this->createBookingOf($this->member, '2026-03-16', '10:00', '12:00');
        $this->actingAs($this->admin);

        Livewire::test(EditBooking::class, ['record' => $booking])
            ->fillForm(['date' => '2026-03-17', 'notify_owner' => false])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('2026-03-17', BookingModel::query()->findOrFail($booking)->date->format('Y-m-d'));
        Notification::assertNotSentTo($this->member, BookingMovedNotification::class);
    }

    public function test_saving_without_moving_tells_nobody(): void
    {
        Notification::fake();
        $booking = $this->createBookingOf($this->member, '2026-03-16', '10:00', '12:00');
        $this->actingAs($this->admin);

        Livewire::test(EditBooking::class, ['record' => $booking])
            ->fillForm(['admin_notes' => 'Llaves en conserjería'])
            ->call('save')
            ->assertHasNoFormErrors();

        Notification::assertNotSentTo($this->member, BookingMovedNotification::class);
    }

    public function test_the_notify_switch_is_only_on_the_edit_form(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(CreateBooking::class)
            ->assertFormFieldDoesNotExist('notify_owner');
    }

    public function test_a_stored_game_table_the_team_no_longer_sees_is_kept_but_cannot_be_chosen_again(): void
    {
        $gone = (string) Str::uuid();
        $other = (string) Str::uuid();
        $integration = $this->createStub(ModuleIntegrationServiceInterface::class);
        $integration->method('isGameTablesModuleAvailable')->willReturn(true);
        $integration->method('offersGameTables')->willReturn(true);
        $integration->method('offersCampaigns')->willReturn(true);
        $integration->method('getGameTableLabel')->willReturn(null);
        $this->app->instance(ModuleIntegrationServiceInterface::class, $integration);
        $booking = $this->createBookingOf($this->member, '2026-03-16', '10:00', '12:00');
        BookingModel::query()->whereKey($booking)->update(['game_table_id' => $gone]);
        $this->actingAs($this->admin);

        Livewire::test(EditBooking::class, ['record' => $booking])
            ->assertFormSet(['game_table_id' => $gone])
            ->fillForm(['admin_notes' => 'Sigue enlazada'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame($gone, BookingModel::query()->findOrFail($booking)->game_table_id);

        Livewire::test(EditBooking::class, ['record' => $booking])
            ->fillForm(['game_table_id' => $other])
            ->call('save')
            ->assertHasFormErrors(['game_table_id']);

        $this->assertSame($gone, BookingModel::query()->findOrFail($booking)->game_table_id);
    }

    public function test_a_stored_association_is_named_by_its_title_or_as_no_longer_available(): void
    {
        $seenTable = (string) Str::uuid();
        $goneTable = (string) Str::uuid();
        $seenCampaign = (string) Str::uuid();
        $goneCampaign = (string) Str::uuid();
        $integration = $this->createStub(ModuleIntegrationServiceInterface::class);
        $integration->method('isGameTablesModuleAvailable')->willReturn(true);
        $integration->method('offersGameTables')->willReturn(true);
        $integration->method('offersCampaigns')->willReturn(true);
        $integration->method('getGameTableLabel')->willReturnCallback(static fn (string $id): ?string => $id === $seenTable ? 'La tumba de los horrores' : null);
        $integration->method('getCampaignLabel')->willReturnCallback(static fn (string $id): ?string => $id === $seenCampaign ? 'La maldición de Strahd' : null);
        $this->app->instance(ModuleIntegrationServiceInterface::class, $integration);
        $unavailable = (string) __('venue-bookings::messages.fields.association_unavailable');
        $first = $this->createBookingOf($this->member, '2026-03-16', '10:00', '12:00');
        $second = $this->createBookingOf($this->member, '2026-03-17', '10:00', '12:00');
        BookingModel::query()->whereKey($first)->update(['game_table_id' => $seenTable, 'campaign_id' => $seenCampaign]);
        BookingModel::query()->whereKey($second)->update(['game_table_id' => $goneTable, 'campaign_id' => $goneCampaign]);
        $this->actingAs($this->admin);

        Livewire::test(EditBooking::class, ['record' => $first])
            ->assertFormFieldExists('game_table_id', checkFieldUsing: static fn (Select $field): bool => $field->getOptionLabel() === 'La tumba de los horrores')
            ->assertFormFieldExists('campaign_id', checkFieldUsing: static fn (Select $field): bool => $field->getOptionLabel() === 'La maldición de Strahd');

        Livewire::test(EditBooking::class, ['record' => $second])
            ->assertFormFieldExists('game_table_id', checkFieldUsing: static fn (Select $field): bool => $field->getOptionLabel() === $unavailable)
            ->assertFormFieldExists('campaign_id', checkFieldUsing: static fn (Select $field): bool => $field->getOptionLabel() === $unavailable);
    }

    private function createResource(string $slug, string $status = 'active'): BookableResourceModel
    {
        $resource = BookableResourceModel::create([
            'id' => (string) Str::uuid(),
            'name' => $slug,
            'slug' => $slug,
            'status' => $status,
            'sort_order' => 0,
        ]);

        // Open every day 08:00-22:00 in hourly slots
        OperatingScheduleModel::create([
            'id' => (string) Str::uuid(),
            'resource_id' => $resource->id,
            'slot_duration_minutes' => 60,
            'min_consecutive_slots' => 1,
            'max_consecutive_slots' => 6,
            'day_schedules' => array_map(
                fn (int $day): array => ['day_of_week' => $day, 'open_time' => '08:00', 'close_time' => '22:00', 'is_enabled' => true],
                range(0, 6),
            ),
        ]);

        return $resource;
    }

    private function createBookingOf(UserModel $user, string $date, string $startTime, string $endTime, string $status = 'confirmed'): string
    {
        $id = (string) Str::uuid();
        BookingModel::create([
            'id' => $id,
            'resource_id' => $this->bookableResource->id,
            'user_id' => $user->id,
            'date' => $date,
            'start_time' => $startTime,
            'end_time' => $endTime,
            'status' => $status,
        ]);

        return $id;
    }
}
