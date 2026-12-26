<?php

declare(strict_types=1);

namespace Modules\VenueBookings\Infrastructure\Legal;

use App\Application\Legal\Contracts\AbstractPrivacyPolicyPieces;
use App\Application\Legal\DTOs\PolicyLineDTO;
use App\Application\Legal\DTOs\PolicyListItemDTO;
use App\Domain\Legal\Enums\PolicyListSlot;

/**
 * What the privacy policy says about the bookings (venue-bookings#210). In Spanish and written here, as the
 * policy is only put together in Spanish. It has no dependencies: the core also asks for it while the module is
 * off.
 *
 * The block «Inscripciones y reservas» is the core's, shared with the modules people sign up to: this only puts
 * the bookings in it. Whoever changes what is kept of a booking, or who sees it, goes over these texts too.
 */
final class VenueBookingsPolicyPieces extends AbstractPrivacyPolicyPieces
{
    public function recipients(): array
    {
        return [new PolicyLineDTO('Cualquier persona, que puede ver en el calendario de reservas el espacio, el día, el horario y el estado de su reserva. También los datos del formulario y la actividad ligada a la reserva, si la asociación decide mostrarlos. Quién ha reservado solo lo ven la asociación y usted.')];
    }

    public function leaving(): array
    {
        return [new PolicyLineDTO('Al anonimizar la cuenta se cancelan sus reservas futuras que no estén ligadas a una actividad.')];
    }

    public function listItems(): array
    {
        return [
            new PolicyListItemDTO(PolicyListSlot::Bookings, 'sus reservas'),
            new PolicyListItemDTO(PolicyListSlot::Participation, 'reservas'),
            new PolicyListItemDTO(PolicyListSlot::Notes, 'sus reservas'),
            new PolicyListItemDTO(PolicyListSlot::OwnRecords, 'reservas'),
            new PolicyListItemDTO(PolicyListSlot::MandatoryNotices, 'reservas'),
        ];
    }
}
