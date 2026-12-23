<?php

declare(strict_types=1);

namespace Modules\VenueBookings\Tests\Feature\Filament\Resources;

use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Modules\VenueBookings\Filament\Resources\BookableResourceResource;
use Modules\VenueBookings\Filament\Resources\BookableResourceResource\Pages\CreateBookableResource;
use Modules\VenueBookings\Filament\Resources\BookableResourceResource\Pages\EditBookableResource;
use Modules\VenueBookings\Infrastructure\Persistence\Eloquent\Models\BookableResourceModel;
use Tests\Support\Authorization\CreatesUsersWithPermissions;
use Tests\Support\Modules\InteractsWithModulePanel;
use Tests\Support\Modules\ModuleTestCase;

final class BookableResourceCreateTest extends ModuleTestCase
{
    use CreatesUsersWithPermissions;
    use InteractsWithModulePanel;

    protected ?string $moduleName = 'venue-bookings';

    protected bool $autoEnableModule = true;

    protected function setUp(): void
    {
        parent::setUp();

        $this->registerOnAdminPanel([BookableResourceResource::class]);
        $this->actingAsPanelAdmin();

        config()->set('modules.settings.venue-bookings.predefined_fields', [
            'activity_name' => ['enabled' => true, 'required' => true, 'visibility' => 'public'],
            'num_participants' => ['enabled' => true, 'required' => false, 'visibility' => 'authenticated'],
            'contact_phone' => ['enabled' => false],
            'notes' => ['enabled' => false],
        ]);
        config()->set('modules.settings.venue-bookings.custom_fields', [
            ['key' => 'projector', 'label' => 'Proyector', 'type' => 'text', 'required' => false, 'visibility' => 'public'],
        ]);
    }

    public function test_the_create_form_starts_from_the_default_field_template(): void
    {
        Livewire::test(CreateBookableResource::class)
            ->assertFormSet([
                'field_config.predefined_fields.activity_name.enabled' => true,
                'field_config.predefined_fields.activity_name.required' => true,
                'field_config.predefined_fields.num_participants.enabled' => true,
                'field_config.predefined_fields.contact_phone.enabled' => false,
            ]);
    }

    public function test_a_new_space_keeps_the_template_fields(): void
    {
        Livewire::test(CreateBookableResource::class)
            ->fillForm(['name' => 'Sala nueva'])
            ->call('create')
            ->assertHasNoFormErrors();

        $config = $this->storedFieldConfig('Sala nueva');

        $this->assertTrue($config['predefined_fields']['activity_name']['enabled']);
        $this->assertTrue($config['predefined_fields']['activity_name']['required']);
        $this->assertSame('projector', $config['custom_fields'][0]['key']);
    }

    public function test_changes_made_in_the_form_win_over_the_template(): void
    {
        Livewire::test(CreateBookableResource::class)
            ->fillForm([
                'name' => 'Sala sin campos',
                'field_config.predefined_fields.activity_name.enabled' => false,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $config = $this->storedFieldConfig('Sala sin campos');

        $this->assertFalse($config['predefined_fields']['activity_name']['enabled']);
        $this->assertTrue($config['predefined_fields']['num_participants']['enabled']);
    }

    public function test_the_phone_and_notes_of_a_new_space_start_for_administrators(): void
    {
        // The template of this site holds no visibility for them: they were always off
        Livewire::test(CreateBookableResource::class)
            ->fillForm([
                'name' => 'Sala con teléfono',
                'field_config.predefined_fields.contact_phone.enabled' => true,
                'field_config.predefined_fields.notes.enabled' => true,
            ])
            ->assertDontSee(__('venue-bookings::messages.settings.public_phone.heading'))
            ->call('create')
            ->assertHasNoFormErrors();

        $fields = $this->storedFieldConfig('Sala con teléfono')['predefined_fields'];
        $this->assertSame('admin_only', $fields['contact_phone']['visibility']);
        $this->assertSame('admin_only', $fields['notes']['visibility']);
    }

    public function test_a_space_that_already_shows_the_phone_keeps_doing_so_with_a_warning(): void
    {
        $space = $this->space(['contact_phone' => ['enabled' => true, 'required' => false, 'visibility' => 'public'], 'notes' => ['enabled' => false]]);

        Livewire::test(EditBookableResource::class, ['record' => $space->id])
            ->assertSee(__('venue-bookings::messages.settings.public_phone.heading'))
            ->set('data.field_config.predefined_fields.notes.enabled', true)
            ->call('save')
            ->assertHasNoFormErrors();

        $fields = $space->refresh()->field_config['predefined_fields'] ?? [];
        $this->assertSame('public', $fields['contact_phone']['visibility']);
        $this->assertSame('admin_only', $fields['notes']['visibility']);
    }

    public function test_a_field_added_to_a_space_starts_for_registered_users(): void
    {
        $page = Livewire::test(EditBookableResource::class, ['record' => $this->space([])->id])
            ->callAction(TestAction::make('add')->schemaComponent('field_config.custom_fields'));

        $this->assertSame(['authenticated'], array_column(array_values($page->get('data.field_config.custom_fields')), 'visibility'));
    }

    /**
     * @param  array<string, array<string, mixed>>  $predefinedFields
     */
    private function space(array $predefinedFields): BookableResourceModel
    {
        return BookableResourceModel::create([
            'id' => (string) Str::uuid(),
            'name' => 'Sala',
            'slug' => 'sala',
            'status' => 'active',
            'sort_order' => 0,
            'field_config' => ['predefined_fields' => $predefinedFields, 'custom_fields' => []],
        ]);
    }

    /**
     * @return array{predefined_fields: array<string, array<string, mixed>>, custom_fields: array<int, array<string, mixed>>}
     */
    private function storedFieldConfig(string $name): array
    {
        $config = BookableResourceModel::query()->where('name', $name)->firstOrFail()->field_config;

        $this->assertIsArray($config);

        return [
            'predefined_fields' => (array) ($config['predefined_fields'] ?? []),
            'custom_fields' => array_values((array) ($config['custom_fields'] ?? [])),
        ];
    }
}
