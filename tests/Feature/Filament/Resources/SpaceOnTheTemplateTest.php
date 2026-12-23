<?php

declare(strict_types=1);

namespace Modules\VenueBookings\Tests\Feature\Filament\Resources;

use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Illuminate\Support\Str;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Modules\VenueBookings\Application\Services\BookingFieldConfigServiceInterface;
use Modules\VenueBookings\Filament\Resources\BookableResourceResource;
use Modules\VenueBookings\Filament\Resources\BookableResourceResource\Pages\EditBookableResource;
use Modules\VenueBookings\Infrastructure\Persistence\Eloquent\Models\BookableResourceModel;
use Tests\Support\Modules\InteractsWithModulePanel;
use Tests\Support\Modules\ModuleTestCase;

/**
 * Editing a space that has no fields of its own and asks for those of the template (venue-booking#202).
 */
final class SpaceOnTheTemplateTest extends ModuleTestCase
{
    use InteractsWithModulePanel;

    protected ?string $moduleName = 'venue-bookings';

    protected bool $autoEnableModule = true;

    private BookableResourceModel $space;

    protected function setUp(): void
    {
        parent::setUp();

        $this->registerOnAdminPanel([BookableResourceResource::class]);
        $this->actingAsPanelAdmin();

        config()->set('modules.settings.venue-bookings.predefined_fields', [
            'activity_name' => ['enabled' => true, 'required' => true, 'visibility' => 'public'],
            'num_participants' => ['enabled' => false],
            // Turned on with no visibility saved: only the administration reads it
            'contact_phone' => ['enabled' => true, 'required' => false],
            'notes' => ['enabled' => false],
        ]);
        config()->set('modules.settings.venue-bookings.custom_fields', [
            ['key' => 'projector', 'label' => 'Proyector', 'type' => 'select', 'required' => false, 'visibility' => 'public', 'options' => "Sí\nNo"],
        ]);

        $this->space = BookableResourceModel::create([
            'id' => (string) Str::uuid(),
            'name' => 'Sala',
            'slug' => 'sala',
            'status' => 'active',
            'sort_order' => 0,
        ]);
    }

    public function test_the_form_shows_the_fields_the_space_asks_for(): void
    {
        $page = $this->page()->assertFormSet([
            'field_config.predefined_fields.activity_name.enabled' => true,
            'field_config.predefined_fields.activity_name.required' => true,
            'field_config.predefined_fields.contact_phone.enabled' => true,
            'field_config.predefined_fields.contact_phone.visibility' => 'admin_only',
            'field_config.predefined_fields.notes.enabled' => false,
        ])->assertDontSee(__('venue-bookings::messages.settings.public_phone.heading'));

        $this->assertSame(['projector'], array_column(array_values($page->get('data.field_config.custom_fields')), 'key'));
    }

    public function test_saving_something_else_changes_nothing_of_what_is_asked_and_the_space_keeps_following_the_template(): void
    {
        $asked = $this->asked();
        $this->assertCount(3, $asked);

        $this->page()->fillForm(['name' => 'Sala grande'])->call('save')->assertHasNoFormErrors();

        $this->assertSame('Sala grande', $this->space->refresh()->name);
        $this->assertNull($this->space->field_config);
        $this->assertEquals($asked, $this->asked());

        config()->set('modules.settings.venue-bookings.predefined_fields.notes', ['enabled' => true]);
        $this->assertCount(4, $this->asked());
    }

    public function test_a_field_turned_on_and_off_again_is_not_a_change(): void
    {
        $this->page()
            ->set('data.field_config.predefined_fields.notes.enabled', true)
            ->set('data.field_config.predefined_fields.notes.enabled', false)
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertNull($this->space->refresh()->field_config);
    }

    public function test_once_a_field_is_touched_the_space_has_its_own_and_keeps_the_rest(): void
    {
        $page = $this->page()
            ->set('data.field_config.predefined_fields.notes.enabled', true)
            ->call('save')
            ->assertHasNoFormErrors();

        $fields = $this->space->refresh()->field_config['predefined_fields'] ?? [];
        $this->assertTrue($fields['activity_name']['enabled']);
        $this->assertSame('admin_only', $fields['contact_phone']['visibility']);
        $this->assertSame('admin_only', $fields['notes']['visibility']);
        $this->assertSame('projector', array_first($this->space->field_config['custom_fields'] ?? [])['key']);

        // On the same open page, going back to what the template has is a change like any other
        $page->set('data.field_config.predefined_fields.notes.enabled', false)->call('save')->assertHasNoFormErrors();
        $this->assertFalse($this->space->refresh()->field_config['predefined_fields']['notes']['enabled'] ?? null);
    }

    /**
     * @return Testable<EditBookableResource>
     */
    private function page(): Testable
    {
        return Livewire::test(EditBookableResource::class, ['record' => $this->space->id]);
    }

    /**
     * @return array<mixed>
     */
    private function asked(): array
    {
        return app(BookingFieldConfigServiceInterface::class)->getFormFields($this->space->id, UserModel::factory()->create());
    }
}
