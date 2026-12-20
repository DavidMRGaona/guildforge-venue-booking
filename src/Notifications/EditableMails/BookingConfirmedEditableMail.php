<?php

declare(strict_types=1);

namespace Modules\VenueBookings\Notifications\EditableMails;

use App\Domain\Mail\Content\MailContentDocument;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Messages\MailMessage;
use Modules\VenueBookings\Notifications\BookingConfirmedNotification;

/**
 * The «booking confirmed» mail as an editable mail.
 */
final readonly class BookingConfirmedEditableMail extends BookingEditableMail
{
    public const string KEY = 'venue-bookings.booking_confirmed';

    public function key(): string
    {
        return self::KEY;
    }

    public function preview(?MailContentDocument $document, ?string $variant): MailMessage
    {
        return BookingConfirmedNotification::preview($document)->toMail(new AnonymousNotifiable);
    }
}
