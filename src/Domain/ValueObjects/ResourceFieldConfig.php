<?php

declare(strict_types=1);

namespace Modules\VenueBookings\Domain\ValueObjects;

use Modules\VenueBookings\Domain\Enums\BookingFieldType;

final readonly class ResourceFieldConfig
{
    /**
     * Predefined field keys may be missing: the admin form does not save required and
     * visibility while the field is disabled.
     *
     * @param  array<string, array{enabled?: bool, required?: bool, visibility?: string}>  $predefinedFields
     * @param  array<int, array{key: string, label: string, type: string, required: bool, visibility: string, options?: string|null}>  $customFields
     */
    public function __construct(
        public array $predefinedFields,
        public array $customFields,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            predefinedFields: $data['predefined_fields'] ?? [],
            customFields: $data['custom_fields'] ?? [],
        );
    }

    /**
     * @param  array<string, array{enabled?: bool, required?: bool, visibility?: string}>  $predefinedFields
     * @param  array<int, array{key: string, label: string, type: string, required: bool, visibility: string, options?: string|null}>  $customFields
     */
    public static function fromGlobalConfig(array $predefinedFields, array $customFields): self
    {
        return new self(
            predefinedFields: $predefinedFields,
            customFields: $customFields,
        );
    }

    /**
     * @return array{predefined_fields: array<string, array{enabled?: bool, required?: bool, visibility?: string}>, custom_fields: array<int, array{key: string, label: string, type: string, required: bool, visibility: string, options?: string|null}>}
     */
    public function toArray(): array
    {
        return [
            'predefined_fields' => $this->predefinedFields,
            'custom_fields' => $this->customFields,
        ];
    }

    /**
     * @return array<string, array{enabled?: bool, required?: bool, visibility?: string}>
     */
    public function getEnabledPredefinedFields(): array
    {
        return array_filter(
            $this->predefinedFields,
            fn (array $config): bool => (bool) ($config['enabled'] ?? false),
        );
    }

    /**
     * Whether whoever books is asked the same, and the same people read it, however each one was
     * saved: a form leaves out what a disabled field had and writes what it had not.
     */
    public function asksTheSameAs(self $other): bool
    {
        return $this->whatIsAsked() === $other->whatIsAsked();
    }

    /**
     * @return array{array<string, array{bool, string}>, list<list<mixed>>}
     */
    private function whatIsAsked(): array
    {
        $predefined = [];
        foreach ($this->getEnabledPredefinedFields() as $key => $field) {
            $visibility = $field['visibility'] ?? '';
            $predefined[$key] = [
                (bool) ($field['required'] ?? false),
                $visibility !== '' ? $visibility : BookingFieldConfig::visibilityWhenNotSaved($key)->value,
            ];
        }
        ksort($predefined);

        // Their order is the one of the booking form
        $custom = array_map(static fn (array $field): array => [
            $field['key'],
            $field['label'],
            $field['type'],
            $field['required'],
            $field['visibility'],
            $field['type'] === BookingFieldType::Select->value ? (string) ($field['options'] ?? '') : '',
        ], array_values($this->customFields));

        return [$predefined, $custom];
    }
}
