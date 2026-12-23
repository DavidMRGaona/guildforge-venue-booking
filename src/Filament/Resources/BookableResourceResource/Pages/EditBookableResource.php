<?php

declare(strict_types=1);

namespace Modules\VenueBookings\Filament\Resources\BookableResourceResource\Pages;

use App\Filament\Concerns\HasKnowledgeGuideAction;
use Carbon\CarbonImmutable;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\Checkbox;
use Filament\Resources\Pages\EditRecord;
use Livewire\Attributes\Locked;
use Modules\VenueBookings\Application\Services\BookingFieldConfigServiceInterface;
use Modules\VenueBookings\Domain\ValueObjects\ResourceFieldConfig;
use Modules\VenueBookings\Filament\Resources\BookableResourceResource;
use Modules\VenueBookings\Infrastructure\Persistence\Eloquent\Models\BookableResourceModel;
use Modules\VenueBookings\Infrastructure\Services\BookingSettingsReader;

final class EditBookableResource extends EditRecord
{
    use HasKnowledgeGuideAction;

    protected static string $resource = BookableResourceResource::class;

    /**
     * The fields template the form started from, while the space has no fields of its own.
     *
     * @var array<string, mixed>|null
     */
    #[Locked]
    public ?array $templateFields = null;

    public function getTitle(): string
    {
        return __('venue-bookings::messages.pages.edit_resource');
    }

    protected function getHeaderActions(): array
    {
        return array_filter([
            $this->deleteAction(),
            $this->knowledgeGuideAction('venue-bookings.panel.spaces'),
        ]);
    }

    /**
     * A space without fields of its own asks for the ones of the settings template: the form shows
     * those, never all of them off (venue-booking#202).
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $this->templateFields = null;

        if (! is_array($data['field_config'] ?? null)) {
            $this->templateFields = app(BookingFieldConfigServiceInterface::class)->getDefaultFieldConfig()->toArray();
            $data['field_config'] = $this->templateFields;
        }

        return $data;
    }

    /**
     * While nobody touches its fields the space keeps following the template: they are not saved.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        if ($this->templateFields === null || ! is_array($data['field_config'] ?? null)) {
            return $data;
        }

        if (ResourceFieldConfig::fromArray($data['field_config'])->asksTheSameAs(ResourceFieldConfig::fromArray($this->templateFields))) {
            unset($data['field_config']);
        }

        return $data;
    }

    protected function afterSave(): void
    {
        // The page stays open: once the space has its own fields, every later save writes them
        if ($this->getRecord()->getAttribute('field_config') !== null) {
            $this->templateFields = null;
        }
    }

    /**
     * Deleting a space also deletes all its bookings, past and future, and cannot be undone:
     * the modal says how many go and asks for an explicit second confirmation.
     */
    private function deleteAction(): DeleteAction
    {
        return DeleteAction::make()
            ->requiresConfirmation()
            ->modalDescription(fn (BookableResourceModel $record): string => $this->deleteConsequence($record))
            ->schema([
                Checkbox::make('confirmation')
                    ->label(__('venue-bookings::messages.actions.delete_resource_confirmation_check'))
                    ->accepted()
                    ->required(),
            ]);
    }

    private function deleteConsequence(BookableResourceModel $resource): string
    {
        $total = $resource->bookings()->count();

        $description = trans_choice('venue-bookings::messages.actions.delete_resource_bookings', $total, ['count' => $total]);

        if ($total === 0) {
            return $description;
        }

        $today = CarbonImmutable::now(app(BookingSettingsReader::class)->getDateTimeZone())->toDateString();
        $upcoming = $resource->bookings()->where('date', '>=', $today)->count();

        if ($upcoming > 0) {
            $description .= ' '.trans_choice('venue-bookings::messages.actions.delete_resource_upcoming', $upcoming, ['count' => $upcoming]);
        }

        return $description.' '.__('venue-bookings::messages.actions.delete_resource_irreversible');
    }
}
