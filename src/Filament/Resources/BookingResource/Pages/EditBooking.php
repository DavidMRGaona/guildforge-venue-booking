<?php

declare(strict_types=1);

namespace Modules\VenueBookings\Filament\Resources\BookingResource\Pages;

use App\Filament\Concerns\HasKnowledgeGuideAction;
use DomainException;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;
use Livewire\Attributes\Locked;
use Modules\VenueBookings\Application\DTOs\CancelBookingDTO;
use Modules\VenueBookings\Application\DTOs\MoveBookingDTO;
use Modules\VenueBookings\Application\Services\BookingFieldConfigServiceInterface;
use Modules\VenueBookings\Application\Services\BookingServiceInterface;
use Modules\VenueBookings\Domain\Enums\BookingStatus;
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

    // handleRecordUpdate() has its own: Filament's would commit what was saved before a refusal
    // that stops the page (Halt)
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
        $oldStatus = $record->status;
        $newStatus = isset($data['status']) ? BookingStatus::from($data['status']) : $oldStatus;

        if ($oldStatus !== $newStatus) {
            // The status select only offers these to users who may apply them; a crafted request must not
            Gate::authorize(match ($newStatus) {
                BookingStatus::Confirmed => 'confirm',
                BookingStatus::Cancelled => 'cancel',
                BookingStatus::Rejected => 'reject',
                BookingStatus::NoShow => 'markNoShow',
                default => 'update',
            }, $record);

            // Only a cancellation or a rejection takes the reason
            if (! in_array($newStatus, [BookingStatus::Cancelled, BookingStatus::Rejected], true)) {
                unset($data['cancellation_reason']);
            }
        }

        try {
            // The move, the rest and the status, all or nothing: whatever is refused, the booking stays as it
            // was, and nobody is told until all of it is saved
            DB::transaction(fn () => $this->saveTogether($record, $data, $oldStatus === $newStatus ? null : $newStatus));
        } catch (DomainException|InvalidArgumentException $exception) {
            // As it is stored, without what was undone
            $record->refresh();

            $this->refuseChange($exception, $oldStatus !== $newStatus);
        }

        return $record->refresh();
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  BookingStatus|null  $newStatus  null when it does not change
     */
    private function saveTogether(BookingModel $record, array $data, ?BookingStatus $newStatus): void
    {
        $service = app(BookingServiceInterface::class);
        $editor = app(BookingEditor::class);

        $move = $this->movesBooking($record, $data) ? new MoveBookingDTO(
            bookingId: $record->id,
            resourceId: (string) $data['resource_id'],
            date: (string) $data['date'],
            startTime: (string) $data['start_time'],
            endTime: (string) $data['end_time'],
            notifyOwner: (bool) ($data['notify_owner'] ?? true),
            handedTo: $editor->personChosen($data, $this->filledFor),
        ) : null;

        // Finished with other times, it is not moved but corrected, as it could be right afterwards
        $correction = in_array($newStatus, [BookingStatus::Completed, BookingStatus::NoShow], true) ? $move : null;

        if ($move instanceof MoveBookingDTO && ! $correction instanceof MoveBookingDTO) {
            $service->moveBookingAsStaff($move);
            $record->refresh();
        }

        unset($data['resource_id'], $data['date'], $data['start_time'], $data['end_time'], $data['notify_owner']);

        // Before the status, so the reason that goes with it is the one that may be kept
        $editor->save($record, $data, $this->filledFor, $this->emptiedFor);

        match ($newStatus) {
            BookingStatus::Confirmed => $service->confirmBooking($record->id),
            BookingStatus::Cancelled => $service->cancelBookingAsStaff(new CancelBookingDTO(
                bookingId: $record->id,
                userId: (string) Auth::id(),
                reason: $record->cancellation_reason,
            )),
            BookingStatus::Rejected => $service->rejectBooking($record->id, $record->cancellation_reason),
            BookingStatus::Completed => $service->markCompleted($record->id, $correction),
            BookingStatus::NoShow => $service->markNoShow($record->id, $correction),
            default => null,
        };
    }

    /** A status that cannot be is told on its own; anything else, on its field */
    private function refuseChange(DomainException|InvalidArgumentException $exception, bool $changesStatus): never
    {
        $key = $changesStatus ? match (true) {
            $exception instanceof BookingNotEndedException => 'booking_not_ended',
            $exception instanceof BookingNotStartedException => 'booking_not_started',
            $exception instanceof InvalidStatusTransitionException => 'invalid_transition',
            default => null,
        } : null;

        if ($key === null) {
            $this->refuse($exception);
        }

        Notification::make()->title(__("venue-bookings::messages.notifications.{$key}"))->danger()->send();

        throw new Halt;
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
