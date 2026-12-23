<?php

declare(strict_types=1);

namespace Modules\VenueBookings\Tests\Unit\Infrastructure\Services;

use App\Application\Authorization\Services\AuthorizationServiceInterface;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Modules\VenueBookings\Application\Services\ModuleIntegrationServiceInterface;
use Modules\VenueBookings\Domain\Entities\BookableResource;
use Modules\VenueBookings\Domain\Enums\BookableResourceStatus;
use Modules\VenueBookings\Domain\Enums\BookingFieldType;
use Modules\VenueBookings\Domain\Enums\FieldVisibility;
use Modules\VenueBookings\Domain\Repositories\BookableResourceRepositoryInterface;
use Modules\VenueBookings\Domain\ValueObjects\BookableResourceId;
use Modules\VenueBookings\Domain\ValueObjects\ResourceFieldConfig;
use Modules\VenueBookings\Infrastructure\Services\BookingFieldConfigService;
use PHPUnit\Framework\MockObject\Stub;
use Tests\TestCase;

final class BookingFieldConfigServiceTest extends TestCase
{
    private ModuleIntegrationServiceInterface&Stub $moduleIntegration;

    private BookableResourceRepositoryInterface&Stub $resourceRepository;

    private BookingFieldConfigService $service;

    private string $resourceId;

    private const array PARTICIPANTS_AND_A_CUSTOM_NUMBER = [
        'predefined_fields' => [
            'num_participants' => ['enabled' => true, 'required' => false, 'visibility' => 'public'],
        ],
        'custom_fields' => [
            ['key' => 'tables', 'label' => 'Mesas', 'type' => 'number', 'required' => false, 'visibility' => 'public'],
        ],
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->moduleIntegration = $this->createStub(ModuleIntegrationServiceInterface::class);
        $this->moduleIntegration->method('isGameTablesModuleAvailable')->willReturn(false);
        $this->moduleIntegration->method('isTournamentsModuleAvailable')->willReturn(false);

        $this->resourceRepository = $this->createStub(BookableResourceRepositoryInterface::class);

        $this->service = new BookingFieldConfigService($this->moduleIntegration, $this->resourceRepository, app(AuthorizationServiceInterface::class));

        $this->resourceId = 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee';
    }

    protected function tearDown(): void
    {
        config()->offsetUnset('modules.settings.venue-bookings');
        parent::tearDown();
    }

    public function test_get_enabled_fields_uses_resource_field_config(): void
    {
        $this->mockResourceWithFieldConfig([
            'predefined_fields' => [
                'activity_name' => ['enabled' => true, 'required' => true, 'visibility' => 'public'],
                'num_participants' => ['enabled' => true, 'required' => false, 'visibility' => 'authenticated'],
            ],
            'custom_fields' => [],
        ]);

        $fields = $this->service->getEnabledFields($this->resourceId);

        $this->assertCount(2, $fields);
        $this->assertSame('activity_name', $fields[0]->key);
        $this->assertSame(BookingFieldType::Text->value, $fields[0]->type);
        $this->assertSame('num_participants', $fields[1]->key);
        $this->assertSame(BookingFieldType::Number->value, $fields[1]->type);
    }

    public function test_get_enabled_fields_returns_empty_when_all_disabled(): void
    {
        $this->mockResourceWithFieldConfig([
            'predefined_fields' => [
                'activity_name' => ['enabled' => false, 'required' => false, 'visibility' => 'public'],
                'notes' => ['enabled' => false, 'required' => false, 'visibility' => 'public'],
            ],
            'custom_fields' => [],
        ]);

        $fields = $this->service->getEnabledFields($this->resourceId);

        $this->assertCount(0, $fields);
    }

    public function test_get_enabled_fields_respects_required_flag(): void
    {
        $this->mockResourceWithFieldConfig([
            'predefined_fields' => [
                'activity_name' => ['enabled' => true, 'required' => true, 'visibility' => 'public'],
                'notes' => ['enabled' => true, 'required' => false, 'visibility' => 'public'],
            ],
            'custom_fields' => [],
        ]);

        $fields = $this->service->getEnabledFields($this->resourceId);

        $this->assertCount(2, $fields);
        $this->assertTrue($fields[0]->required);
        $this->assertFalse($fields[1]->required);
    }

    public function test_get_enabled_fields_respects_visibility(): void
    {
        $this->mockResourceWithFieldConfig([
            'predefined_fields' => [
                'activity_name' => ['enabled' => true, 'required' => false, 'visibility' => 'public'],
                'contact_phone' => ['enabled' => true, 'required' => false, 'visibility' => 'admin_only'],
            ],
            'custom_fields' => [],
        ]);

        $fields = $this->service->getEnabledFields($this->resourceId);

        $this->assertCount(2, $fields);
        $this->assertSame(FieldVisibility::Public->value, $fields[0]->visibility);
        $this->assertSame(FieldVisibility::AdminOnly->value, $fields[1]->visibility);
    }

    public function test_whoever_books_is_asked_for_their_phone_and_notes_whoever_reads_them_afterwards(): void
    {
        $this->mockResourceWithFieldConfig([
            'predefined_fields' => [
                'activity_name' => ['enabled' => true, 'required' => false, 'visibility' => 'admin_only'],
                'num_participants' => ['enabled' => true, 'required' => false, 'visibility' => 'authenticated'],
                'contact_phone' => ['enabled' => true, 'required' => true, 'visibility' => 'admin_only'],
                'notes' => ['enabled' => true, 'required' => false, 'visibility' => 'permission'],
            ],
            'custom_fields' => [
                ['key' => 'deposit', 'label' => 'Fianza', 'type' => 'text', 'required' => false, 'visibility' => 'admin_only'],
            ],
        ]);
        // Somebody with no role nor permission, told without the database
        $service = new BookingFieldConfigService($this->moduleIntegration, $this->resourceRepository, $this->createStub(AuthorizationServiceInterface::class));
        $person = UserModel::factory()->make();

        $keys = static fn (array $fields): array => array_column($fields, 'key');

        $this->assertSame(['num_participants', 'contact_phone', 'notes'], $keys($service->getFormFields($this->resourceId, $person)));
        $this->assertSame(['num_participants'], $keys($service->getVisibleFields($this->resourceId, $person)));
        $this->assertSame([], $keys($service->getFormFields($this->resourceId, null)));
        $rules = $service->getValidationRules($this->resourceId, $person);
        $this->assertSame(['required', 'string', 'max:255'], $rules['field_values.contact_phone']);
        $this->assertSame(['nullable', 'string', 'max:2000'], $rules['field_values.notes']);
        $this->assertArrayNotHasKey('field_values.deposit', $rules);
    }

    public function test_a_phone_or_notes_without_a_saved_visibility_are_for_administrators_only(): void
    {
        $this->mockResourceWithFieldConfig([
            'predefined_fields' => [
                'activity_name' => ['enabled' => true],
                'contact_phone' => ['enabled' => true, 'visibility' => null],
                'notes' => ['enabled' => true],
            ],
            'custom_fields' => [],
        ]);

        $this->assertSame(
            ['activity_name' => 'authenticated', 'contact_phone' => 'admin_only', 'notes' => 'admin_only'],
            array_column($this->service->getEnabledFields($this->resourceId), 'visibility', 'key'),
        );
    }

    public function test_get_enabled_fields_returns_empty_when_no_field_config(): void
    {
        $this->mockResourceWithFieldConfig(null);

        $fields = $this->service->getEnabledFields($this->resourceId);

        $this->assertCount(0, $fields);
    }

    public function test_falls_back_to_global_config_when_resource_has_no_field_config(): void
    {
        $this->mockResourceWithFieldConfig(null);

        config()->set('modules.settings.venue-bookings.predefined_fields', [
            'activity_name' => ['enabled' => true, 'required' => true, 'visibility' => 'public'],
        ]);

        $fields = $this->service->getEnabledFields($this->resourceId);

        $this->assertCount(1, $fields);
        $this->assertSame('activity_name', $fields[0]->key);
    }

    public function test_falls_back_to_global_config_when_resource_not_found(): void
    {
        $this->resourceRepository->method('find')->willReturn(null);

        config()->set('modules.settings.venue-bookings.predefined_fields', [
            'notes' => ['enabled' => true, 'required' => false, 'visibility' => 'authenticated'],
        ]);

        $fields = $this->service->getEnabledFields($this->resourceId);

        $this->assertCount(1, $fields);
        $this->assertSame('notes', $fields[0]->key);
    }

    public function test_get_enabled_fields_includes_custom_fields(): void
    {
        $this->mockResourceWithFieldConfig([
            'predefined_fields' => [
                'activity_name' => ['enabled' => true, 'required' => true, 'visibility' => 'public'],
            ],
            'custom_fields' => [
                ['key' => 'num-socios', 'label' => 'Nº Socios', 'type' => 'number', 'required' => true, 'visibility' => 'admin_only'],
            ],
        ]);

        $fields = $this->service->getEnabledFields($this->resourceId);

        $this->assertCount(2, $fields);
        $this->assertSame('activity_name', $fields[0]->key);
        $this->assertSame('num-socios', $fields[1]->key);
    }

    public function test_custom_select_field_options_are_read_one_per_line(): void
    {
        // The admin form stores the options of a select field as text, one per line
        $this->mockResourceWithFieldConfig([
            'predefined_fields' => [],
            'custom_fields' => [
                ['key' => 'game-system', 'label' => 'Sistema de juego', 'type' => 'select', 'required' => true, 'visibility' => 'public', 'options' => "Warhammer\r\n D&D \n\nPathfinder\n"],
                ['key' => 'extra', 'label' => 'Extra', 'type' => 'text', 'required' => false, 'visibility' => 'public', 'options' => null],
                ['key' => 'other', 'label' => 'Otro', 'type' => 'text', 'required' => false, 'visibility' => 'public'],
            ],
        ]);

        $fields = $this->service->getEnabledFields($this->resourceId);

        $this->assertCount(3, $fields);
        // A custom option is its own value
        $this->assertSame([
            ['value' => 'Warhammer', 'label' => 'Warhammer'],
            ['value' => 'D&D', 'label' => 'D&D'],
            ['value' => 'Pathfinder', 'label' => 'Pathfinder'],
        ], $fields[0]->options);
        $this->assertNull($fields[1]->options);
        $this->assertNull($fields[2]->options);
    }

    public function test_game_tables_and_campaigns_are_offered_by_id_with_their_title_as_label(): void
    {
        config()->set('modules.settings.venue-bookings.associations.game_tables_enabled', true);
        config()->set('modules.settings.venue-bookings.associations.campaigns_enabled', true);
        config()->set('modules.settings.venue-bookings.predefined_fields', []);
        config()->set('modules.settings.venue-bookings.custom_fields', []);

        $integration = $this->createStub(ModuleIntegrationServiceInterface::class);
        $integration->method('isGameTablesModuleAvailable')->willReturn(true);
        $integration->method('offersGameTables')->willReturn(true);
        $integration->method('offersCampaigns')->willReturn(true);
        $integration->method('getUserGameTables')->willReturn([['id' => 'table-1', 'label' => 'Kill Team, liga']]);
        $integration->method('getUserCampaigns')->willReturn([['id' => 'campaign-1', 'label' => 'La maldición de Strahd']]);
        $this->resourceRepository->method('find')->willReturn(null);
        $service = new BookingFieldConfigService($integration, $this->resourceRepository, app(AuthorizationServiceInterface::class));
        $member = new UserModel;
        $member->id = 'aaaaaaaa-0000-7000-8000-000000000001';

        $fields = $service->getEnabledFields($this->resourceId, $member);

        $this->assertSame(['game_table_id', 'campaign_id'], array_map(fn ($field): string => $field->key, $fields));
        $this->assertSame([['value' => 'table-1', 'label' => 'Kill Team, liga']], $fields[0]->options);
        $this->assertSame([['value' => 'campaign-1', 'label' => 'La maldición de Strahd']], $fields[1]->options);
        // A visitor cannot book: nothing is listed for them
        $this->assertSame([[], []], array_map(fn ($field): ?array => $field->options, $service->getEnabledFields($this->resourceId)));
    }

    public function test_the_visible_field_keys_follow_the_visible_fields_without_listing_any_option(): void
    {
        config()->set('modules.settings.venue-bookings.associations.game_tables_enabled', true);
        config()->set('modules.settings.venue-bookings.associations.game_tables_visibility', 'public');
        config()->set('modules.settings.venue-bookings.associations.campaigns_enabled', true);
        config()->set('modules.settings.venue-bookings.associations.campaigns_visibility', 'authenticated');
        $this->mockResourceWithFieldConfig([
            'predefined_fields' => [
                'activity_name' => ['enabled' => true, 'required' => true, 'visibility' => 'public'],
                'notes' => ['enabled' => true, 'required' => false, 'visibility' => 'authenticated'],
            ],
            'custom_fields' => [],
        ]);

        $integration = $this->createMock(ModuleIntegrationServiceInterface::class);
        $integration->method('isGameTablesModuleAvailable')->willReturn(true);
        $integration->method('offersGameTables')->willReturn(true);
        $integration->method('offersCampaigns')->willReturn(true);
        $integration->method('isTournamentsModuleAvailable')->willReturn(false);
        foreach (['getAvailableGameTables', 'getAvailableCampaigns', 'getAvailableTournaments', 'getUserGameTables', 'getUserCampaigns'] as $listing) {
            $integration->expects($this->never())->method($listing);
        }
        $service = new BookingFieldConfigService($integration, $this->resourceRepository, app(AuthorizationServiceInterface::class));

        $this->assertSame(['activity_name', 'game_table_id'], $service->getVisibleFieldKeys($this->resourceId, null));
    }

    public function test_a_required_association_nobody_offers_is_no_field(): void
    {
        // game-tables disabled, or older than its linkable records: decided by the type
        config()->set('modules.settings.venue-bookings.associations.game_tables_enabled', true);
        config()->set('modules.settings.venue-bookings.associations.game_tables_required', true);
        config()->set('modules.settings.venue-bookings.associations.campaigns_enabled', true);
        config()->set('modules.settings.venue-bookings.associations.campaigns_required', true);
        config()->set('modules.settings.venue-bookings.predefined_fields', []);
        config()->set('modules.settings.venue-bookings.custom_fields', []);
        $integration = $this->createStub(ModuleIntegrationServiceInterface::class);
        $integration->method('isGameTablesModuleAvailable')->willReturn(true);
        $integration->method('offersGameTables')->willReturn(false);
        $integration->method('offersCampaigns')->willReturn(false);
        $this->resourceRepository->method('find')->willReturn(null);
        $service = new BookingFieldConfigService($integration, $this->resourceRepository, app(AuthorizationServiceInterface::class));

        $this->assertSame([], $service->getEnabledFields($this->resourceId));
        $this->assertSame([], $service->getValidationRules($this->resourceId, null));
    }

    public function test_the_capacity_of_the_space_caps_the_number_of_participants(): void
    {
        $this->mockResourceWithFieldConfig(self::PARTICIPANTS_AND_A_CUSTOM_NUMBER, capacity: 8);

        $fields = array_column(array_map(
            static fn ($field): array => ['key' => $field->key, 'max' => $field->max],
            $this->service->getEnabledFields($this->resourceId),
        ), 'max', 'key');

        $this->assertSame(['num_participants' => 8, 'tables' => null], $fields);

        $rules = $this->service->getValidationRules($this->resourceId, null);
        $this->assertSame(['nullable', 'integer', 'min:0', 'max:8'], $rules['field_values.num_participants']);
        $this->assertSame(['nullable', 'integer', 'min:0'], $rules['field_values.tables']);
    }

    public function test_a_space_without_capacity_does_not_cap_the_number_of_participants(): void
    {
        $this->mockResourceWithFieldConfig(self::PARTICIPANTS_AND_A_CUSTOM_NUMBER);

        $this->assertNull($this->service->getEnabledFields($this->resourceId)[0]->max);
        $this->assertSame(
            ['nullable', 'integer', 'min:0'],
            $this->service->getValidationRules($this->resourceId, null)['field_values.num_participants'],
        );
    }

    public function test_get_default_field_config_reads_from_global_config(): void
    {
        config()->set('modules.settings.venue-bookings.predefined_fields', [
            'activity_name' => ['enabled' => true, 'required' => true, 'visibility' => 'public'],
        ]);
        config()->set('modules.settings.venue-bookings.custom_fields', [
            ['key' => 'extra', 'label' => 'Extra', 'type' => 'text', 'required' => false, 'visibility' => 'public'],
        ]);

        $config = $this->service->getDefaultFieldConfig();

        $this->assertCount(1, $config->predefinedFields);
        $this->assertCount(1, $config->customFields);
    }

    /**
     * @param  array<string, mixed>|null  $fieldConfigData
     */
    private function mockResourceWithFieldConfig(?array $fieldConfigData, ?int $capacity = null): void
    {
        $fieldConfig = $fieldConfigData !== null
            ? ResourceFieldConfig::fromArray($fieldConfigData)
            : null;

        $resource = new BookableResource(
            id: BookableResourceId::fromString($this->resourceId),
            name: 'Test Resource',
            slug: 'test-resource',
            description: null,
            capacity: $capacity,
            status: BookableResourceStatus::Active,
            sortOrder: 0,
            fieldConfig: $fieldConfig,
        );

        $this->resourceRepository->method('find')->willReturn($resource);
    }
}
