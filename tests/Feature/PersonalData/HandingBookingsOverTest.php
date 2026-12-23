<?php

declare(strict_types=1);

namespace Modules\VenueBookings\Tests\Feature\PersonalData;

use App\Application\Services\UserServiceInterface;
use App\Domain\PersonalData\ValueObjects\PersonalDataSubject;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Illuminate\Support\Facades\Event;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Modules\VenueBookings\Application\Services\BookingAccountInterface;
use Modules\VenueBookings\Domain\Events\BookingMoved;
use Modules\VenueBookings\Domain\Exceptions\AccountUnavailableException;
use Modules\VenueBookings\Filament\Resources\BookingResource;
use Modules\VenueBookings\Filament\Resources\BookingResource\Pages\EditBooking;
use Modules\VenueBookings\Infrastructure\Persistence\Eloquent\Models\BookingModel;
use Modules\VenueBookings\Infrastructure\PersonalData\BookingsPersonalDataSource;
use Modules\VenueBookings\Infrastructure\Services\BookingEditor;
use Modules\VenueBookings\Tests\Support\MakesBookings;
use Modules\VenueBookings\Tests\Support\OpensResourceEveryDay;
use Tests\Support\Modules\InteractsWithModulePanel;
use Tests\Support\Modules\ModuleTestCase;

/**
 * A booking handed to somebody else takes nothing written for the person who had it: it would end
 * up in the copy of the new one, where the erasure of the first no longer reaches
 * (venue-bookings#188).
 */
final class HandingBookingsOverTest extends ModuleTestCase
{
    use InteractsWithModulePanel;
    use MakesBookings;
    use OpensResourceEveryDay;

    protected ?string $moduleName = 'venue-bookings';

    protected bool $autoEnableModule = true;

    private UserModel $ana;

    private UserModel $other;

    private BookingModel $booking;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-11-10 12:00:00');
        $this->registerOnAdminPanel([BookingResource::class]);
        $this->actingAsPanelAdmin();
        config()->set('modules.settings.venue-bookings.predefined_fields', [
            'activity_name' => ['enabled' => true, 'required' => false, 'visibility' => 'public'],
            'num_participants' => ['enabled' => true, 'required' => false, 'visibility' => 'public'],
            'contact_phone' => ['enabled' => true, 'required' => false, 'visibility' => 'public'],
        ]);
        config()->set('modules.settings.venue-bookings.custom_fields', []);
        $this->setUpRoom();
        $this->openEveryDay($this->room->id, '10:00', '22:00');

        $this->ana = UserModel::factory()->create();
        $this->other = UserModel::factory()->create();
        $this->booking = $this->makeBooking('confirmed', $this->ana, '2026-11-20');
        $this->booking->update([
            'field_values' => $this->fields('Cumpleaños de Ana', 8, '600123456'),
            'cancellation_reason' => 'Ana dudaba',
            'admin_notes' => 'Llamar a Ana',
        ]);
    }

    public function test_nothing_of_the_first_person_is_left_for_the_second(): void
    {
        // As a request that skips the page and sends everything as it was stored
        $this->app->make(BookingEditor::class)->save($this->booking, [
            'user_id' => $this->other->id,
            'field_values' => $this->fields('Cumpleaños de Ana', 8, '600123456'),
            'cancellation_reason' => 'Ana dudaba',
            'admin_notes' => ' Llamar a Ana ',
        ]);
        $this->app->make(UserServiceInterface::class)->anonymize($this->ana->id);

        $row = $this->booking->refresh();
        $this->assertSame($this->other->id, $row->user_id);
        $this->assertSame([['num_participants', 8]], $this->stored($row));
        $this->assertNull($row->cancellation_reason);
        $this->assertNull($row->admin_notes);
        $copy = json_encode($this->app->make(BookingsPersonalDataSource::class)->exportFor(PersonalDataSubject::forAccount($this->other->id)), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString($this->booking->id, $copy);
        $this->assertStringNotContainsString('Ana', $copy);
        $this->assertStringNotContainsString('600123456', $copy);
    }

    public function test_only_what_is_written_again_goes_with_the_new_person(): void
    {
        $this->app->make(BookingEditor::class)->save($this->booking, [
            'user_id' => $this->other->id,
            'field_values' => $this->fields('Partida de rol', 5, '600123456'),
            'admin_notes' => 'Pagada',
        ]);

        $row = $this->booking->refresh();
        $this->assertSame([['activity_name', 'Partida de rol'], ['num_participants', 5]], $this->stored($row));
        $this->assertNull($row->cancellation_reason);
        $this->assertSame('Pagada', $row->admin_notes);
    }

    public function test_choosing_somebody_else_empties_the_texts_on_the_page(): void
    {
        $page = $this->editing()
            ->set('data.user_id', $this->other->id)
            ->assertSet('data.admin_notes', null)
            ->assertSet('data.cancellation_reason', null)
            ->assertSet('data.field_values.activity_name', null)
            ->assertSet('data.field_values.contact_phone', null)
            ->assertSet('data.field_values.num_participants', 8);

        $page->set('data.admin_notes', 'Pagada')->call('save')->assertHasNoErrors();

        $row = $this->booking->refresh();
        $this->assertSame([$this->other->id, 'Pagada'], [$row->user_id, $row->admin_notes]);
        $this->assertSame([['num_participants', 8]], $this->stored($row));
    }

    public function test_going_back_to_the_same_person_brings_their_texts_back(): void
    {
        $this->editing()
            ->set('data.user_id', $this->other->id)
            ->set('data.user_id', $this->ana->id)
            ->assertSet('data.admin_notes', 'Llamar a Ana')
            ->assertSet('data.field_values.contact_phone', '600123456')
            ->call('save')
            ->assertHasNoErrors();

        $row = $this->booking->refresh();
        $this->assertSame('Llamar a Ana', $row->admin_notes);
        $this->assertSame([['activity_name', 'Cumpleaños de Ana'], ['num_participants', 8], ['contact_phone', '600123456']], $this->stored($row));
    }

    public function test_the_reason_written_while_handing_it_over_and_cancelling_is_kept(): void
    {
        $this->editing()
            ->set('data.user_id', $this->other->id)
            ->set('data.status', 'cancelled')
            ->set('data.cancellation_reason', 'Obras en el local')
            ->call('save')
            ->assertHasNoErrors();

        $row = $this->booking->refresh();
        $this->assertSame(['cancelled', 'Obras en el local'], [$row->status->value, $row->cancellation_reason]);
    }

    public function test_a_booking_refused_to_somebody_who_is_gone_is_not_moved_either(): void
    {
        Event::fake([BookingMoved::class]);
        // Erased between the form's own check and the save
        $this->app->instance(BookingAccountInterface::class, new class implements BookingAccountInterface
        {
            public function hold(string $userId): void
            {
                throw AccountUnavailableException::cannotBook($userId);
            }

            public function isAnonymized(string $userId): bool
            {
                return false;
            }
        });

        $this->editing()
            ->set('data.user_id', $this->other->id)
            ->set('data.date', '2026-11-21')
            ->call('save')
            ->assertHasErrors(['data.user_id']);

        $this->assertSame('2026-11-20', $this->booking->refresh()->date->format('Y-m-d'));
        Event::assertNotDispatched(BookingMoved::class);
    }

    /**
     * @return Testable<EditBooking>
     */
    private function editing(): Testable
    {
        return Livewire::test(EditBooking::class, ['record' => $this->booking->id]);
    }

    /**
     * @return list<array{field_key: string, field_label: string, value: mixed, visibility: string}>
     */
    private function fields(string $activity, int $people, string $phone): array
    {
        return array_map(
            static fn (string $key, mixed $value): array => ['field_key' => $key, 'field_label' => $key, 'value' => $value, 'visibility' => 'public'],
            ['activity_name', 'num_participants', 'contact_phone'],
            [$activity, $people, $phone],
        );
    }

    /**
     * @return list<array{string, mixed}> the fields with an answer
     */
    private function stored(BookingModel $booking): array
    {
        return array_values(array_filter(
            array_map(static fn (array $field): array => [$field['field_key'], $field['value']], $booking->field_values ?? []),
            static fn (array $field): bool => $field[1] !== null,
        ));
    }
}
