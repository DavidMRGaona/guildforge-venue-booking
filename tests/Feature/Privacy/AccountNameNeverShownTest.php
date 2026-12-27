<?php

declare(strict_types=1);

namespace Modules\VenueBookings\Tests\Feature\Privacy;

use App\Application\Activity\Services\ActivityReaderInterface;
use App\Application\Services\UserServiceInterface;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Modules\VenueBookings\Domain\Events\BookingCreated;
use Modules\VenueBookings\Filament\Resources\BookingResource;
use Modules\VenueBookings\Filament\Resources\BookingResource\Pages\ListBookings;
use Modules\VenueBookings\Infrastructure\Activity\BookingActivitySource;
use Modules\VenueBookings\Infrastructure\Listeners\NotifyOnBookingCreated;
use Modules\VenueBookings\Infrastructure\Persistence\Eloquent\Models\BookingModel;
use Modules\VenueBookings\Infrastructure\Services\ProfileBookingsDataProvider;
use Modules\VenueBookings\Notifications\BookingCreatedNotification;
use Modules\VenueBookings\Tests\Support\MakesBookings;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Authorization\CreatesUsersWithPermissions;
use Tests\Support\Modules\InteractsWithModulePanel;
use Tests\Support\Modules\ModuleTestCase;

/**
 * The account name is only for the team, in the panel and its notices (#213). The website names
 * whoever booked by their public name, or says that they have none, whoever is looking: people
 * managing bookings from the calendar included.
 */
final class AccountNameNeverShownTest extends ModuleTestCase
{
    use CreatesUsersWithPermissions;
    use InteractsWithModulePanel;
    use MakesBookings;

    private const string ACCOUNT_NAME = 'Nombre Secretísima Apellido';

    private const string MANAGE = 'venuebookings:bookings.manage';

    protected ?string $moduleName = 'venue-bookings';

    protected bool $autoEnableModule = true;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-11-10 12:00:00');
        $this->registerOnAdminPanel([BookingResource::class]);
        $this->setUpRoom();
    }

    /**
     * @return array<string, array{?string, string}>
     */
    public static function publicNames(): array
    {
        return [
            'none' => [null, 'Participante sin nombre público'],
            'only blanks' => [" \u{A0}", 'Participante sin nombre público'],
            'a public name' => [' Alias Público ', 'Alias Público'],
        ];
    }

    #[DataProvider('publicNames')]
    public function test_the_detail_names_whoever_booked_by_their_public_name(?string $publicName, string $shown): void
    {
        $booking = $this->bookingOf($publicName);

        $response = $this->actingAs($this->editorWithPermissions([self::MANAGE]))
            ->getJson(route('bookings.api.show', $booking->id))
            ->assertOk()
            ->assertJsonPath('user_name', $shown);

        $this->assertNamesNobody((string) $response->getContent());
    }

    #[DataProvider('publicNames')]
    public function test_no_other_answer_of_the_website_carries_the_account_name(?string $publicName, string $shown): void
    {
        $booking = $this->bookingOf($publicName);
        $booker = UserModel::query()->findOrFail($booking->user_id);
        $manager = $this->editorWithPermissions([self::MANAGE]);
        $events = route('bookings.api.events', ['resource_id' => $this->room->id, 'start' => '2026-11-01', 'end' => '2026-11-30']);

        foreach ([null, UserModel::factory()->create(['name' => 'Otra Persona']), $manager] as $viewer) {
            if ($viewer instanceof UserModel) {
                $this->actingAs($viewer);
            }

            $list = $this->getJson($events)->assertOk()->assertJsonCount(1);
            $this->assertNamesNobody((string) $list->getContent());
            // Nobody at all in the calendar, not even by their public name
            $this->assertStringNotContainsString($shown, (string) json_encode($list->json(), JSON_UNESCAPED_UNICODE));
            $this->assertNamesNobody((string) $this->get('/reservas')->assertOk()->getContent());

            if ($viewer !== $manager) {
                $detail = $this->getJson(route('bookings.api.show', $booking->id))->assertOk()->assertJsonMissingPath('user_name');
                $this->assertNamesNobody((string) $detail->getContent());
            }

            $described = $this->app->make(ActivityReaderInterface::class)->describe(BookingActivitySource::TYPE, [$booking->id], $viewer);
            $this->assertNamesNobody(serialize($described));
        }

        // What the person reads about their own bookings, the shared account data of the page aside
        $this->assertNamesNobody(json_encode($this->app->make(ProfileBookingsDataProvider::class)->getDataForUser($booker->id), JSON_THROW_ON_ERROR));
    }

    public function test_an_anonymized_account_goes_by_the_name_the_site_gave_it(): void
    {
        $booking = $this->bookingOf('Alias Público', '2026-11-05');
        $booker = UserModel::query()->findOrFail($booking->user_id);
        $this->app->make(UserServiceInterface::class)->anonymize($booker->id);

        $response = $this->actingAs($this->editorWithPermissions([self::MANAGE]))
            ->getJson(route('bookings.api.show', $booking->id))
            ->assertOk();

        $this->assertNotSame('Participante sin nombre público', $response->json('user_name'));
        $this->assertNamesNobody((string) $response->getContent());
        $this->assertStringNotContainsString('Alias', (string) $response->getContent());
    }

    public function test_the_team_still_reads_the_account_name_in_the_panel_and_its_notices(): void
    {
        Notification::fake();
        $booking = $this->bookingOf(null);
        $manager = $this->editorWithPermissions([self::MANAGE]);

        $this->app->make(NotifyOnBookingCreated::class)->handle(new BookingCreated(
            bookingId: $booking->id,
            resourceId: $this->room->id,
            userId: $booking->user_id,
            date: '2026-11-20',
            startTime: '18:00',
            endTime: '20:00',
        ));

        Notification::assertSentTo($manager, BookingCreatedNotification::class, static fn (BookingCreatedNotification $notice): bool => str_contains($notice->toSiteNotification($manager)->title ?? '', self::ACCOUNT_NAME));

        $this->actingAsPanelAdmin();
        Livewire::test(ListBookings::class)->assertSee(self::ACCOUNT_NAME);
    }

    private function bookingOf(?string $publicName, string $date = '2026-11-20'): BookingModel
    {
        return $this->makeBooking('confirmed', UserModel::factory()->create([
            'name' => self::ACCOUNT_NAME,
            'display_name' => $publicName,
        ]), $date);
    }

    /**
     * As text, inside JSON and inside HTML.
     */
    private function assertNamesNobody(string $answer): void
    {
        $this->assertNotSame('', $answer);

        foreach ([self::ACCOUNT_NAME, 'Secretísima', 'Secret\u00edsima', 'Secret&iacute;sima'] as $name) {
            $this->assertStringNotContainsString($name, $answer);
        }
    }
}
