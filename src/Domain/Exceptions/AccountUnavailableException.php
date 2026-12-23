<?php

declare(strict_types=1);

namespace Modules\VenueBookings\Domain\Exceptions;

use DomainException;

/**
 * The account was deactivated or anonymized: no booking is made in its name.
 */
final class AccountUnavailableException extends DomainException
{
    public static function cannotBook(string $userId): self
    {
        return new self("Account {$userId} is no longer active.");
    }
}
