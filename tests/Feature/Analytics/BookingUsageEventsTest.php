<?php

declare(strict_types=1);

namespace Modules\VenueBookings\Tests\Feature\Analytics;

use App\Application\Authorization\Services\AuthorizationServiceInterface;
use App\Infrastructure\Persistence\Eloquent\Models\PermissionModel;
use App\Infrastructure\Persistence\Eloquent\Models\RoleModel;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;
use Modules\VenueBookings\Application\DTOs\CancelBookingDTO;
use Modules\VenueBookings\Application\DTOs\CreateBookingDTO;
use Modules\VenueBookings\Application\Services\BookingServiceInterface;
use Modules\VenueBookings\Console\Commands\ExpirePastPendingBookingsCommand;
use Modules\VenueBookings\Domain\Exceptions\BookingAlreadyStartedException;
use Modules\VenueBookings\Domain\Exceptions\BookingCancellationNotAllowedException;
use Modules\VenueBookings\Infrastructure\Persistence\Eloquent\Models\BookableResourceModel;
use Modules\VenueBookings\Infrastructure\Persistence\Eloquent\Models\BookingModel;
use Modules\VenueBookings\Infrastructure\Persistence\Eloquent\Models\OperatingScheduleModel;
use Modules\VenueBookings\Tests\Support\OpensResourceEveryDay;
use Modules\VenueBookings\VenueBookingsServiceProvider;
use Tests\Support\Analytics\InteractsWithUsageEvents;
use Tests\Support\Modules\ModuleTestCase;

/**
 * What the module reports to the site's usage analytics (core#943): bookings made and cancelled on
 * the website, and the pending ones that expire. Nothing about who, which space or why.
 */
final class BookingUsageEventsTest extends ModuleTestCase
{
    use InteractsWithUsageEvents;
    use OpensResourceEveryDay;

    private const string VENUE_TIMEZONE = 'Europe/Madrid';

    protected ?string $moduleName = 'venue-bookings';

    protected bool $autoEnableModule = true;

    private BookableResourceModel $room;

    private UserModel $user;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('modules.settings.venue-bookings.timezone', self::VENUE_TIMEZONE);
        config()->set('modules.settings.venue-bookings.auto_complete_enabled', false);
        $this->travelTo(CarbonImmutable::create(2026, 11, 12, 10, 0, 0, self::VENUE_TIMEZONE));

        $this->room = BookableResourceModel::create([
            'id' => (string) Str::uuid(),
            'name' => 'Sala grande',
            'slug' => 'sala-grande',
            'status' => 'active',
            'sort_order' => 0,
        ]);
        $this->openEveryDay($this->room->id, '08:00', '22:00', maxConsecutiveSlots: 6);

        $this->user = UserModel::factory()->create();
    }

    public function test_the_declarations_are_valid(): void
    {
        $this->assertUsageEventsAreValid(new VenueBookingsServiceProvider($this->app));
    }

    public function test_booking_on_the_website_counts_the_slots_the_status_and_whether_it_is_linked(): void
    {
        config()->set('modules.settings.venue-bookings.approval_mode', 'auto_confirm');
        $usage = $this->fakeUsageEvents();

        $this->service()->createBooking($this->dto('2026-11-14', '10:00', '13:00'));

        $usage->assertRecorded('venue-bookings.booking.created', [
            'slot_bucket' => '2-5',
            'status' => 'confirmed',
            'linked' => false,
        ]);
        $usage->assertNothingUndeclared();
    }

    public function test_a_whole_block_counts_as_one_slot(): void
    {
        config()->set('modules.settings.venue-bookings.approval_mode', 'auto_confirm');
        OperatingScheduleModel::query()->where('resource_id', $this->room->id)->firstOrFail()->update([
            'scheduling_mode' => 'time_blocks',
            'day_schedules' => [
                ['day_of_week' => 1, 'open_time' => '10:00', 'close_time' => '14:00', 'is_enabled' => true, 'label' => 'Mañana'],
                ['day_of_week' => 1, 'open_time' => '16:00', 'close_time' => '20:00', 'is_enabled' => true, 'label' => 'Tarde'],
            ],
        ]);
        $usage = $this->fakeUsageEvents();

        // Monday 2026-11-16: four hours, one block
        $this->service()->createBooking($this->dto('2026-11-16', '16:00', '20:00'));

        $usage->assertRecorded('venue-bookings.booking.created', [
            'slot_bucket' => '1',
            'status' => 'confirmed',
            'linked' => false,
        ]);
    }

    public function test_a_booking_awaiting_approval_and_linked_to_a_table_says_so(): void
    {
        config()->set('modules.settings.venue-bookings.approval_mode', 'require_approval');
        $usage = $this->fakeUsageEvents();

        $this->service()->createBooking($this->dto('2026-11-14', '10:00', '11:00', gameTableId: (string) Str::uuid()));

        $usage->assertRecorded('venue-bookings.booking.created', [
            'slot_bucket' => '1',
            'status' => 'pending',
            'linked' => true,
        ]);
        $usage->assertNothingUndeclared();
    }

    public function test_a_refused_booking_counts_nothing(): void
    {
        $usage = $this->fakeUsageEvents();

        try {
            // Past: it has already started
            $this->service()->createBooking($this->dto('2026-11-12', '08:00', '09:00'));
            $this->fail('The booking was not refused.');
        } catch (BookingAlreadyStartedException) {
            // Refused
        }

        $usage->assertNothingRecorded();
    }

    public function test_the_staff_paths_count_nothing(): void
    {
        $usage = $this->fakeUsageEvents();

        $this->service()->createBookingAsStaff($this->dto('2026-11-14', '10:00', '11:00'));
        $this->service()->createBookingForApprovedEvent($this->dto('2026-11-14', '12:00', '13:00'));

        $usage->assertNothingRecorded();
    }

    public function test_the_owner_cancelling_a_confirmed_booking_is_counted_as_the_owner(): void
    {
        $this->grant($this->user, ['venuebookings:bookings.cancel_own']);
        $usage = $this->fakeUsageEvents();
        $id = $this->storedBooking($this->user, 'confirmed');

        $this->service()->cancelBooking(new CancelBookingDTO(bookingId: $id, userId: $this->user->id, reason: 'No puedo ir'));

        $usage->assertRecorded('venue-bookings.booking.cancelled', ['by' => 'owner', 'was_confirmed' => true]);
        $usage->assertNothingUndeclared();
    }

    public function test_the_owner_cancelling_a_pending_booking_says_it_was_not_confirmed(): void
    {
        $this->grant($this->user, ['venuebookings:bookings.cancel_own']);
        $usage = $this->fakeUsageEvents();
        $id = $this->storedBooking($this->user, 'pending');

        $this->service()->cancelBooking(new CancelBookingDTO(bookingId: $id, userId: $this->user->id));

        $usage->assertRecorded('venue-bookings.booking.cancelled', ['by' => 'owner', 'was_confirmed' => false]);
    }

    public function test_staff_cancelling_another_persons_booking_from_the_website_is_counted_as_staff(): void
    {
        $manager = UserModel::factory()->create();
        $this->grant($manager, ['venuebookings:bookings.cancel_any']);
        $usage = $this->fakeUsageEvents();
        $id = $this->storedBooking($this->user, 'confirmed');

        $this->service()->cancelBooking(new CancelBookingDTO(bookingId: $id, userId: $manager->id));

        $usage->assertRecorded('venue-bookings.booking.cancelled', ['by' => 'staff', 'was_confirmed' => true]);
    }

    public function test_the_reason_never_leaves(): void
    {
        $this->grant($this->user, ['venuebookings:bookings.cancel_own']);
        $usage = $this->fakeUsageEvents();
        $id = $this->storedBooking($this->user, 'confirmed');

        $this->service()->cancelBooking(new CancelBookingDTO(bookingId: $id, userId: $this->user->id, reason: 'Motivo privado'));

        $this->assertStringNotContainsString('Motivo privado', json_encode($usage->recorded(), JSON_THROW_ON_ERROR));
    }

    public function test_a_refused_cancellation_counts_nothing(): void
    {
        $stranger = UserModel::factory()->create();
        $usage = $this->fakeUsageEvents();
        $id = $this->storedBooking($this->user, 'confirmed');

        try {
            $this->service()->cancelBooking(new CancelBookingDTO(bookingId: $id, userId: $stranger->id));
            $this->fail('The cancellation was not refused.');
        } catch (BookingCancellationNotAllowedException) {
            // Refused
        }

        $usage->assertNothingRecorded();
    }

    public function test_the_panel_cancellation_counts_nothing(): void
    {
        $usage = $this->fakeUsageEvents();
        $id = $this->storedBooking($this->user, 'confirmed');

        $this->service()->cancelBookingAsStaff(new CancelBookingDTO(bookingId: $id, userId: UserModel::factory()->create()->id));

        $usage->assertNothingRecorded();
    }

    public function test_the_expiry_run_by_the_command_is_recorded_as_the_system_with_no_properties(): void
    {
        $this->app->make(Kernel::class)->registerCommand($this->app->make(ExpirePastPendingBookingsCommand::class));
        $usage = $this->fakeUsageEvents();
        $this->storedBooking($this->user, 'pending', '2026-11-01');

        $this->assertSame(0, Artisan::call('venue-bookings:expire-past-pending'));

        $usage->assertRecorded('venue-bookings.booking.expired', []);
        $usage->assertNothingUndeclared();
    }

    private function service(): BookingServiceInterface
    {
        return $this->app->make(BookingServiceInterface::class);
    }

    private function dto(string $date, string $start, string $end, ?string $gameTableId = null): CreateBookingDTO
    {
        return new CreateBookingDTO(
            resourceId: $this->room->id,
            userId: $this->user->id,
            date: $date,
            startTime: $start,
            endTime: $end,
            gameTableId: $gameTableId,
        );
    }

    private function storedBooking(UserModel $owner, string $status, string $date = '2026-11-20'): string
    {
        $id = (string) Str::uuid();
        BookingModel::create([
            'id' => $id,
            'resource_id' => $this->room->id,
            'user_id' => $owner->id,
            'date' => $date,
            'start_time' => '10:00',
            'end_time' => '12:00',
            'status' => $status,
        ]);

        return $id;
    }

    /**
     * @param  array<string>  $permissionKeys
     */
    private function grant(UserModel $user, array $permissionKeys): void
    {
        $role = RoleModel::create(['name' => 'grant_'.uniqid(), 'display_name' => 'Grant']);

        foreach ($permissionKeys as $key) {
            [$resource, $action] = explode('.', $key, 2);
            $permission = PermissionModel::firstOrCreate(
                ['key' => $key],
                ['label' => $key, 'resource' => $resource, 'action' => $action],
            );
            $role->permissions()->attach($permission->id);
        }

        $user->roles()->attach($role->id);
        app(AuthorizationServiceInterface::class)->invalidateCache();
    }
}
