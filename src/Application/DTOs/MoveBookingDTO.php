<?php

declare(strict_types=1);

namespace Modules\VenueBookings\Application\DTOs;

final readonly class MoveBookingDTO
{
    public function __construct(
        public string $bookingId,
        public string $resourceId,
        public string $date,
        public string $startTime,
        public string $endTime,
        // Whether whoever made the booking is mailed about the move (the settings may still say no)
        public bool $notifyOwner = true,
        // Somebody else it is handed to in the same save: held before the booking, as an erasure does
        public ?string $handedTo = null,
    ) {}
}
