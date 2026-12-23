<?php

declare(strict_types=1);

namespace Modules\VenueBookings\Filament\Support;

use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Modules\VenueBookings\Domain\Enums\FieldVisibility;
use Modules\VenueBookings\Domain\ValueObjects\BookingFieldConfig;

/**
 * What the settings page and the form of a space ask about each booking field, the same in both.
 */
final class BookingFieldSchemas
{
    /**
     * @param  string  $path  where the predefined fields are in the form
     */
    public static function predefined(string $path, string $fieldKey): Grid
    {
        $path = "{$path}.{$fieldKey}";
        $isOn = static fn (Get $get): bool => (bool) $get("{$path}.enabled");

        // By the room there is, not the window's: beside the settings menu three columns do not fit
        return Grid::make(['default' => 1, '@2xl' => 3])
            ->gridContainer()
            ->schema([
                Toggle::make("{$path}.enabled")
                    ->label(__("venue-bookings::messages.settings.fields.field_{$fieldKey}"))
                    ->default(false)
                    ->live(),

                Toggle::make("{$path}.required")
                    ->label(__('venue-bookings::messages.settings.fields.field_required'))
                    ->visible($isOn),

                self::visibility("{$path}.visibility", BookingFieldConfig::visibilityWhenNotSaved($fieldKey))
                    ->label(__('venue-bookings::messages.settings.fields.field_visibility'))
                    ->visible($isOn),

                ...($fieldKey === BookingFieldConfig::CONTACT_PHONE_KEY ? [self::publicPhoneWarning($path)] : []),
            ]);
    }

    /**
     * Who reads a field somebody adds: people with an account, until it is said otherwise.
     */
    public static function customVisibility(): Select
    {
        return self::visibility('visibility', FieldVisibility::Authenticated)
            ->label(__('venue-bookings::messages.settings.fields.custom_field_visibility'));
    }

    private static function visibility(string $name, FieldVisibility $initial): Select
    {
        return Select::make($name)
            ->options(FieldVisibility::options())
            ->default($initial->value)
            // Not saved while its field is off: whoever turns it on finds this one, never a blank
            ->afterStateHydrated(static function (Select $component, mixed $state) use ($initial): void {
                if (blank($state)) {
                    $component->state($initial->value);
                }
            })
            ->native(false)
            ->required()
            ->live();
    }

    private static function publicPhoneWarning(string $path): Callout
    {
        return Callout::make(__('venue-bookings::messages.settings.public_phone.heading'))
            ->description(__('venue-bookings::messages.settings.public_phone.description'))
            ->warning()
            // It shows up while the form is being filled in: read out when it does
            ->extraAttributes(['role' => 'alert'])
            ->columnSpanFull()
            ->visible(static fn (Get $get): bool => (bool) $get("{$path}.enabled") && $get("{$path}.visibility") === FieldVisibility::Public->value);
    }
}
