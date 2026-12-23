<?php

declare(strict_types=1);

namespace Modules\VenueBookings\Infrastructure\PersonalData;

use App\Application\PersonalData\Contracts\PersonalDataSourceInterface;
use App\Application\PersonalData\DTOs\PersonalDataCategoryDTO;
use App\Application\PersonalData\DTOs\PersonalDataErasureDTO;
use App\Application\PersonalData\DTOs\PersonalDataExportDTO;
use App\Application\PersonalData\DTOs\PersonalDataRecordDTO;
use App\Application\Services\TimezoneServiceInterface;
use App\Domain\PersonalData\PersonalDataLegalBasis;
use App\Domain\PersonalData\ValueObjects\PersonalDataSubject;
use App\Infrastructure\Persistence\Eloquent\Models\EventModel;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Illuminate\Support\Facades\DB;
use Modules\VenueBookings\Application\Services\BookingMailSubjects;
use Modules\VenueBookings\Application\Services\ModuleIntegrationServiceInterface;
use Modules\VenueBookings\Domain\Enums\BookingStatus;
use Modules\VenueBookings\Domain\ValueObjects\BookingFieldConfig;
use Modules\VenueBookings\Infrastructure\Persistence\Eloquent\Models\BookingModel;
use Modules\VenueBookings\Infrastructure\Services\BookingSettingsReader;

/**
 * The bookings of an account (venue-bookings#188): the booking itself, what was written in its form
 * and what the staff wrote about it. Bookings are always made in the name of an account, so an
 * address with no account has none.
 *
 * Erasing empties what was written and keeps the history of the space: which one, when, how it ended
 * and how many people came. The account id stays: once the account is anonymized it names nobody.
 * A booking still to come is cancelled, since nobody would turn up, unless it is linked to an
 * activity that may go on without the person.
 */
final readonly class BookingsPersonalDataSource implements PersonalDataSourceInterface
{
    public const string KEY = 'venue-bookings.bookings';

    private const string PREFIX = 'venue-bookings::personal_data.bookings.';

    /** The longest number taken for a number of people: far shorter than a phone */
    private const int HEADCOUNT_DIGITS = 5;

    public function __construct(
        private TimezoneServiceInterface $timezone,
        private BookingSettingsReader $settings,
        private ModuleIntegrationServiceInterface $integration,
    ) {}

    public function key(): string
    {
        return self::KEY;
    }

    public function label(): string
    {
        return __(self::PREFIX.'label');
    }

    public function describe(): array
    {
        return array_map(static fn (string $category): PersonalDataCategoryDTO => new PersonalDataCategoryDTO(
            __(self::PREFIX."categories.{$category}.label"),
            __(self::PREFIX."categories.{$category}.purpose"),
            PersonalDataLegalBasis::Contract,
        ), ['booking', 'answers', 'organisation_notes']);
    }

    public function exportFor(PersonalDataSubject $subject): PersonalDataExportDTO
    {
        if (! $subject->isAccount()) {
            return PersonalDataExportDTO::nothing();
        }

        $bookings = BookingModel::query()
            ->with('resource')
            ->where('user_id', $subject->userId())
            ->orderBy('date')
            ->orderBy('start_time')
            ->orderBy('id')
            ->get();

        if ($bookings->isEmpty()) {
            return PersonalDataExportDTO::nothing();
        }

        // What the person may see of what the booking is for, not what the staff may
        $person = UserModel::query()->withTrashed()->find($subject->userId());
        $events = EventModel::query()
            ->whereKey($bookings->pluck('event_id')->filter()->unique()->values()->all())
            ->where('is_published', true)
            ->pluck('title', 'id')
            ->all();

        $data = [];
        $records = [];

        foreach ($bookings as $booking) {
            $answers = $this->answers($booking);
            $links = $this->links($booking, $events, $person);
            $data[] = $this->row($booking, $answers, $links);
            $records[] = $this->record($booking, $answers, $links);
        }

        return new PersonalDataExportDTO(['bookings' => $data], $records);
    }

    public function eraseFor(PersonalDataSubject $subject): PersonalDataErasureDTO
    {
        if (! $subject->isAccount()) {
            return PersonalDataErasureDTO::erased();
        }

        return DB::transaction(function () use ($subject): PersonalDataErasureDTO {
            // Locked in id order: whoever is changing one of them waits, and then reads it emptied
            $bookings = BookingModel::query()
                ->where('user_id', $subject->userId())
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if ($bookings->isEmpty()) {
                return PersonalDataErasureDTO::erased();
            }

            foreach ($bookings as $booking) {
                $this->forget($booking);
            }

            return PersonalDataErasureDTO::anonymized();
        });
    }

    private function forget(BookingModel $booking): void
    {
        $changes = [
            'field_values' => $this->headcount($booking),
            'cancellation_reason' => null,
            'admin_notes' => null,
        ];

        if ($this->isLeftWithNobody($booking)) {
            // Without the usual event: it only tells whoever booked, who is leaving
            $changes += ['status' => BookingStatus::Cancelled, 'cancelled_at' => now()];
        }

        $booking->fill($changes);

        // A second run finds nothing to change and moves no date
        if ($booking->isDirty(array_keys($changes))) {
            $booking->save();
        }
    }

    /**
     * Still to come, and linked to no activity that could go on without whoever booked.
     */
    private function isLeftWithNobody(BookingModel $booking): bool
    {
        if (! $booking->status->isActive() || $booking->hasStarted()) {
            return false;
        }

        return array_all(
            [$booking->event_id, $booking->game_table_id, $booking->campaign_id, $booking->tournament_id],
            static fn (?string $link): bool => $link === null || $link === '',
        );
    }

    /**
     * How many people came, the one answer that is part of the history of the space. A custom field
     * may reuse its key, so only what reads as a number of people is kept.
     *
     * @return list<array<array-key, mixed>>|null
     */
    private function headcount(BookingModel $booking): ?array
    {
        $kept = array_values(array_filter(
            $this->fields($booking),
            static fn (array $field): bool => ($field['field_key'] ?? null) === BookingFieldConfig::NUM_PARTICIPANTS_KEY
                && is_scalar($field['value'] ?? null)
                && preg_match('/^\d{1,'.self::HEADCOUNT_DIGITS.'}$/D', (string) $field['value']) === 1,
        ));

        return $kept === [] ? null : $kept;
    }

    /**
     * What was written in the form, each with the name its field had then.
     *
     * @return list<array{question: string, answer: bool|int|float|string}>
     */
    private function answers(BookingModel $booking): array
    {
        $answers = [];

        foreach ($this->fields($booking) as $field) {
            $value = $field['value'] ?? null;
            $value = is_bool($value) || is_int($value) || is_float($value) ? $value : $this->textOf($value);

            if ($value === '') {
                continue;
            }

            $question = trim($this->textOf($field['field_label'] ?? null));
            $answers[] = ['question' => $question === '' ? __(self::PREFIX.'unnamed_field') : $question, 'answer' => $value];
        }

        return $answers;
    }

    /**
     * As stored, leaving out what is not a field: one odd row must not stop every copy and erasure.
     *
     * @return list<array<array-key, mixed>>
     */
    private function fields(BookingModel $booking): array
    {
        $stored = $booking->getAttribute('field_values');

        return array_values(array_filter(is_array($stored) ? $stored : [], is_array(...)));
    }

    private function textOf(mixed $value): string
    {
        if (is_bool($value)) {
            return __(self::PREFIX.($value ? 'yes' : 'no'));
        }

        if (is_array($value)) {
            return implode(', ', array_filter(array_map($this->textOf(...), $value), static fn (string $text): bool => $text !== ''));
        }

        return is_scalar($value) ? (string) $value : '';
    }

    /**
     * What the booking is for, by name as far as the person may see it.
     *
     * @param  array<array-key, string>  $events  titles of the published ones, by id
     * @return array<string, array{id: string, title: string|null}>
     */
    private function links(BookingModel $booking, array $events, ?UserModel $person): array
    {
        $links = [];

        if ($booking->event_id !== null) {
            $links['event'] = ['id' => $booking->event_id, 'title' => $events[$booking->event_id] ?? null];
        }

        if ($booking->game_table_id !== null) {
            $links['game_table'] = ['id' => $booking->game_table_id, 'title' => $this->integration->getGameTableNameVisibleTo($booking->game_table_id, $person)];
        }

        if ($booking->campaign_id !== null) {
            $links['campaign'] = ['id' => $booking->campaign_id, 'title' => $this->integration->getCampaignNameVisibleTo($booking->campaign_id, $person)];
        }

        if ($booking->tournament_id !== null) {
            $links['tournament'] = ['id' => $booking->tournament_id, 'title' => null];
        }

        return $links;
    }

    /**
     * @param  list<array{question: string, answer: bool|int|float|string}>  $answers
     * @param  array<string, array{id: string, title: string|null}>  $links
     * @return array<string, mixed>
     */
    private function row(BookingModel $booking, array $answers, array $links): array
    {
        return [
            'id' => $booking->id,
            'space' => $booking->resource->name,
            'date' => $booking->date->format('Y-m-d'),
            'start_time' => $booking->start_time,
            'end_time' => $booking->end_time,
            'timezone' => $this->settings->getTimezone(),
            'status' => $booking->status->value,
            'linked_to' => $links,
            'answers' => $answers,
            'cancellation_reason' => $booking->cancellation_reason,
            'organisation_notes' => $booking->admin_notes,
            'created_at' => $this->timezone->iso($booking->created_at),
            'confirmed_at' => $this->timezone->iso($booking->confirmed_at),
            'cancelled_at' => $this->timezone->iso($booking->cancelled_at),
            'reminder_sent_at' => $this->timezone->iso($booking->reminder_sent_at),
        ];
    }

    /**
     * @param  list<array{question: string, answer: bool|int|float|string}>  $answers
     * @param  array<string, array{id: string, title: string|null}>  $links
     */
    private function record(BookingModel $booking, array $answers, array $links): PersonalDataRecordDTO
    {
        $day = BookingMailSubjects::displayDate($booking->date->format('Y-m-d'));
        $fields = [
            __(self::PREFIX.'fields.space') => $booking->resource->name,
            __(self::PREFIX.'fields.date') => $day,
            __(self::PREFIX.'fields.time') => "{$booking->start_time} - {$booking->end_time}",
            __(self::PREFIX.'fields.status') => $booking->status->label(),
        ];

        foreach ($links as $kind => $link) {
            $fields[__("venue-bookings::messages.fields.{$kind}")] = $link['title']
                ?? __(self::PREFIX.($kind === 'event' ? 'unpublished_event' : 'untitled_link'));
        }

        foreach (['cancellation_reason' => $booking->cancellation_reason, 'organisation_notes' => $booking->admin_notes] as $field => $text) {
            if ($text !== null && $text !== '') {
                $fields[__(self::PREFIX."fields.{$field}")] = $text;
            }
        }

        foreach (['created_at', 'confirmed_at', 'cancelled_at', 'reminder_sent_at'] as $instant) {
            if ($booking->{$instant} !== null) {
                $fields[__(self::PREFIX."fields.{$instant}")] = $this->timezone->format($booking->{$instant});
            }
        }

        foreach ($answers as $answer) {
            $fields[$this->freeLabel($fields, $answer['question'])] = $this->textOf($answer['answer']);
        }

        return new PersonalDataRecordDTO(
            __(self::PREFIX.'title', ['space' => $booking->resource->name, 'date' => $day]),
            $fields,
        );
    }

    /**
     * A label no other field has, and never a number alone: the association names its fields freely,
     * and a record refuses a label PHP reads as a number.
     *
     * @param  array<array-key, string>  $fields
     */
    private function freeLabel(array $fields, string $question): string
    {
        if ((string) (int) $question === $question) {
            $question = __(self::PREFIX.'numbered_field', ['field' => $question]);
        }

        $label = $question;

        for ($copy = 2; array_key_exists($label, $fields); $copy++) {
            $label = "{$question} ({$copy})";
        }

        return $label;
    }
}
