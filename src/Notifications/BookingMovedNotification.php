<?php

declare(strict_types=1);

namespace Modules\VenueBookings\Notifications;

use App\Application\Mail\Contracts\HasMailCategory;
use App\Application\Mail\Contracts\HasMailSubject;
use App\Application\SiteNotifications\Contracts\HasSiteNotification;
use App\Domain\Mail\Content\MailContentDocument;
use App\Notifications\Support\LiteralMailLine;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Modules\VenueBookings\Notifications\Concerns\AnnouncesOnSite;
use Modules\VenueBookings\Notifications\Concerns\BuildsEditableBookingMail;
use Modules\VenueBookings\Notifications\Concerns\FormatsBookingDate;
use Modules\VenueBookings\Notifications\EditableMails\BookingMailSample;
use Modules\VenueBookings\Notifications\EditableMails\BookingMovedEditableMail;
use Modules\VenueBookings\VenueBookingsServiceProvider;

/**
 * Tells whoever made a booking that the staff moved it. Dates and times are the venue's
 * wall-clock values, as stored, so they are shown as they are.
 */
final class BookingMovedNotification extends Notification implements HasMailCategory, HasMailSubject, HasSiteNotification, ShouldBeEncrypted, ShouldQueue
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
        private readonly string $previousResourceName,
        private readonly string $previousDate,
        private readonly string $previousStartTime,
        private readonly string $previousEndTime,
    ) {
        // Queued only once the move is committed
        $this->afterCommit();
    }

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
        $lines = 'venue-bookings::messages.emails.booking_moved';

        return $this->editableBookingMail(
            BookingMovedEditableMail::KEY,
            $lines,
            $this->range($this->startTime, $this->endTime),
            values: [
                'previous_resource' => $this->previousResourceName,
                'previous_date' => $this->displayDate($this->previousDate),
                'previous_start_time' => $this->clockTime($this->previousStartTime),
                'previous_end_time' => $this->clockTime($this->previousEndTime),
            ],
            moreData: fn (MailMessage $mail): MailMessage => $mail
                ->line(LiteralMailLine::labelled(__("{$lines}.before"), $this->previousResourceName, ', '
                    .$this->displayDate($this->previousDate).', '
                    .$this->range($this->previousStartTime, $this->previousEndTime))),
        );
    }

    /**
     * The mail as the panel's preview shows it: a sample booking and this unsaved content.
     */
    public static function preview(?MailContentDocument $document): self
    {
        $sample = BookingMailSample::make();

        return (new self(BookingMailSample::BOOKING_ID, $sample->name, $sample->resource, $sample->date, $sample->startTime, $sample->endTime,
            $sample->previousResource, $sample->previousDate, $sample->previousStartTime, $sample->previousEndTime))->previewing($document);
    }

    protected function siteTitle(): string
    {
        return __('venue-bookings::messages.notices.moved', $this->siteReplacements());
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
            'previous_resource_name' => $this->previousResourceName,
            'previous_date' => $this->previousDate,
            'previous_start_time' => $this->previousStartTime,
            'previous_end_time' => $this->previousEndTime,
            'type' => 'booking_moved',
        ];
    }

    private function range(string $start, string $end): string
    {
        return substr($start, 0, 5).' - '.substr($end, 0, 5);
    }
}
