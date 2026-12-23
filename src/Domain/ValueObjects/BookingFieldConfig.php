<?php

declare(strict_types=1);

namespace Modules\VenueBookings\Domain\ValueObjects;

use Modules\VenueBookings\Domain\Enums\FieldVisibility;

final readonly class BookingFieldConfig
{
    /** Fields that link the booking to a game table, campaign or tournament, stored in their own columns */
    public const string GAME_TABLE_KEY = 'game_table_id';

    public const string CAMPAIGN_KEY = 'campaign_id';

    public const string TOURNAMENT_KEY = 'tournament_id';

    /** The number of participants, capped by the capacity of the space when it has one */
    public const string NUM_PARTICIPANTS_KEY = 'num_participants';

    public const string CONTACT_PHONE_KEY = 'contact_phone';

    public const string NOTES_KEY = 'notes';

    /** What people write about themselves: whoever books is asked for it whoever may read it, and it starts private */
    private const array PERSONAL_KEYS = [self::CONTACT_PHONE_KEY, self::NOTES_KEY];

    /**
     * Each option is sent as `value` and shown as `label`: a game table, campaign or tournament
     * is chosen by its id, a custom option is its own value.
     *
     * @param  list<array{value: string, label: string}>|null  $options
     * @param  int|null  $max  the largest number a number field takes, when it has a limit
     */
    public function __construct(
        public string $key,
        public string $label,
        public string $type,
        public bool $required,
        public string $visibility,
        public ?array $options = null,
        public ?int $max = null,
    ) {}

    public function isSelectField(): bool
    {
        return $this->type === 'select';
    }

    /**
     * Who reads a predefined field nobody chose it for: it is not saved while the field is off.
     */
    public static function visibilityWhenNotSaved(string $key): FieldVisibility
    {
        return self::isPersonalKey($key) ? FieldVisibility::AdminOnly : FieldVisibility::Authenticated;
    }

    public static function isPersonalKey(string $key): bool
    {
        return in_array($key, self::PERSONAL_KEYS, true);
    }

    public function isPersonal(): bool
    {
        return self::isPersonalKey($this->key);
    }

    public function isAssociation(): bool
    {
        return in_array($this->key, [self::GAME_TABLE_KEY, self::CAMPAIGN_KEY, self::TOURNAMENT_KEY], true);
    }

    /**
     * @return list<string>
     */
    public function optionValues(): array
    {
        return array_column($this->options ?? [], 'value');
    }

    /**
     * @return array{key: string, label: string, type: string, required: bool, visibility: string, options: list<array{value: string, label: string}>|null, max: int|null}
     */
    public function toArray(): array
    {
        return [
            'key' => $this->key,
            'label' => $this->label,
            'type' => $this->type,
            'required' => $this->required,
            'visibility' => $this->visibility,
            'options' => $this->options,
            'max' => $this->max,
        ];
    }

    /**
     * @param  array{key: string, label: string, type: string, required: bool, visibility: string, options?: list<array{value: string, label: string}>|null}  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            key: $data['key'],
            label: $data['label'],
            type: $data['type'],
            required: $data['required'],
            visibility: $data['visibility'],
            options: $data['options'] ?? null,
        );
    }
}
