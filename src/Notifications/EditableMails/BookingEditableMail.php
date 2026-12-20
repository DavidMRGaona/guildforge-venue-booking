<?php

declare(strict_types=1);

namespace Modules\VenueBookings\Notifications\EditableMails;

use App\Application\Mail\Content\Contracts\EditableMailInterface;
use App\Application\Mail\Content\DTOs\EditableMailSlotsDTO;
use App\Application\Mail\Content\DTOs\MailPlaceholderDTO;
use App\Domain\Mail\Content\MailButton;

/**
 * What the mails whoever booked receives have in common as editable mails (venue-bookings#182):
 * the association may change the subject, the general line before the booking's data and a closing
 * line, and where the mail allows it the «Ver mis reservas» button and two buttons of its own. The
 * greeting and the lines with the space, the day, the times and the reason stay.
 */
abstract readonly class BookingEditableMail implements EditableMailInterface
{
    private const string MODULE_PREFIX = 'venue-bookings.';

    public function label(): string
    {
        return __($this->editableTranslation('label'));
    }

    public function description(): string
    {
        return __($this->editableTranslation('description'));
    }

    public function placeholders(): array
    {
        return [
            $this->placeholder('name'),
            $this->placeholder('site'),
            $this->placeholder('resource'),
            $this->placeholder('date'),
            $this->placeholder('start_time'),
            $this->placeholder('end_time'),
            $this->placeholder('bookings_url', isLink: true),
            ...$this->extraPlaceholders(),
        ];
    }

    public function slots(): EditableMailSlotsDTO
    {
        $buttons = $this->offersButtons();

        return new EditableMailSlotsDTO(subject: true, body: true, signOff: true, mainButton: $buttons, extraButtons: $buttons);
    }

    public function defaultSubject(): string
    {
        return __($this->mailTranslation('subject'), ['resource' => '{{resource}}', 'date' => '{{date}}']);
    }

    public function defaultBody(): string
    {
        return '<p>'.e(__($this->mailTranslation('intro'))).'</p>';
    }

    public function defaultSignOff(): string
    {
        return '';
    }

    public function defaultMainButton(): ?MailButton
    {
        return $this->offersButtons() ? new MailButton(__($this->mailTranslation('view_bookings')), '{{bookings_url}}') : null;
    }

    public function variants(): array
    {
        return [];
    }

    /**
     * Whether the association may change the main button and add its own; «only text» otherwise.
     */
    protected function offersButtons(): bool
    {
        return true;
    }

    /**
     * What only this mail knows, after the placeholders every booking mail offers.
     *
     * @return list<MailPlaceholderDTO>
     */
    protected function extraPlaceholders(): array
    {
        return [];
    }

    protected function placeholder(string $name, bool $isLink = false, bool $mayBeEmpty = false): MailPlaceholderDTO
    {
        return new MailPlaceholderDTO(
            $name,
            __('venue-bookings::messages.emails.editable.placeholders.'.$name),
            isLink: $isLink,
            mayBeEmpty: $mayBeEmpty,
        );
    }

    /**
     * The mail's own translations, `booking_received` for `venue-bookings.booking_received`.
     */
    private function mailTranslation(string $line): string
    {
        return 'venue-bookings::messages.emails.'.$this->type().'.'.$line;
    }

    private function editableTranslation(string $line): string
    {
        return 'venue-bookings::messages.emails.editable.'.$this->type().'.'.$line;
    }

    private function type(): string
    {
        return substr($this->key(), strlen(self::MODULE_PREFIX));
    }
}
