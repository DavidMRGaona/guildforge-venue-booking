<?php

declare(strict_types=1);

namespace Modules\VenueBookings\Filament\Resources\BookingResource\Pages;

use App\Filament\Concerns\HasKnowledgeGuideAction;
use DomainException;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;
use Livewire\Attributes\Locked;
use Modules\VenueBookings\Application\DTOs\CancelBookingDTO;
use Modules\VenueBookings\Application\DTOs\MoveBookingDTO;
use Modules\VenueBookings\Application\Services\BookingFieldConfigServiceInterface;
use Modules\VenueBookings\Application\Services\BookingServiceInterface;
use Modules\VenueBookings\Domain\Enums\BookingStatus;
use Modules\VenueBookings\Domain\Exceptions\AccountUnavailableException;
use Modules\VenueBookings\Domain\Exceptions\BookingNotEndedException;
use Modules\VenueBookings\Domain\Exceptions\BookingNotStartedException;
use Modules\VenueBookings\Domain\Exceptions\InvalidStatusTransitionException;
use Modules\VenueBookings\Filament\Resources\BookingResource;
use Modules\VenueBookings\Filament\Resources\BookingResource\Pages\Concerns\ShowsBookingRefusals;
use Modules\VenueBookings\Infrastructure\Persistence\Eloquent\Models\BookingModel;
use Modules\VenueBookings\Infrastructure\Services\BookingEditor;
use Modules\VenueBookings\Infrastructure\Services\BookingTexts;

final class EditBooking extends EditRecord
{
    use HasKnowledgeGuideAction;
    use ShowsBookingRefusals;

    protected static string $resource = BookingResource::class;

    // BookingService saves a move under its lock; a transaction around it would commit after
    // the lock is released, and another request could miss the move in its overlap check
    protected ?bool $hasDatabaseTransactions = false;

    /**
     * Whoever had the booking when the form was filled: the texts on it are theirs, whoever has it
     * by the time it is saved.
     */
    #[Locked]
    public string $filledFor = '';

    /**
     * Whoever the texts were emptied for since the form was filled, or nobody: what the form holds
     * for them was written afterwards. Set by the person select of BookingResource.
     */
    #[Locked]
    public string $emptiedFor = '';

    public function getTitle(): string
    {
        return __('venue-bookings::messages.pages.edit_booking');
    }

    protected function getHeaderActions(): array
    {
        return array_filter([
            DeleteAction::make(),
            $this->knowledgeGuideAction('venue-bookings.panel.manage-bookings'),
        ]);
    }

    /**
     * Flatten the indexed field_values array into a key-value map for the form.
     *
     * DB: [{"field_key": "activity_name", "value": "Chess", ...}, ...]
     * Form: {"activity_name": "Chess", ...}
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['field_values'] = BookingTexts::formValues($data['field_values'] ?? null);
        $this->filledFor = (string) ($data['user_id'] ?? '');
        $this->emptiedFor = '';
        $data['notify_owner'] = true;

        return $data;
    }

    /**
     * Convert flat field_values map back to indexed array with metadata for persistence.
     *
     * Form: {"activity_name": "Chess", ...}
     * DB: [{"field_key": "activity_name", "field_label": "...", "value": "Chess", "visibility": "..."}, ...]
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        $data['field_values'] = $this->buildStructuredFieldValues($data['field_values'] ?? []);

        return $data;
    }

    /**
     * @param  array<string, mixed>  $flatValues
     * @return array<array{field_key: string, field_label: string, value: mixed, visibility: string}>
     */
    private function buildStructuredFieldValues(array $flatValues): array
    {
        /** @var BookingModel $record */
        $record = $this->record;
        $fieldConfigService = app(BookingFieldConfigServiceInterface::class);
        $configs = $fieldConfigService->getFieldsWithoutOptions($record->resource_id);
        $configsByKey = [];
        foreach ($configs as $config) {
            $configsByKey[$config->key] = $config;
        }

        $structured = [];
        foreach ($flatValues as $key => $value) {
            if (isset($configsByKey[$key])) {
                $config = $configsByKey[$key];
                $structured[] = [
                    'field_key' => $key,
                    'field_label' => $config->label,
                    'value' => $value,
                    'visibility' => $config->visibility,
                ];
            }
        }

        return $structured;
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var BookingModel $record */
        // Before anything is saved or told: a booking refused to an account that is gone stays as it was
        try {
            app(BookingEditor::class)->assertCanBeHandedOver($data, $this->filledFor);
        } catch (AccountUnavailableException $exception) {
            $this->refuse($exception);
        }

        // Moved first, so a refused move leaves the booking as it was
        if ($this->movesBooking($record, $data)) {
            try {
                app(BookingServiceInterface::class)->moveBookingAsStaff(new MoveBookingDTO(
                    bookingId: $record->id,
                    resourceId: (string) $data['resource_id'],
                    date: (string) $data['date'],
                    startTime: (string) $data['start_time'],
                    endTime: (string) $data['end_time'],
                    notifyOwner: (bool) ($data['notify_owner'] ?? true),
                ));
            } catch (DomainException|InvalidArgumentException $exception) {
                $this->refuse($exception);
            }

            $record->refresh();
        }

        unset($data['resource_id'], $data['date'], $data['start_time'], $data['end_time'], $data['notify_owner']);

        $newStatusValue = $data['status'] ?? null;
        $oldStatus = $record->status;
        $newStatus = $newStatusValue !== null ? BookingStatus::from($newStatusValue) : $oldStatus;

        if ($oldStatus !== $newStatus) {
            // The status select only offers these to users who may apply them; a crafted request must not
            $ability = match ($newStatus) {
                BookingStatus::Confirmed => 'confirm',
                BookingStatus::Cancelled => 'cancel',
                BookingStatus::Rejected => 'reject',
                BookingStatus::NoShow => 'markNoShow',
                default => 'update',
            };
            Gate::authorize($ability, $record);

            // Only a cancellation or a rejection takes the reason
            if (! in_array($newStatus, [BookingStatus::Cancelled, BookingStatus::Rejected], true)) {
                unset($data['cancellation_reason']);
            }
        }

        // Before the status, so the reason that goes with it is the one that may be kept
        try {
            app(BookingEditor::class)->save($record, $data, $this->filledFor, $this->emptiedFor);
        } catch (AccountUnavailableException $exception) {
            $this->refuse($exception);
        }

        if ($oldStatus !== $newStatus) {
            try {
                $service = app(BookingServiceInterface::class);

                match ($newStatus) {
                    BookingStatus::Confirmed => $service->confirmBooking($record->id),
                    BookingStatus::Cancelled => $service->cancelBookingAsStaff(new CancelBookingDTO(
                        bookingId: $record->id,
                        userId: (string) Auth::id(),
                        reason: $record->cancellation_reason,
                    )),
                    BookingStatus::Rejected => $service->rejectBooking(
                        $record->id,
                        $record->cancellation_reason,
                    ),
                    BookingStatus::Completed => $service->markCompleted($record->id),
                    BookingStatus::NoShow => $service->markNoShow($record->id),
                    default => null,
                };

                $record->refresh();
            } catch (BookingNotEndedException) {
                Notification::make()
                    ->title(__('venue-bookings::messages.notifications.booking_not_ended'))
                    ->danger()
                    ->send();

                $this->halt();
            } catch (BookingNotStartedException) {
                Notification::make()
                    ->title(__('venue-bookings::messages.notifications.booking_not_started'))
                    ->danger()
                    ->send();

                $this->halt();
            } catch (InvalidStatusTransitionException) {
                Notification::make()
                    ->title(__('venue-bookings::messages.notifications.invalid_transition'))
                    ->danger()
                    ->send();

                $this->halt();
            }
        }

        return $record;
    }

    /**
     * Shows what was stored: a page left open would otherwise send again what was erased meanwhile.
     */
    protected function afterSave(): void
    {
        $this->fillForm();
    }

    /**
     * Whether the form changes the resource, the date or the times (seconds ignored).
     *
     * @param  array<string, mixed>  $data
     */
    private function movesBooking(BookingModel $record, array $data): bool
    {
        $time = static fn (mixed $value): string => substr(trim((string) $value), 0, 5);

        return strtolower((string) ($data['resource_id'] ?? '')) !== strtolower($record->resource_id)
            || (string) ($data['date'] ?? '') !== $record->date->format('Y-m-d')
            || $time($data['start_time'] ?? '') !== $time($record->start_time)
            || $time($data['end_time'] ?? '') !== $time($record->end_time);
    }
}
