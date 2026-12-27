<?php

declare(strict_types=1);

namespace Modules\VenueBookings\Infrastructure\Services;

use App\Domain\Profiles\PublicName;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;

/**
 * How the website names whoever booked, also to who manages bookings there (#213): by their public
 * name, or saying that they have none. The account name is only for the panel and the notices to
 * the team.
 */
final class BookerName
{
    public static function of(?UserModel $account): string
    {
        if (! $account instanceof UserModel) {
            return (string) __('venue-bookings::messages.fields.account_gone');
        }

        // An anonymized account goes by the name the site gave it, which is nobody's
        if ($account->anonymized_at !== null) {
            return $account->name;
        }

        $publicName = $account->display_name;

        return $publicName === null || PublicName::isMissing($publicName)
            ? (string) __('venue-bookings::messages.fields.no_public_name')
            : trim($publicName);
    }
}
