<?php

declare(strict_types=1);

namespace Modules\VenueBookings\Notifications\EditableMails;

use App\Domain\Mail\Content\MailContentDocument;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Messages\MailMessage;
use Modules\VenueBookings\Notifications\BookingCancelledNotification;

/**
 * The «booking cancelled» mail as an editable mail, only text: its button stays the module's.
 */
final readonly class BookingCancelledEditableMail extends BookingEditableMail
{
    public const string KEY = 'venue-bookings.booking_cancelled';

    public function key(): string
    {
        return self::KEY;
    }

    protected function offersButtons(): bool
    {
        return false;
    }

    protected function extraPlaceholders(): array
    {
        return [$this->placeholder('reason', mayBeEmpty: true)];
    }

    public function preview(?MailContentDocument $document, ?string $variant): MailMessage
    {
        return BookingCancelledNotification::preview($document)->toMail(new AnonymousNotifiable);
    }
}
