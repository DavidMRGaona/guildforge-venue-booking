<?php

declare(strict_types=1);

namespace Modules\VenueBookings\Notifications\EditableMails;

use App\Application\Services\TimezoneServiceInterface;
use DateInterval;

/**
 * The booking the panel's preview shows (venue-bookings#182): a made-up one a week from today,
 * never a real booking or person.
 */
final readonly class BookingMailSample
{
    public const string BOOKING_ID = '00000000-0000-7000-8000-000000000000';

    private function __construct(
        public string $name,
        public string $resource,
        public string $date,
        public string $startTime,
        public string $endTime,
        public string $previousResource,
        public string $previousDate,
        public string $previousStartTime,
        public string $previousEndTime,
        public string $reason,
    ) {}

    public static function make(): self
    {
        $day = app(TimezoneServiceInterface::class)->today()->add(new DateInterval('P7D'));

        return new self(
            name: __('venue-bookings::messages.emails.editable.sample.name'),
            resource: __('venue-bookings::messages.emails.editable.sample.resource'),
            date: $day->format('Y-m-d'),
            startTime: '18:00',
            endTime: '21:00',
            previousResource: __('venue-bookings::messages.emails.editable.sample.previous_resource'),
            previousDate: $day->sub(new DateInterval('P1D'))->format('Y-m-d'),
            previousStartTime: '17:00',
            previousEndTime: '20:00',
            reason: __('venue-bookings::messages.emails.editable.sample.reason'),
        );
    }
}
