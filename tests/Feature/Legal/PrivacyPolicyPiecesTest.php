<?php

declare(strict_types=1);

namespace Modules\VenueBookings\Tests\Feature\Legal;

use App\Application\Legal\Services\PrivacyPolicyAssemblerInterface;
use App\Domain\Legal\Enums\PolicyListSlot;
use App\Domain\PersonalData\ValueObjects\PersonalDataSubject;
use App\Infrastructure\Persistence\Eloquent\Models\EventModel;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Modules\VenueBookings\Domain\Enums\BookingStatus;
use Modules\VenueBookings\Infrastructure\PersonalData\BookingsPersonalDataSource;
use Modules\VenueBookings\Tests\Support\MakesBookings;
use Tests\Support\Legal\PrivacyPolicyPiecesTestCase;

/**
 * What the privacy policy says of the bookings (venue-bookings#210), against what the module does.
 */
final class PrivacyPolicyPiecesTest extends PrivacyPolicyPiecesTestCase
{
    use MakesBookings;

    protected ?string $moduleName = 'venue-bookings';

    public function test_the_policy_is_written_with_the_text_of_the_module(): void
    {
        $policy = $this->app->make(PrivacyPolicyAssemblerInterface::class)->assemble();

        $this->assertContains('venue-bookings', $policy->ownTextModules);
        $this->assertNotContains('venue-bookings', $policy->reserveModules);
        $this->assertNotContains('venue-bookings', array_map(static fn ($gap): string => $gap->module, $policy->gaps));

        foreach (['<h3>Reservas</h3>', 'para gestionar sus reservas', 'Notas internas sobre sus reservas.', 'Datos de reservas de quien tiene cuenta', 'puede ver en el calendario de reservas'] as $said) {
            $this->assertStringContainsString($said, $policy->html);
        }
    }

    /**
     * The core writes the sentences, shared with other modules: this only says where the bookings go.
     */
    public function test_the_bookings_are_named_wherever_the_core_lists_them(): void
    {
        $said = [];

        foreach ($this->policyPieces()->listItems as $item) {
            $said[$item->slot->value] = $item->text;
        }

        $this->assertEquals([
            PolicyListSlot::Bookings->value => 'sus reservas',
            PolicyListSlot::Participation->value => 'reservas',
            PolicyListSlot::Notes->value => 'sus reservas',
            PolicyListSlot::OwnRecords->value => 'reservas',
            PolicyListSlot::MandatoryNotices->value => 'reservas',
        ], $said);
    }

    /**
     * «Cualquier persona, que puede ver…»: a visitor gets the booking and never whose it is
     */
    public function test_a_visitor_sees_the_booking_and_never_whose_it_is_as_the_policy_says(): void
    {
        $said = $this->policyPieces()->recipients[0]->text;
        $this->assertStringStartsWith('Cualquier persona, que puede ver en el calendario de reservas el espacio, el día, el horario y el estado de su reserva', $said);
        $this->assertStringContainsString('Quién ha reservado solo lo ven la asociación y usted.', $said);

        $this->assertStringContainsString('También los datos del formulario y la actividad ligada a la reserva, si la asociación decide mostrarlos.', $said);

        $this->travelTo('2026-11-10 12:00:00');
        $this->setUpRoom();
        config()->set('modules.settings.venue-bookings.predefined_fields', [
            'activity_name' => ['enabled' => true, 'required' => false, 'visibility' => 'public'],
            'contact_phone' => ['enabled' => true, 'required' => false, 'visibility' => 'admin_only'],
        ]);
        $booker = UserModel::factory()->create(['name' => 'Berta Roca', 'display_name' => 'Berta R.']);
        $booking = $this->makeBooking('confirmed', $booker, '2026-11-20');
        $booking->update(['field_values' => [
            ['field_key' => 'activity_name', 'field_label' => 'Nombre de la actividad', 'value' => 'Taller de pintura', 'visibility' => 'public'],
            ['field_key' => 'contact_phone', 'field_label' => 'Teléfono de contacto', 'value' => '612345678', 'visibility' => 'admin_only'],
        ]]);

        $calendar = (string) $this->getJson(route('bookings.api.events', ['resource_id' => $this->room->id, 'start' => '2026-11-16', 'end' => '2026-11-22']))
            ->assertOk()->assertJsonCount(1)->getContent();
        $detail = (string) $this->getJson(route('bookings.api.show', $booking->id))->assertOk()->getContent();

        foreach (['2026-11-20', '18:00', '20:00', 'confirmed'] as $seen) {
            $this->assertStringContainsString($seen, $calendar);
            $this->assertStringContainsString($seen, $detail);
        }

        $this->assertStringContainsString('Sala grande', $detail);
        $this->assertStringContainsString('Taller de pintura', $detail);

        foreach ([(string) $booker->id, 'Berta', $booker->email, '612345678'] as $hidden) {
            $this->assertStringNotContainsString($hidden, $calendar);
            $this->assertStringNotContainsString($hidden, $detail);
        }
    }

    /**
     * «Al anonimizar la cuenta se cancelan sus reservas futuras que no estén ligadas a una actividad»
     */
    public function test_the_bookings_to_come_are_cancelled_as_the_policy_says(): void
    {
        $this->assertSame('Al anonimizar la cuenta se cancelan sus reservas futuras que no estén ligadas a una actividad.', $this->policyPieces()->leaving[0]->text);
        $this->travelTo('2026-11-10 12:00:00');
        $this->setUpRoom();
        $user = UserModel::factory()->create();
        $alone = $this->makeBooking('confirmed', $user, '2026-11-20');
        $ofAnEvent = $this->makeBooking('confirmed', $user, '2026-11-21');
        $ofAnEvent->update(['event_id' => EventModel::factory()->create()->id]);

        $this->app->make(BookingsPersonalDataSource::class)->eraseFor(PersonalDataSubject::forAccount((string) $user->id));

        $this->assertSame(BookingStatus::Cancelled, $alone->refresh()->status);
        $this->assertSame(BookingStatus::Confirmed, $ofAnEvent->refresh()->status);
    }
}
