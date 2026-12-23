<?php

declare(strict_types=1);

namespace Modules\VenueBookings\Infrastructure\Services;

use Modules\VenueBookings\Domain\ValueObjects\BookingFieldConfig;
use Modules\VenueBookings\Infrastructure\Persistence\Eloquent\Models\BookingModel;

/**
 * What people write in a booking or about it (venue-bookings#188). It belongs to whoever has the
 * booking: it goes when their account is erased and when the booking is handed to somebody else.
 * How many people came is the one answer that says nothing about anybody, so it stays.
 *
 * @phpstan-type Fields list<array<array-key, mixed>>
 */
final class BookingTexts
{
    public const array COLUMNS = ['field_values', 'cancellation_reason', 'admin_notes'];

    /** The longest number taken for a number of people: far shorter than a phone */
    private const int HEADCOUNT_DIGITS = 5;

    /**
     * As stored, leaving out what is not a field: one odd row must not stop every copy and erasure.
     *
     * @return Fields
     */
    public static function fields(mixed $stored): array
    {
        return array_values(array_filter(is_array($stored) ? $stored : [], is_array(...)));
    }

    /**
     * The fields as the edit form holds them, by key.
     *
     * @return array<array-key, mixed>
     */
    public static function formValues(mixed $stored): array
    {
        $values = [];

        foreach (self::fields($stored) as $field) {
            if (isset($field['field_key'])) {
                $values[(string) $field['field_key']] = $field['value'] ?? null;
            }
        }

        return $values;
    }

    /**
     * What is left once nothing may name whoever had the booking.
     *
     * @return array{field_values: Fields|null, cancellation_reason: null, admin_notes: null}
     */
    public static function emptied(mixed $storedFields): array
    {
        return [
            'field_values' => array_values(array_filter(self::fields($storedFields), self::isHeadcount(...))) ?: null,
            'cancellation_reason' => null,
            'admin_notes' => null,
        ];
    }

    /**
     * The texts of a booking handed to somebody else: only what was written for them. Unless it is
     * known to be so, a text that comes as it was stored was written about the person who had it.
     *
     * @param  array<string, mixed>  $data  what the form sent
     * @param  bool  $writtenForThem  whether the form was emptied for them before it was filled:
     *                                then the same answer again is an answer of theirs
     * @return array<string, mixed>
     */
    public static function forSomebodyElse(BookingModel $stored, array $data, bool $writtenForThem = false): array
    {
        $isTheirs = static fn (mixed $value, mixed $before): bool => $writtenForThem || self::isRewritten($value, $before);
        $before = self::formValues($stored->getAttribute('field_values'));
        $fields = array_values(array_filter(
            self::fields($data['field_values'] ?? null),
            static fn (array $field): bool => self::isHeadcount($field)
                || $isTheirs($field['value'] ?? null, $before[(string) ($field['field_key'] ?? '')] ?? null),
        ));

        return [
            // A form that does not ask for the headcount says nothing about it
            'field_values' => array_key_exists(BookingFieldConfig::NUM_PARTICIPANTS_KEY, self::formValues($data['field_values'] ?? null))
                ? ($fields ?: null)
                : ([...$fields, ...(self::emptied($stored->getAttribute('field_values'))['field_values'] ?? [])] ?: null),
            'cancellation_reason' => $isTheirs($data['cancellation_reason'] ?? null, $stored->cancellation_reason) ? ($data['cancellation_reason'] ?? null) : null,
            'admin_notes' => $isTheirs($data['admin_notes'] ?? null, $stored->admin_notes) ? ($data['admin_notes'] ?? null) : null,
        ];
    }

    /**
     * A custom field may reuse the key of the headcount, so only what reads as a number of people
     * is taken for one.
     *
     * @param  array<array-key, mixed>  $field
     */
    private static function isHeadcount(array $field): bool
    {
        return ($field['field_key'] ?? null) === BookingFieldConfig::NUM_PARTICIPANTS_KEY
            && is_scalar($field['value'] ?? null)
            && preg_match('/^\d{1,'.self::HEADCOUNT_DIGITS.'}$/D', (string) $field['value']) === 1;
    }

    private static function isRewritten(mixed $value, mixed $before): bool
    {
        $value = self::comparable($value);

        return $value !== '' && $value !== self::comparable($before);
    }

    /** Spaces around do not make another text; a form may give back a number as text */
    private static function comparable(mixed $value): string
    {
        return is_array($value) ? (string) json_encode($value) : trim(is_scalar($value) ? (string) $value : '');
    }
}
