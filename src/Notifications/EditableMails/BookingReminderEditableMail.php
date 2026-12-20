<?php

declare(strict_types=1);

namespace Modules\VenueBookings\Notifications\EditableMails;

use App\Domain\Mail\Content\MailContentDocument;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Messages\MailMessage;
use Modules\VenueBookings\Notifications\BookingReminderNotification;

/**
 * The reminder before a booking starts, as an editable mail.
 */
final readonly class BookingReminderEditableMail extends BookingEditableMail
{
    public const string KEY = 'venue-bookings.booking_reminder';

    public function key(): string
    {
        return self::KEY;
    }

    public function preview(?MailContentDocument $document, ?string $variant): MailMessage
    {
        return BookingReminderNotification::preview($document)->toMail(new AnonymousNotifiable);
    }
}
