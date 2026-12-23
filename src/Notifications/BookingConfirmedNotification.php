<?php

declare(strict_types=1);

namespace Modules\VenueBookings\Notifications;

use App\Application\Mail\Contracts\HasMailCategory;
use App\Application\Mail\Contracts\HasMailSubject;
use App\Application\SiteNotifications\Contracts\HasSiteNotification;
use App\Domain\Mail\Content\MailContentDocument;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Modules\VenueBookings\Notifications\Concerns\AnnouncesOnSite;
use Modules\VenueBookings\Notifications\Concerns\BuildsEditableBookingMail;
use Modules\VenueBookings\Notifications\Concerns\FormatsBookingDate;
use Modules\VenueBookings\Notifications\EditableMails\BookingConfirmedEditableMail;
use Modules\VenueBookings\Notifications\EditableMails\BookingMailSample;
use Modules\VenueBookings\VenueBookingsServiceProvider;

final class BookingConfirmedNotification extends Notification implements HasMailCategory, HasMailSubject, HasSiteNotification, ShouldBeEncrypted, ShouldQueue
{
    use AnnouncesOnSite;
    use BuildsEditableBookingMail;
    use FormatsBookingDate;
    use Queueable;

    public function __construct(
        private readonly string $bookingId,
        private readonly string $userName,
        private readonly string $resourceName,
        private readonly string $date,
        private readonly string $startTime,
        private readonly string $endTime,
    ) {}

    public function mailCategory(): string
    {
        return VenueBookingsServiceProvider::MAIL_MY_BOOKINGS;
    }

    /**
     * @return array<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail', HasSiteNotification::CHANNEL];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return $this->editableBookingMail(
            BookingConfirmedEditableMail::KEY,
            'venue-bookings::messages.emails.booking_confirmed',
            $this->startTime.' - '.$this->endTime,
        );
    }

    /**
     * The mail as the panel's preview shows it: a sample booking and this unsaved content.
     */
    public static function preview(?MailContentDocument $document): self
    {
        $sample = BookingMailSample::make();

        return (new self(BookingMailSample::BOOKING_ID, $sample->name, $sample->resource, $sample->date, $sample->startTime, $sample->endTime))->previewing($document);
    }

    protected function siteTitle(): string
    {
        return __('venue-bookings::messages.notices.confirmed', $this->siteReplacements());
    }

    protected function siteIcon(): string
    {
        return 'calendar-check';
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'booking_id' => $this->bookingId,
            'user_name' => $this->userName,
            'resource_name' => $this->resourceName,
            'date' => $this->date,
            'start_time' => $this->startTime,
            'end_time' => $this->endTime,
            'type' => 'booking_confirmed',
        ];
    }
}
