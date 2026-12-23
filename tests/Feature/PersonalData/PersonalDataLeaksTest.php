<?php

declare(strict_types=1);

namespace Modules\VenueBookings\Tests\Feature\PersonalData;

use App\Application\Services\UserServiceInterface;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Illuminate\Console\Command;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Modules\VenueBookings\Application\Services\BookingServiceInterface;
use Modules\VenueBookings\Console\Commands\CompletePastBookingsCommand;
use Modules\VenueBookings\Console\Commands\ExpirePastPendingBookingsCommand;
use Modules\VenueBookings\Filament\Resources\BookingResource;
use Modules\VenueBookings\Filament\Resources\BookingResource\Pages\EditBooking;
use Modules\VenueBookings\Filament\Resources\BookingResource\Pages\ListBookings;
use Modules\VenueBookings\Infrastructure\Persistence\Eloquent\Models\BookingModel;
use Modules\VenueBookings\Notifications\BookingCancelledNotification;
use Modules\VenueBookings\Notifications\BookingConfirmedNotification;
use Modules\VenueBookings\Notifications\BookingCreatedNotification;
use Modules\VenueBookings\Notifications\BookingMovedNotification;
use Modules\VenueBookings\Notifications\BookingReceivedNotification;
use Modules\VenueBookings\Notifications\BookingRejectedNotification;
use Modules\VenueBookings\Notifications\BookingReminderNotification;
use Modules\VenueBookings\Tests\Support\MakesBookings;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Support\Authorization\CreatesUsersWithPermissions;
use Tests\Support\Modules\InteractsWithModulePanel;
use Tests\Support\Modules\ModuleTestCase;

/**
 * Where a booking's personal data could end up besides its table (venue-bookings#188): the queue,
 * the managers' notices, the log and the panel.
 */
final class PersonalDataLeaksTest extends ModuleTestCase
{
    use CreatesUsersWithPermissions;
    use InteractsWithModulePanel;
    use MakesBookings;

    protected ?string $moduleName = 'venue-bookings';

    protected bool $autoEnableModule = true;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-11-10 12:00:00');
        // The managers' notice links to the booking in the panel
        $this->registerOnAdminPanel([BookingResource::class]);
        $this->setUpRoom();
    }

    public function test_queued_mails_carry_nothing_readable_about_anybody(): void
    {
        config(['queue.default' => 'database']);
        $user = UserModel::factory()->create(['name' => 'Zeferino Quintanilla', 'email' => 'zeferino@example.org']);
        $booking = $this->makeBooking('confirmed', $user, '2026-11-20');
        $data = [$booking->id, $user->name, 'Sala grande', '2026-11-20', '18:00', '20:00'];

        foreach ([BookingReceivedNotification::class, BookingConfirmedNotification::class, BookingReminderNotification::class] as $notification) {
            $user->notify(new $notification(...$data));
        }
        $user->notify(new BookingCancelledNotification(...[...$data, 'Muletas']));
        $user->notify(new BookingRejectedNotification(...[...$data, 'Muletas']));
        $user->notify(new BookingMovedNotification(...[...$data, 'Sala pequeña', '2026-11-19', '18:00', '20:00']));
        $this->manager()->notify(new BookingCreatedNotification(...[...$data, $user->id]));

        $payloads = implode("\n", DB::table('jobs')->pluck('payload')->all());
        $this->assertNotSame('', $payloads);

        foreach (['Zeferino', 'zeferino@example.org', 'Muletas'] as $secret) {
            $this->assertStringNotContainsString($secret, $payloads);
        }

        // Still delivered: the worker reads what cannot be read from outside
        $this->assertContains('zeferino@example.org', $this->workTheQueue());
    }

    #[DataProvider('whetherErased')]
    public function test_a_waiting_notice_to_the_managers_no_longer_names_an_erased_person(bool $erased): void
    {
        config(['queue.default' => 'database']);
        $user = UserModel::factory()->create(['name' => 'Zeferino Quintanilla']);
        $booking = $this->makeBooking('pending', $user, '2026-11-20');
        $manager = $this->manager();
        $manager->notify(new BookingCreatedNotification($booking->id, $user->name, 'Sala grande', '2026-11-20', '18:00', '20:00', $user->id));

        if ($erased) {
            $this->app->make(UserServiceInterface::class)->anonymize($user->id);
        }

        $sent = $this->workTheQueue();

        $this->assertSame(! $erased, in_array($manager->email, $sent, true));
        $this->assertSame($erased ? 0 : 1, DB::table('site_notifications')->where('title', 'like', '%Zeferino%')->count());
    }

    /**
     * @return array<string, array{bool}>
     */
    public static function whetherErased(): array
    {
        return ['still here' => [false], 'erased meanwhile' => [true]];
    }

    /** The core forgets it through who caused it: the managers' bell is somebody else's */
    public function test_a_notice_already_in_the_managers_bell_goes_with_the_account(): void
    {
        $user = UserModel::factory()->create(['name' => 'Zeferino Quintanilla']);
        $booking = $this->makeBooking('pending', $user, '2026-11-20');
        $this->manager()->notify(new BookingCreatedNotification($booking->id, $user->name, 'Sala grande', '2026-11-20', '18:00', '20:00', $user->id));
        $this->assertSame(1, DB::table('site_notifications')->where('title', 'like', '%Zeferino%')->count());

        $this->app->make(UserServiceInterface::class)->anonymize($user->id);

        $this->assertSame(0, DB::table('site_notifications')->where('title', 'like', '%Zeferino%')->count());
    }

    #[DataProvider('hourlyTasks')]
    public function test_the_hourly_tasks_log_no_message_that_may_name_somebody(string $task, string $command, string $status, string $method): void
    {
        // Registered only when the console boots, before the test enables the module
        $this->app->make(Kernel::class)->registerCommand($this->app->make($task));
        config()->set('modules.settings.venue-bookings.auto_complete_after_hours', 0);
        $this->makeBooking($status, null, '2026-11-09');
        $this->mock(BookingServiceInterface::class)->shouldReceive($method)->andThrow(new RuntimeException('update bookings: Zeferino'));
        $logged = [];
        Event::listen(MessageLogged::class, static function (MessageLogged $log) use (&$logged): void {
            $logged[] = $log;
        });

        $this->assertSame(0, Artisan::call($command));

        $errors = array_values(array_filter($logged, static fn (MessageLogged $log): bool => $log->level === 'error'));
        $this->assertCount(1, $errors);
        $this->assertSame(RuntimeException::class, $errors[0]->context['exception']);
    }

    /**
     * @return array<string, array{class-string<Command>, string, string, string}>
     */
    public static function hourlyTasks(): array
    {
        return [
            'complete' => [CompletePastBookingsCommand::class, 'venue-bookings:complete-past', 'confirmed', 'markCompleted'],
            'expire' => [ExpirePastPendingBookingsCommand::class, 'venue-bookings:expire-past-pending', 'pending', 'expireBooking'],
        ];
    }

    public function test_the_panel_names_a_booking_whose_account_is_gone_and_can_still_save_it(): void
    {
        $this->actingAsPanelAdmin();
        $user = UserModel::factory()->create();
        $booking = $this->makeBooking('confirmed', $user, '2026-11-20');
        $user->delete();

        Livewire::test(ListBookings::class)->assertSee('Cuenta dada de baja');
        Livewire::test(EditBooking::class, ['record' => $booking->id])
            ->set('data.admin_notes', 'Llave en conserjería')
            ->call('save')
            ->assertHasNoErrors();

        $row = BookingModel::query()->findOrFail($booking->id);
        $this->assertSame('Llave en conserjería', $row->admin_notes);
        $this->assertSame($user->id, $row->user_id);
    }

    public function test_the_calendar_detail_says_the_account_is_gone_only_to_the_managers(): void
    {
        $user = UserModel::factory()->create();
        $booking = $this->makeBooking('confirmed', $user, '2026-11-20');
        $user->delete();

        $this->getJson("/reservas/api/bookings/{$booking->id}")->assertOk()->assertJsonMissingPath('user_name');
        $this->actingAs($this->manager())
            ->getJson("/reservas/api/bookings/{$booking->id}")
            ->assertOk()
            ->assertJsonPath('user_name', 'Cuenta dada de baja');
    }

    public function test_the_notes_field_warns_that_the_person_can_read_them(): void
    {
        $this->actingAsPanelAdmin();
        $booking = $this->makeBooking('confirmed', null, '2026-11-20');

        Livewire::test(EditBooking::class, ['record' => $booking->id])
            ->assertSee('La persona que reserva puede leer estas notas si pide una copia de sus datos.');
    }

    private function manager(): UserModel
    {
        return $this->editorWithPermissions(['venuebookings:bookings.manage']);
    }

    /**
     * @return list<string> the addresses mailed
     */
    private function workTheQueue(): array
    {
        $sent = [];
        Event::listen(MessageSent::class, static function (MessageSent $message) use (&$sent): void {
            $sent[] = $message->message->getTo()[0]->getAddress();
        });

        for ($i = 0; $i < 20 && DB::table('jobs')->exists(); $i++) {
            Artisan::call('queue:work', ['--once' => true]);
        }

        $this->assertFalse(DB::table('jobs')->exists());

        return $sent;
    }
}
