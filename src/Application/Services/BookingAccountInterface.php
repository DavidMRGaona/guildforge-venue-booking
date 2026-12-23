<?php

declare(strict_types=1);

namespace Modules\VenueBookings\Application\Services;

use Modules\VenueBookings\Domain\Exceptions\AccountUnavailableException;

/**
 * The account a booking belongs to, as whoever writes a booking has to look at it
 * (venue-bookings#188).
 */
interface BookingAccountInterface
{
    /**
     * Holds the account until the transaction ends, as its erasure does, so that whichever comes
     * second sees what the first one left. Call it in a transaction, before touching a booking.
     *
     * @throws AccountUnavailableException when it is deactivated, anonymized or gone
     */
    public function hold(string $userId): void;

    /**
     * Whether it names nobody any more: nothing may be written about it either.
     */
    public function isAnonymized(string $userId): bool;
}
