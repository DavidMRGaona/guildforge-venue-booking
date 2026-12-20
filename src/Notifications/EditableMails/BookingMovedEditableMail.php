<?php

declare(strict_types=1);

namespace Modules\VenueBookings\Notifications\EditableMails;

use App\Domain\Mail\Content\MailContentDocument;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Messages\MailMessage;
use Modules\VenueBookings\Notifications\BookingMovedNotification;

/**
 * The «booking changed» mail as an editable mail; it also names what the booking was.
 */
final readonly class BookingMovedEditableMail extends BookingEditableMail
{
    public const string KEY = 'venue-bookings.booking_moved';

    public function key(): string
    {
        return self::KEY;
    }

    protected function extraPlaceholders(): array
    {
        return [
            $this->placeholder('previous_resource'),
            $this->placeholder('previous_date'),
            $this->placeholder('previous_start_time'),
            $this->placeholder('previous_end_time'),
        ];
    }

    public function preview(?MailContentDocument $document, ?string $variant): MailMessage
    {
        return BookingMovedNotification::preview($document)->toMail(new AnonymousNotifiable);
    }
}
