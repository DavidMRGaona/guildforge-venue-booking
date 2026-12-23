<?php

declare(strict_types=1);

namespace Modules\VenueBookings\Infrastructure\Services;

use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Modules\VenueBookings\Application\Services\BookingAccountInterface;
use Modules\VenueBookings\Domain\Exceptions\AccountUnavailableException;

/**
 * `FOR NO KEY UPDATE`, as the core holds the account while it erases it; SQLite has no row locks.
 */
final readonly class LockedBookingAccount implements BookingAccountInterface
{
    public function hold(string $userId): void
    {
        $account = UserModel::query()
            ->withTrashed()
            ->whereKey($userId)
            ->lock('for no key update')
            ->first(['id', 'anonymized_at', 'deleted_at']);

        if ($account === null || $account->anonymized_at !== null || $account->deleted_at !== null) {
            throw AccountUnavailableException::cannotBook($userId);
        }
    }

    public function isAnonymized(string $userId): bool
    {
        return UserModel::query()
            ->withTrashed()
            ->whereKey($userId)
            ->whereNotNull('anonymized_at')
            ->exists();
    }
}
