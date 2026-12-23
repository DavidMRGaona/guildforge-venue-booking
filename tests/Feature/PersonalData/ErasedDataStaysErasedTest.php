<?php

declare(strict_types=1);

namespace Modules\VenueBookings\Tests\Feature\PersonalData;

use App\Application\Services\UserServiceInterface;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Modules\VenueBookings\Application\DTOs\CancelBookingDTO;
use Modules\VenueBookings\Application\Services\BookingServiceInterface;
use Modules\VenueBookings\Filament\Resources\BookingResource;
use Modules\VenueBookings\Filament\Resources\BookingResource\Pages\EditBooking;
use Modules\VenueBookings\Filament\Resources\BookingResource\Pages\ListBookings;
use Modules\VenueBookings\Infrastructure\Persistence\Eloquent\Models\BookingModel;
use Modules\VenueBookings\Infrastructure\Services\BookingEditor;
use Modules\VenueBookings\Tests\Support\MakesBookings;
use Tests\Support\Modules\InteractsWithModulePanel;
use Tests\Support\Modules\ModuleTestCase;

/**
 * Whatever read a booking before an erasure (a form already open, a staff action) never writes back
 * what was erased (venue-bookings#188).
 */
final class ErasedDataStaysErasedTest extends ModuleTestCase
{
    use InteractsWithModulePanel;
    use MakesBookings;

    protected ?string $moduleName = 'venue-bookings';

    protected bool $autoEnableModule = true;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-11-10 12:00:00');
        $this->registerOnAdminPanel([BookingResource::class]);
        $this->actingAsPanelAdmin();
        config()->set('modules.settings.venue-bookings.predefined_fields', [
            'activity_name' => ['enabled' => true, 'required' => true, 'visibility' => 'public'],
            'contact_phone' => ['enabled' => true, 'required' => false, 'visibility' => 'public'],
        ]);
        config()->set('modules.settings.venue-bookings.custom_fields', []);
        $this->setUpRoom();
    }

    public function test_the_edit_page_opened_before_the_erasure_writes_nothing_back(): void
    {
        $booking = $this->writtenBooking();
        $page = $this->editing($booking);
        $this->anonymize($booking);

        // Twice: the page must not keep what was erased for the next save either
        $page->call('save')->assertHasNoErrors()->call('save')->assertHasNoErrors();

        $this->assertErased($booking);
    }

    public function test_handing_the_booking_to_somebody_else_brings_nothing_back(): void
    {
        $booking = $this->writtenBooking();
        $other = UserModel::factory()->create();
        $page = $this->editing($booking);
        $this->anonymize($booking);

        $page->set('data.user_id', $other->id)->call('save')->assertHasNoErrors();

        $this->assertErased($booking);
        $this->assertSame($other->id, $booking->fresh()?->user_id);

        // The next save writes about the new person, and only what is written for them
        $page->set('data.field_values.activity_name', 'Partida de rol')->call('save')->assertHasNoErrors();

        $row = $booking->refresh();
        $this->assertNull($row->admin_notes);
        $this->assertSame(['Partida de rol', null], array_column($row->field_values ?? [], 'value'));
    }

    /** The first page still shows the texts of somebody erased, for a booking that is another's by now */
    public function test_a_page_filled_for_the_previous_person_writes_nothing_of_them(): void
    {
        $booking = $this->writtenBooking();
        $other = UserModel::factory()->create();
        $stale = $this->editing($booking);
        $this->anonymize($booking);
        // Another page hands it over, and then, with the fields open again, writes for the new person
        $this->editing($booking)
            ->set('data.user_id', $other->id)
            ->call('save')
            ->set('data.field_values.activity_name', 'Partida de rol')
            ->call('save')
            ->assertHasNoErrors();

        // Choosing the new person empties the fields; whatever a forged request sends is dropped too
        $stale->set('data.user_id', $other->id)
            ->set('data.admin_notes', 'Llamar a Ana')
            ->set('data.field_values.activity_name', 'Cumpleaños de Ana')
            ->set('data.status', 'cancelled')
            ->set('data.cancellation_reason', 'Ana está enferma')
            ->call('save')
            ->assertHasNoErrors();

        $row = $booking->refresh();
        $this->assertSame($other->id, $row->user_id);
        $this->assertSame('cancelled', $row->status->value);
        $this->assertNull($row->admin_notes);
        $this->assertNull($row->cancellation_reason);
        $this->assertSame(['Partida de rol'], array_values(array_filter(array_column($row->field_values ?? [], 'value'))));
    }

    public function test_a_page_left_open_does_not_take_the_booking_back_to_the_previous_person(): void
    {
        $booking = $this->writtenBooking();
        $other = UserModel::factory()->create();
        $open = BookingModel::query()->findOrFail($booking->id);
        $previous = $booking->user_id;
        $booking->update(['user_id' => $other->id, 'admin_notes' => 'Nota de la nueva', 'field_values' => null]);

        // The page sends the person it was filled for: nobody chose them now
        $this->app->make(BookingEditor::class)->save($open, ['user_id' => $previous, 'admin_notes' => 'Llamar a Ana'], $previous);

        $row = $booking->refresh();
        $this->assertSame($other->id, $row->user_id);
        $this->assertSame('Nota de la nueva', $row->admin_notes);
    }

    public function test_the_edit_page_of_an_erased_booking_takes_no_new_texts(): void
    {
        $booking = $this->writtenBooking();
        $this->anonymize($booking);

        $this->editing($booking)
            ->assertFormFieldIsDisabled('admin_notes')
            ->assertFormFieldIsDisabled('cancellation_reason')
            ->assertFormFieldIsDisabled('field_values.activity_name')
            ->set('data.admin_notes', 'Era Ana')
            ->set('data.field_values.activity_name', 'Era el cumpleaños de Ana')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertErased($booking);
    }

    public function test_the_edit_page_still_saves_the_texts_of_an_account(): void
    {
        $booking = $this->writtenBooking();

        $this->editing($booking)
            ->set('data.admin_notes', 'Pagada')
            ->set('data.field_values.activity_name', 'Partida de rol')
            ->call('save')
            ->assertHasNoErrors();

        $row = $booking->fresh();
        $this->assertSame('Pagada', $row?->admin_notes);
        $this->assertSame('Partida de rol', $row->field_values[0]['value'] ?? null);
    }

    public function test_the_editor_decides_again_and_never_writes_an_old_status(): void
    {
        $booking = $this->writtenBooking(linked: false);
        $open = BookingModel::query()->findOrFail($booking->id);
        $this->anonymize($booking);

        // As if the page had sent them a moment before the erasure finished
        $this->app->make(BookingEditor::class)->save($open, [
            'status' => 'confirmed',
            'admin_notes' => 'Llamar a Ana',
            'cancellation_reason' => 'Ana está enferma',
            'field_values' => [['field_key' => 'contact_phone', 'field_label' => 'Teléfono', 'value' => '600123456', 'visibility' => 'public']],
        ]);

        $this->assertErased($booking);
        $this->assertSame('cancelled', $booking->fresh()?->status->value);
    }

    public function test_a_booking_is_not_given_to_an_account_that_is_gone(): void
    {
        $booking = $this->writtenBooking();
        $gone = UserModel::factory()->create();
        $page = $this->editing($booking)->set('data.user_id', $gone->id);
        $this->app->make(UserServiceInterface::class)->anonymize($gone->id);

        $page->call('save')->assertHasErrors(['data.user_id']);

        $this->assertNotSame($gone->id, $booking->fresh()?->user_id);
    }

    public function test_the_reason_to_cancel_an_erased_booking_is_not_kept(): void
    {
        $booking = $this->writtenBooking();
        $this->anonymize($booking);

        $this->app->make(BookingServiceInterface::class)->cancelBookingAsStaff(new CancelBookingDTO($booking->id, 'staff', 'Ana ya no está'));

        $this->assertErased($booking);
        $this->assertSame('cancelled', $booking->fresh()?->status->value);
    }

    public function test_the_reason_to_reject_an_erased_booking_is_not_kept(): void
    {
        $booking = $this->writtenBooking('pending');
        $this->anonymize($booking);

        $this->app->make(BookingServiceInterface::class)->rejectBooking($booking->id, 'Ana ya no está');

        $this->assertErased($booking);
        $this->assertSame('rejected', $booking->fresh()?->status->value);
    }

    public function test_the_list_cancels_an_erased_booking_without_asking_for_a_reason(): void
    {
        $booking = $this->writtenBooking();
        $this->anonymize($booking);

        Livewire::test(ListBookings::class)->callTableAction('cancel', $booking->fresh())->assertHasNoErrors();

        $this->assertSame('cancelled', $booking->fresh()?->status->value);
        $this->assertErased($booking);
    }

    public function test_an_activity_keeps_its_booking_and_goes_on_without_the_person(): void
    {
        $booking = $this->writtenBooking('pending');
        $this->anonymize($booking);

        $this->app->make(BookingServiceInterface::class)->confirmBooking($booking->id);

        $this->assertSame('confirmed', $booking->fresh()?->status->value);
        $this->assertErased($booking);
    }

    /** Linked to a game table unless said otherwise, so that the erasure does not cancel it */
    private function writtenBooking(string $status = 'confirmed', bool $linked = true): BookingModel
    {
        $booking = $this->makeBooking($status, UserModel::factory()->create(), '2026-11-20');
        $booking->update([
            'game_table_id' => $linked ? '0199f0c0-0000-7000-8000-000000000001' : null,
            'field_values' => [
                ['field_key' => 'activity_name', 'field_label' => 'Nombre de la actividad', 'value' => 'Cumpleaños de Ana', 'visibility' => 'public'],
                ['field_key' => 'contact_phone', 'field_label' => 'Teléfono de contacto', 'value' => '600123456', 'visibility' => 'public'],
            ],
            'admin_notes' => 'Llamar a Ana',
        ]);

        return $booking;
    }

    /**
     * @return Testable<EditBooking>
     */
    private function editing(BookingModel $booking): Testable
    {
        return Livewire::test(EditBooking::class, ['record' => $booking->id]);
    }

    private function anonymize(BookingModel $booking): void
    {
        $this->app->make(UserServiceInterface::class)->anonymize($booking->user_id);
    }

    private function assertErased(BookingModel $booking): void
    {
        $row = $booking->fresh();
        $this->assertInstanceOf(BookingModel::class, $row);
        $this->assertNull($row->field_values);
        $this->assertNull($row->cancellation_reason);
        $this->assertNull($row->admin_notes);
    }
}
