<?php

declare(strict_types=1);

namespace Modules\VenueBookings\Tests\Feature\PersonalData;

use App\Application\Services\UserServiceInterface;
use App\Infrastructure\Persistence\Eloquent\Models\EventModel;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Livewire\Livewire;
use Modules\VenueBookings\Application\DTOs\CreateBookingDTO;
use Modules\VenueBookings\Application\Services\BookingServiceInterface;
use Modules\VenueBookings\Domain\Exceptions\AccountUnavailableException;
use Modules\VenueBookings\Filament\Resources\BookingResource;
use Modules\VenueBookings\Filament\Resources\BookingResource\Pages\CreateBooking;
use Modules\VenueBookings\Infrastructure\Persistence\Eloquent\Models\BookingModel;
use Modules\VenueBookings\Tests\Support\MakesBookings;
use Modules\VenueBookings\Tests\Support\OpensResourceEveryDay;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Modules\InteractsWithModulePanel;
use Tests\Support\Modules\ModuleTestCase;

/**
 * Nothing new is stored for an account that is gone: nobody would erase it afterwards
 * (venue-bookings#188).
 */
final class BookingWhileLeavingTest extends ModuleTestCase
{
    use InteractsWithModulePanel;
    use MakesBookings;
    use OpensResourceEveryDay;

    protected ?string $moduleName = 'venue-bookings';

    protected bool $autoEnableModule = true;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-11-10 12:00:00');
        $this->setUpRoom();
        $this->openEveryDay($this->room->id, '10:00', '22:00');
    }

    #[DataProvider('waysOfLeaving')]
    public function test_an_account_that_is_gone_books_nothing(bool $anonymized): void
    {
        $user = $this->gone($anonymized);
        $dto = $this->dto($user);
        $bookings = $this->app->make(BookingServiceInterface::class);

        foreach ([fn () => $bookings->createBooking($dto), fn () => $bookings->createBookingAsStaff($dto, 'Llamar a Ana')] as $book) {
            try {
                $book();
                $this->fail('The booking should have been refused');
            } catch (AccountUnavailableException) {
                $this->assertSame(0, BookingModel::query()->count());
            }
        }
    }

    /**
     * @return array<string, array{bool}>
     */
    public static function waysOfLeaving(): array
    {
        return ['deactivated' => [false], 'anonymized' => [true]];
    }

    public function test_the_event_of_a_deactivated_author_still_gets_its_space(): void
    {
        $dto = $this->dto($this->gone(false), EventModel::factory()->published()->create()->id);

        $this->app->make(BookingServiceInterface::class)->createBookingForApprovedEvent($dto, 'Proyector');

        $this->assertSame('Proyector', BookingModel::query()->sole()->admin_notes);
    }

    public function test_the_event_of_an_anonymized_author_gets_no_booking_in_their_name(): void
    {
        $dto = $this->dto($this->gone(true), EventModel::factory()->published()->create()->id);

        $this->expectException(AccountUnavailableException::class);
        $this->app->make(BookingServiceInterface::class)->createBookingForApprovedEvent($dto, 'Llamar a Ana');
    }

    public function test_the_panel_refuses_an_account_that_left_while_the_form_was_open(): void
    {
        $this->registerOnAdminPanel([BookingResource::class]);
        $this->actingAsPanelAdmin();
        $user = UserModel::factory()->create();
        $page = Livewire::test(CreateBooking::class)->fillForm([
            'resource_id' => $this->room->id,
            'user_id' => $user->id,
            'date' => '2026-11-20',
            'start_time' => '18:00',
            'end_time' => '20:00',
        ]);
        $this->app->make(UserServiceInterface::class)->anonymize($user->id);

        $page->call('create')->assertHasErrors(['data.user_id']);

        $this->assertSame(0, BookingModel::query()->count());
    }

    private function gone(bool $anonymized): UserModel
    {
        $user = UserModel::factory()->create();
        $anonymized ? $this->app->make(UserServiceInterface::class)->anonymize($user->id) : $user->delete();

        return $user;
    }

    private function dto(UserModel $user, ?string $eventId = null): CreateBookingDTO
    {
        return new CreateBookingDTO($this->room->id, $user->id, '2026-11-20', '18:00', '20:00', eventId: $eventId);
    }
}
