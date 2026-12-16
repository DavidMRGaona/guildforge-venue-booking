<?php

declare(strict_types=1);

namespace Modules\VenueBookings\Infrastructure\Analytics;

use App\Application\Analytics\DTOs\UsageEventDefinitionDTO;
use App\Application\Analytics\DTOs\UsageFilterDTO;
use App\Application\Analytics\DTOs\UsagePropertyDTO;
use Modules\VenueBookings\Domain\Enums\BookableResourceStatus;
use Modules\VenueBookings\Domain\Enums\BookingStatus;
use Modules\VenueBookings\Infrastructure\Persistence\Eloquent\Models\BookableResourceModel;

/**
 * What the module tells the site's usage analytics (core#943, core#944). Only closed values,
 * counts in buckets and yes or no: never a text, a person or the id of a booking or a space.
 * Spaces are the administration's data, so they appear only as a filter, by slug.
 */
final class VenueBookingsUsageEvents
{
    public const string BOOKING_CREATED = 'venue-bookings.booking.created';

    public const string BOOKING_CANCELLED = 'venue-bookings.booking.cancelled';

    public const string BOOKING_EXPIRED = 'venue-bookings.booking.expired';

    public const string BOOKING_PAGE = 'VenueBookings/Index';

    /**
     * @return list<UsageEventDefinitionDTO>
     */
    public static function definitions(): array
    {
        return [
            new UsageEventDefinitionDTO(self::BOOKING_CREATED, 'Reserva hecha en la web', [
                'slot_bucket' => UsagePropertyDTO::bucket(),
                'status' => UsagePropertyDTO::choice([BookingStatus::Pending->value, BookingStatus::Confirmed->value]),
                'linked' => UsagePropertyDTO::boolean(),
            ]),
            new UsageEventDefinitionDTO(self::BOOKING_CANCELLED, 'Reserva cancelada desde la web', [
                'by' => UsagePropertyDTO::choice(['owner', 'staff']),
                'was_confirmed' => UsagePropertyDTO::boolean(),
            ]),
            new UsageEventDefinitionDTO(self::BOOKING_EXPIRED, 'Reserva pendiente caducada', []),
        ];
    }

    /**
     * @return list<UsageFilterDTO>
     */
    public static function filters(): array
    {
        return [
            UsageFilterDTO::fromData(
                'space',
                self::BOOKING_PAGE,
                static fn (): array => BookableResourceModel::query()
                    ->where('status', BookableResourceStatus::Active->value)
                    ->pluck('slug')
                    ->all(),
            ),
            UsageFilterDTO::closed('view', self::BOOKING_PAGE, ['month', 'week', 'day']),
        ];
    }
}
