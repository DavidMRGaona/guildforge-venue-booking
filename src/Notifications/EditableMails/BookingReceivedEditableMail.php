<?php

declare(strict_types=1);

namespace Modules\VenueBookings\Notifications\EditableMails;

use App\Domain\Mail\Content\MailContentDocument;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Messages\MailMessage;
use Modules\VenueBookings\Notifications\BookingReceivedNotification;

/**
 * The «booking received» mail, sent while a booking waits for approval, as an editable mail.
 */
final readonly class BookingReceivedEditableMail extends BookingEditableMail
{
    public const string KEY = 'venue-bookings.booking_received';

    public function key(): string
    {
        return self::KEY;
    }

    public function preview(?MailContentDocument $document, ?string $variant): MailMessage
    {
        return BookingReceivedNotification::preview($document)->toMail(new AnonymousNotifiable);
    }
}
