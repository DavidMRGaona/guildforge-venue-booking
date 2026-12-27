<?php

declare(strict_types=1);

namespace Modules\VenueBookings\Filament\Resources;

use App\Filament\Actions\RowDetailsAction;
use App\Filament\Resources\BaseResource;
use App\Filament\Support\PanelNavigationGroup;
use App\Infrastructure\Persistence\Eloquent\Models\EventModel;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Modules\VenueBookings\Application\DTOs\CancelBookingDTO;
use Modules\VenueBookings\Application\Services\BookingFieldConfigServiceInterface;
use Modules\VenueBookings\Application\Services\BookingServiceInterface;
use Modules\VenueBookings\Application\Services\ModuleIntegrationServiceInterface;
use Modules\VenueBookings\Domain\Enums\BookingFieldType;
use Modules\VenueBookings\Domain\Enums\BookingStatus;
use Modules\VenueBookings\Domain\ValueObjects\BookingFieldConfig;
use Modules\VenueBookings\Domain\ValueObjects\TimeRange;
use Modules\VenueBookings\Filament\Resources\BookingResource\Pages\CreateBooking;
use Modules\VenueBookings\Filament\Resources\BookingResource\Pages\EditBooking;
use Modules\VenueBookings\Filament\Resources\BookingResource\Pages\ListBookings;
use Modules\VenueBookings\Infrastructure\Persistence\Eloquent\Models\BookableResourceModel;
use Modules\VenueBookings\Infrastructure\Persistence\Eloquent\Models\BookingModel;
use Modules\VenueBookings\Infrastructure\Services\BookingTexts;

final class BookingResource extends BaseResource
{
    protected static ?string $model = BookingModel::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-calendar-days';

    protected static ?int $navigationSort = 30;

    // A booking has no name of its own and who books is personal data: it stays out of the
    // panel search on purpose (the list still searches by space and person).
    protected static bool $isGloballySearchable = false;

    public static function getNavigationGroup(): string
    {
        return PanelNavigationGroup::Activities->getLabel();
    }

    public static function getNavigationLabel(): string
    {
        return __('venue-bookings::messages.navigation.bookings');
    }

    public static function getModelLabel(): string
    {
        return __('venue-bookings::messages.model.booking.singular');
    }

    public static function getPluralModelLabel(): string
    {
        return __('venue-bookings::messages.model.booking.plural');
    }

    /**
     * The team links a booking to any game table or campaign it may see, searched on the server
     * through the core's linkable record lookup (the next ones offered before typing), and checked
     * again when saving, since a form can be forged. The one already stored stays as it is,
     * whoever may see it now, and is named by its title or as not available: it is kept, but
     * cannot be chosen again once gone.
     */
    private static function associationSelect(string $name, string $label, bool $campaign): Select
    {
        $integration = static fn (): ModuleIntegrationServiceInterface => app(ModuleIntegrationServiceInterface::class);
        $found = static fn (string $query): array => array_column($campaign
            ? $integration()->getAvailableCampaigns(Auth::user(), $query)
            : $integration()->getAvailableGameTables(Auth::user(), $query), 'label', 'id');
        $titleFor = static fn (string $id): ?string => $campaign
            ? $integration()->getCampaignLabel($id, Auth::user())
            : $integration()->getGameTableLabel($id, Auth::user());
        $stored = static fn (?BookingModel $record): ?string => is_string($record?->getAttribute($name)) ? $record->getAttribute($name) : null;

        return Select::make($name)
            ->label($label)
            ->options(static fn (): array => $found(''))
            ->getSearchResultsUsing(static fn (?string $search): array => $found((string) $search))
            ->getOptionLabelUsing(static function (mixed $value) use ($titleFor): ?string {
                if (! is_string($value) || $value === '') {
                    return null;
                }

                $unavailable = __('venue-bookings::messages.fields.association_unavailable');

                return $titleFor($value) ?? (is_string($unavailable) ? $unavailable : null);
            })
            ->rule(static fn (?BookingModel $record): \Closure => static function (string $attribute, mixed $value, \Closure $fail) use ($titleFor, $stored, $record): void {
                if ($value === null || $value === '' || (is_string($value) && strtolower($value) === strtolower((string) $stored($record)))) {
                    return;
                }

                if (! is_string($value) || $titleFor($value) === null) {
                    $fail(__('validation.in', ['attribute' => $attribute]));
                }
            })
            ->dehydrateStateUsing(static fn (mixed $state): mixed => is_string($state) ? strtolower($state) : $state)
            ->searchable()
            ->native(false)
            ->visible(static fn (): bool => $campaign ? $integration()->offersCampaigns() : $integration()->offersGameTables());
    }

    /**
     * Whoever may have a booking, and whoever has this one even if their account is gone: without
     * them the booking could not be saved.
     *
     * @return array<array-key, string>
     */
    private static function people(?BookingModel $record): array
    {
        $people = UserModel::query()->whereNull('anonymized_at')->pluck('name', 'id')->all();

        if ($record instanceof BookingModel) {
            $people[$record->user_id] ??= __('venue-bookings::messages.fields.account_gone');
        }

        return $people;
    }

    /**
     * What is written in a booking is about whoever has it. Choosing somebody else empties it in
     * sight, so the staff write again what holds for the new person; going back brings it back.
     * The page remembers whom it was emptied for, so BookingEditor knows when saving that what comes
     * was written for them.
     */
    private static function textsFollowThePerson(mixed $livewire, ?BookingModel $record, ?string $state, Get $get, Set $set): void
    {
        if (! $livewire instanceof EditBooking || ! $record instanceof BookingModel) {
            return;
        }

        $isTheirs = strtolower((string) $state) === strtolower($livewire->filledFor)
            && strtolower($record->user_id) === strtolower($livewire->filledFor);
        $texts = $isTheirs ? $record->only(BookingTexts::COLUMNS) : BookingTexts::emptied($record->getAttribute('field_values'));
        $stored = BookingTexts::formValues($texts['field_values']);

        foreach (array_keys((array) $get('field_values')) as $key) {
            $set("field_values.{$key}", $stored[$key] ?? null);
        }

        $set('cancellation_reason', $texts['cancellation_reason']);
        $set('admin_notes', $texts['admin_notes']);
        $livewire->emptiedFor = $isTheirs ? '' : (string) $state;
    }

    /**
     * Texts about an anonymized account would name it again. BookingEditor and BookingService
     * decide it again when saving.
     */
    private static function takesNoTexts(?BookingModel $record): bool
    {
        return $record?->isOfAnonymizedAccount() ?? false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('resource_id')
                    ->label(__('venue-bookings::messages.fields.resource'))
                    ->options(BookableResourceModel::query()->pluck('name', 'id'))
                    ->required()
                    ->searchable()
                    ->native(false)
                    ->live(),

                Select::make('user_id')
                    ->label(__('venue-bookings::messages.fields.user'))
                    ->options(self::people(...))
                    ->live()
                    ->afterStateUpdated(self::textsFollowThePerson(...))
                    ->helperText(static fn (?BookingModel $record): ?string => self::takesNoTexts($record)
                        ? null
                        : (string) __('venue-bookings::messages.fields.user_help'))
                    ->required()
                    ->searchable()
                    ->native(false),

                DatePicker::make('date')
                    ->label(__('venue-bookings::messages.fields.date'))
                    ->native(false)
                    ->displayFormat('d/m/Y')
                    ->required(),

                TextInput::make('start_time')
                    ->label(__('venue-bookings::messages.fields.start_time'))
                    ->required()
                    ->regex(TimeRange::START)
                    ->validationMessages(['regex' => __('venue-bookings::messages.panel_refusals.not_an_hour')])
                    ->placeholder('HH:MM'),

                TextInput::make('end_time')
                    ->label(__('venue-bookings::messages.fields.end_time'))
                    ->required()
                    ->regex(TimeRange::END)
                    ->validationMessages(['regex' => __('venue-bookings::messages.panel_refusals.not_an_hour')])
                    ->placeholder('HH:MM'),

                // Not stored: EditBooking hands it to the move and drops it
                Toggle::make('notify_owner')
                    ->label(__('venue-bookings::messages.fields.notify_owner'))
                    ->helperText(__('venue-bookings::messages.fields.notify_owner_help'))
                    ->default(true)
                    ->visibleOn('edit'),

                Select::make('status')
                    ->label(__('venue-bookings::messages.fields.status'))
                    ->options(function (?BookingModel $record): array {
                        if (! $record instanceof BookingModel) {
                            return BookingStatus::options();
                        }

                        $current = $record->status;
                        $options = [$current->value => $current->label()];

                        foreach (BookingStatus::cases() as $case) {
                            if (! $current->canTransitionTo($case)) {
                                continue;
                            }

                            // Same rule as the cancel row action
                            if ($case === BookingStatus::Cancelled && ! Gate::allows('cancel', $record)) {
                                continue;
                            }

                            // Only the hourly task expires a booking, once it has ended
                            if ($case === BookingStatus::Expired) {
                                continue;
                            }

                            // Completed is final and counts as something that happened: only once it has ended
                            if ($case === BookingStatus::Completed && ! $record->hasEnded()) {
                                continue;
                            }

                            // A no-show only makes sense once the booking has started
                            if ($case === BookingStatus::NoShow && ! $record->hasStarted()) {
                                continue;
                            }

                            $options[$case->value] = $case->label();
                        }

                        return $options;
                    })
                    ->disabled(fn (string $context): bool => $context === 'create')
                    ->native(false),

                Select::make('event_id')
                    ->label(__('venue-bookings::messages.fields.event'))
                    ->options(
                        EventModel::query()
                            ->where('is_published', true)
                            ->orderBy('start_date', 'desc')
                            ->pluck('title', 'id')
                    )
                    ->searchable()
                    ->native(false),

                self::associationSelect('game_table_id', __('venue-bookings::messages.fields.game_table'), campaign: false),

                self::associationSelect('campaign_id', __('venue-bookings::messages.fields.campaign'), campaign: true),

                Select::make('tournament_id')
                    ->label(__('venue-bookings::messages.fields.tournament'))
                    ->options(function (): array {
                        $integration = app(ModuleIntegrationServiceInterface::class);
                        if (! $integration->isTournamentsModuleAvailable()) {
                            return [];
                        }

                        return array_column($integration->getAvailableTournaments(), 'label', 'id');
                    })
                    ->searchable()
                    ->native(false)
                    ->visible(fn (): bool => app(ModuleIntegrationServiceInterface::class)->isTournamentsModuleAvailable()),

                Section::make(__('venue-bookings::messages.settings.sections.resource_predefined_fields'))
                    ->schema(static function (Get $get): array {
                        $resourceId = $get('resource_id');

                        if ($resourceId === null) {
                            return [];
                        }

                        $fieldConfigService = app(BookingFieldConfigServiceInterface::class);
                        // The game table, campaign and tournament have their own selects above
                        $fields = array_values(array_filter(
                            $fieldConfigService->getFieldsWithoutOptions($resourceId),
                            static fn (BookingFieldConfig $field): bool => ! $field->isAssociation(),
                        ));

                        return array_map(static fn (BookingFieldConfig $field) => (match (BookingFieldType::from($field->type)) {
                            BookingFieldType::Text => TextInput::make("field_values.{$field->key}")
                                ->label($field->label)
                                ->required($field->required),
                            BookingFieldType::Number => TextInput::make("field_values.{$field->key}")
                                ->label($field->label)
                                ->numeric()
                                ->minValue(0)
                                ->maxValue($field->max)
                                ->required($field->required),
                            BookingFieldType::Textarea => Textarea::make("field_values.{$field->key}")
                                ->label($field->label)
                                ->required($field->required),
                            BookingFieldType::Select => Select::make("field_values.{$field->key}")
                                ->label($field->label)
                                ->options(array_column($field->options ?? [], 'label', 'value'))
                                ->native(false)
                                ->required($field->required),
                            BookingFieldType::Toggle => Toggle::make("field_values.{$field->key}")
                                ->label($field->label)
                                ->required($field->required),
                        })
                            ->disabled(self::takesNoTexts(...))
                            // Filament checks disabled fields too, and an emptied one may be required
                            ->validatedWhenNotDehydrated(false), $fields);
                    })
                    ->visible(static function (Get $get): bool {
                        $resourceId = $get('resource_id');

                        if ($resourceId === null) {
                            return false;
                        }

                        return ! empty(
                            app(BookingFieldConfigServiceInterface::class)->getFieldsWithoutOptions($resourceId)
                        );
                    })
                    ->columnSpanFull(),

                Textarea::make('admin_notes')
                    ->label(__('venue-bookings::messages.fields.admin_notes'))
                    ->helperText(static fn (?BookingModel $record): string => self::takesNoTexts($record)
                        ? __('venue-bookings::messages.fields.texts_erased')
                        : __('venue-bookings::messages.fields.admin_notes_help'))
                    ->disabled(self::takesNoTexts(...))
                    ->rows(3)
                    ->columnSpanFull(),

                Textarea::make('cancellation_reason')
                    ->label(__('venue-bookings::messages.fields.cancellation_reason'))
                    ->disabled(fn (string $context, ?BookingModel $record): bool => $context === 'create' || self::takesNoTexts($record))
                    ->rows(2)
                    ->columnSpanFull(),
            ])
            ->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                // Space, date and times side by side do not fit on a phone: one stacked column
                // stands in for them below 640 px. The separate columns stay in the table (hidden
                // by CSS), so searching and sorting by them keep working
                TextColumn::make('summary')
                    ->label(__('venue-bookings::messages.fields.resource'))
                    ->state(fn (BookingModel $record): string => $record->resource->name)
                    // Word joiners keep the time range in one piece when the line wraps
                    ->description(fn (BookingModel $record): string => sprintf(
                        "%s, %s\u{2060}–\u{2060}%s",
                        $record->date->format('d/m/Y'),
                        $record->start_time,
                        $record->end_time,
                    ))
                    ->wrap()
                    ->sortable(query: function (Builder $query, string $direction): Builder {
                        $direction = $direction === 'desc' ? 'desc' : 'asc';

                        return $query->orderBy('date', $direction)->orderBy('start_time', $direction);
                    })
                    ->hiddenFrom('sm'),

                TextColumn::make('resource.name')
                    ->label(__('venue-bookings::messages.fields.resource'))
                    ->sortable()
                    ->searchable()
                    ->visibleFrom('sm'),

                TextColumn::make('user.name')
                    ->label(__('venue-bookings::messages.fields.user'))
                    ->placeholder(__('venue-bookings::messages.fields.account_gone'))
                    ->sortable()
                    ->searchable()
                    ->visibleFrom('xl'),

                TextColumn::make('date')
                    ->label(__('venue-bookings::messages.fields.date'))
                    ->date('d/m/Y')
                    ->sortable()
                    ->visibleFrom('sm'),

                TextColumn::make('start_time')
                    ->label(__('venue-bookings::messages.fields.start_time'))
                    ->visibleFrom('sm'),

                TextColumn::make('end_time')
                    ->label(__('venue-bookings::messages.fields.end_time'))
                    ->visibleFrom('md'),

                TextColumn::make('status')
                    ->label(__('venue-bookings::messages.fields.status'))
                    ->badge()
                    ->color(fn (BookingStatus $state): string => $state->color())
                    ->formatStateUsing(fn (BookingStatus $state): string => $state->label())
                    ->sortable(),

                TextColumn::make('created_at')
                    ->label(__('venue-bookings::messages.fields.created_at'))
                    ->dateTime('d/m/Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('resource_id')
                    ->label(__('venue-bookings::messages.fields.resource'))
                    ->options(BookableResourceModel::query()->pluck('name', 'id')),

                SelectFilter::make('status')
                    ->label(__('venue-bookings::messages.fields.status'))
                    ->options(BookingStatus::options()),

                Filter::make('date_range')
                    ->schema([
                        DatePicker::make('date_from')
                            ->label(__('venue-bookings::messages.filters.date_from'))
                            ->native(false),
                        DatePicker::make('date_until')
                            ->label(__('venue-bookings::messages.filters.date_until'))
                            ->native(false),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when(
                            $data['date_from'],
                            fn (Builder $query, string $date): Builder => $query->where('date', '>=', $date),
                        )
                        ->when(
                            $data['date_until'],
                            fn (Builder $query, string $date): Builder => $query->where('date', '<=', $date),
                        )),
            ])
            // One menu: four labelled actions plus the edit one made the table overflow its container
            ->recordActions([
                ActionGroup::make([
                    RowDetailsAction::make(),
                    Action::make('confirm')
                        ->label(__('venue-bookings::messages.actions.confirm'))
                        ->icon('heroicon-o-check-circle')
                        ->color('success')
                        ->requiresConfirmation()
                        ->visible(fn (BookingModel $record): bool => $record->status === BookingStatus::Pending)
                        ->authorize('confirm')
                        ->action(function (BookingModel $record): void {
                            Gate::authorize('confirm', $record);

                            $service = app(BookingServiceInterface::class);
                            $service->confirmBooking($record->id);

                            Notification::make()
                                ->title(__('venue-bookings::messages.notifications.booking_confirmed'))
                                ->success()
                                ->send();
                        }),

                    Action::make('reject')
                        ->label(__('venue-bookings::messages.actions.reject'))
                        ->icon('heroicon-o-x-circle')
                        ->color('danger')
                        ->requiresConfirmation()
                        ->schema([
                            Textarea::make('reason')
                                ->label(__('venue-bookings::messages.fields.rejection_reason'))
                                ->visible(static fn (BookingModel $record): bool => ! self::takesNoTexts($record))
                                ->required(),
                        ])
                        ->visible(fn (BookingModel $record): bool => $record->status === BookingStatus::Pending)
                        ->authorize('reject')
                        ->action(function (BookingModel $record, array $data): void {
                            Gate::authorize('reject', $record);

                            $service = app(BookingServiceInterface::class);
                            $service->rejectBooking($record->id, $data['reason'] ?? null);

                            Notification::make()
                                ->title(__('venue-bookings::messages.notifications.booking_rejected'))
                                ->success()
                                ->send();
                        }),

                    Action::make('cancel')
                        ->label(__('venue-bookings::messages.actions.cancel'))
                        ->icon('heroicon-o-no-symbol')
                        ->color('warning')
                        ->requiresConfirmation()
                        ->schema([
                            Textarea::make('reason')
                                ->label(__('venue-bookings::messages.fields.cancellation_reason'))
                                ->visible(static fn (BookingModel $record): bool => ! self::takesNoTexts($record))
                                ->required(),
                        ])
                        ->visible(fn (BookingModel $record): bool => $record->status->isActive())
                        ->authorize('cancel')
                        ->action(function (BookingModel $record, array $data): void {
                            Gate::authorize('cancel', $record);

                            $service = app(BookingServiceInterface::class);
                            $service->cancelBookingAsStaff(new CancelBookingDTO(
                                bookingId: $record->id,
                                userId: (string) Auth::id(),
                                reason: $data['reason'] ?? null,
                            ));

                            Notification::make()
                                ->title(__('venue-bookings::messages.notifications.booking_cancelled'))
                                ->success()
                                ->send();
                        }),

                    Action::make('no_show')
                        ->label(__('venue-bookings::messages.actions.no_show'))
                        ->icon('heroicon-o-user-minus')
                        ->color('gray')
                        ->requiresConfirmation()
                        ->visible(fn (BookingModel $record): bool => $record->status === BookingStatus::Confirmed && $record->hasStarted())
                        ->authorize('markNoShow')
                        ->action(function (BookingModel $record): void {
                            Gate::authorize('markNoShow', $record);

                            $service = app(BookingServiceInterface::class);
                            $service->markNoShow($record->id);

                            Notification::make()
                                ->title(__('venue-bookings::messages.notifications.booking_no_show'))
                                ->success()
                                ->send();
                        }),

                    EditAction::make(),

                ]),
            ])
            ->defaultSort('date', 'desc');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListBookings::route('/'),
            'create' => CreateBooking::route('/create'),
            'edit' => EditBooking::route('/{record}/edit'),
        ];
    }
}
