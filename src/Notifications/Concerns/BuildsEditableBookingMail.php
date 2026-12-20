<?php

declare(strict_types=1);

namespace Modules\VenueBookings\Notifications\Concerns;

use App\Application\Mail\Content\DTOs\ResolvedMailContentDTO;
use App\Application\Mail\Content\Services\EditableMailContentInterface;
use App\Application\Services\SiteBrandingServiceInterface;
use App\Domain\Mail\Content\MailContentDocument;
use App\Notifications\Support\EditableMailMessage;
use Closure;
use Illuminate\Notifications\Messages\MailMessage;
use Modules\VenueBookings\Notifications\Support\LiteralValueLine;

/**
 * The mail whoever booked receives, with what the association changed from the panel
 * (venue-bookings#182): greeting, the booking's data and its reason stay as the module writes them,
 * with what people wrote kept as text (venue-bookings#184);
 * subject, general line, buttons and closing line come from the panel wherever it changed them, and
 * say what they always said otherwise. Reads what the notification holds (userName, resourceName,
 * date, startTime, endTime) and the day as FormatsBookingDate shows it.
 */
trait BuildsEditableBookingMail
{
    /** The panel's preview: this unsaved content (null: the original text) instead of the stored one */
    private bool $previewing = false;

    private ?MailContentDocument $previewDocument = null;

    private function previewing(?MailContentDocument $document): static
    {
        $this->previewing = true;
        $this->previewDocument = $document;

        return $this;
    }

    /**
     * @param  string  $editableKey  the mail's key in the panel
     * @param  string  $lines  the prefix of the mail's translations
     * @param  string  $time  the times as the data line shows them
     * @param  array<string, string>  $values  placeholders only this mail offers
     * @param  (Closure(MailMessage): MailMessage)|null  $moreData  data lines after the times
     * @param  bool  $editableButtons  false for «only text» mails: their button stays the module's
     */
    private function editableBookingMail(
        string $editableKey,
        string $lines,
        string $time,
        array $values = [],
        ?Closure $moreData = null,
        bool $editableButtons = true,
    ): MailMessage {
        $content = $this->editableContent($editableKey, [...$this->bookingValues(), ...$values]);
        $date = $this->displayDate($this->date);

        $mail = EditableMailMessage::subject(new MailMessage, $content, __("{$lines}.subject", [
            'resource' => $this->resourceName,
            'date' => $date,
        ]))
            // @phpstan-ignore argument.type (the greeting is printed with {{ }}, which takes any Htmlable)
            ->greeting(LiteralValueLine::translated("{$lines}.greeting", ['name' => $this->userName]));

        EditableMailMessage::body($mail, $content, static fn (MailMessage $mail): MailMessage => $mail
            ->line(__("{$lines}.intro")));

        $mail->line(LiteralValueLine::labelled(__("{$lines}.resource"), $this->resourceName))
            ->line('**'.__("{$lines}.date").':** '.$date)
            ->line('**'.__("{$lines}.time").':** '.$time);

        if ($moreData instanceof Closure) {
            $moreData($mail);
        }

        if ($editableButtons) {
            EditableMailMessage::action($mail, $content, __("{$lines}.view_bookings"), $this->bookingsUrl());
            EditableMailMessage::extraButtons($mail, $content);
        } else {
            $mail->action(__("{$lines}.view_bookings"), $this->bookingsUrl());
        }

        return EditableMailMessage::signOff($mail, $content, static fn (MailMessage $mail): MailMessage => $mail);
    }

    /**
     * What every booking mail may name: values are plain text, the core escapes them.
     *
     * @return array<string, string>
     */
    private function bookingValues(): array
    {
        return [
            'name' => $this->userName,
            'site' => app(SiteBrandingServiceInterface::class)->siteName(),
            'resource' => $this->resourceName,
            'date' => $this->displayDate($this->date),
            'start_time' => $this->clockTime($this->startTime),
            'end_time' => $this->clockTime($this->endTime),
            'bookings_url' => $this->bookingsUrl(),
        ];
    }

    /**
     * A wall-clock time of the venue as people read it (18:00), whether stored with seconds or not.
     */
    private function clockTime(string $time): string
    {
        return substr($time, 0, 5);
    }

    private function bookingsUrl(): string
    {
        return url('/reservas/mis-reservas');
    }

    /**
     * @param  array<string, string>  $values
     */
    private function editableContent(string $key, array $values): ResolvedMailContentDTO
    {
        $editable = app(EditableMailContentInterface::class);

        if (! $this->previewing) {
            return $editable->for($key, $values);
        }

        return $this->previewDocument instanceof MailContentDocument
            ? $editable->resolve($key, $this->previewDocument, $values)
            : ResolvedMailContentDTO::original();
    }
}
