<?php

declare(strict_types=1);

namespace Modules\VenueBookings\Tests\Feature\Filament;

use Filament\GlobalSearch\GlobalSearchResult;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Modules\VenueBookings\Filament\Resources\BookableResourceResource;
use Modules\VenueBookings\Filament\Resources\BookingResource;
use Modules\VenueBookings\Infrastructure\Persistence\Eloquent\Models\BookableResourceModel;
use Modules\VenueBookings\Infrastructure\Persistence\Eloquent\Models\BookingModel;
use Tests\Support\Authorization\CreatesUsersWithPermissions;
use Tests\Support\Filament\AdminPanel;
use Tests\Support\Filament\AssertsGlobalSearchConvention;
use Tests\Support\Modules\InteractsWithModulePanel;
use Tests\Support\Modules\ModuleTestCase;

/**
 * The panel search (Cmd/Ctrl+K) finds bookable spaces by name (venue-bookings#179). Bookings have
 * no name of their own and who books is personal data, so they stay out on purpose.
 */
final class PanelSearchTest extends ModuleTestCase
{
    use AssertsGlobalSearchConvention;
    use CreatesUsersWithPermissions;
    use InteractsWithModulePanel;

    protected ?string $moduleName = 'venue-bookings';

    protected bool $autoEnableModule = true;

    protected function setUp(): void
    {
        parent::setUp();

        $this->registerOnAdminPanel([BookableResourceResource::class, BookingResource::class]);
        $this->actingAsPanelAdmin();
    }

    public function test_every_resource_says_how_the_panel_search_finds_it(): void
    {
        $this->assertPanelResourcesDeclareGlobalSearch('Modules\\VenueBookings\\');
    }

    public function test_a_space_is_found_by_its_name(): void
    {
        $this->space('Sala grande');
        $this->space('Terraza');

        $this->assertSame(['Sala grande'], $this->titles($this->search('grande')));
    }

    public function test_bookings_are_not_searchable_by_who_books(): void
    {
        $room = $this->space('Sala grande');
        $booker = $this->editorWithPermissions(['venuebookings:bookings.view_any']);
        BookingModel::create([
            'id' => (string) Str::uuid(),
            'resource_id' => $room->id,
            'user_id' => $booker->id,
            'date' => now()->addDays(3)->toDateString(),
            'start_time' => '18:00',
            'end_time' => '20:00',
            'status' => 'pending',
        ]);

        $this->assertFalse(BookingResource::canGloballySearch());

        $bookingUrls = array_filter(
            $this->search((string) $booker->name),
            static fn (GlobalSearchResult $result): bool => str_starts_with($result->url, BookingResource::getUrl('index')),
        );

        $this->assertSame([], array_values($bookingUrls));
    }

    public function test_the_result_opens_the_space_edit_page(): void
    {
        $room = $this->space('Sala grande');
        $this->actingAs($this->editorWithPermissions(['venuebookings:bookings.manage']));

        $result = $this->search('grande')[0];

        $this->assertSame(BookableResourceResource::getUrl('edit', ['record' => $room]), $result->url);
    }

    public function test_nobody_without_the_permission_finds_spaces(): void
    {
        $this->space('Sala grande');
        $this->actingAs($this->editorWithPermissions(['venuebookings:bookings.view_any']));

        $this->assertSame([], $this->titles($this->search('grande')));
    }

    private function space(string $name): BookableResourceModel
    {
        return BookableResourceModel::create([
            'id' => (string) Str::uuid(),
            'name' => $name,
            'slug' => Str::slug($name),
            'status' => 'active',
            'sort_order' => 0,
        ]);
    }

    /**
     * @return list<GlobalSearchResult>
     */
    private function search(string $query): array
    {
        $provider = AdminPanel::get()->getGlobalSearchProvider();
        $this->assertNotNull($provider);
        $results = $provider->getResults($query);
        $this->assertNotNull($results);

        $all = [];

        foreach ($results->getCategories() as $groupResults) {
            foreach ($groupResults instanceof Collection ? $groupResults->all() : (array) $groupResults as $result) {
                if ($result instanceof GlobalSearchResult) {
                    $all[] = $result;
                }
            }
        }

        return $all;
    }

    /**
     * @param  list<GlobalSearchResult>  $results
     * @return list<string>
     */
    private function titles(array $results): array
    {
        return array_map(
            static fn (GlobalSearchResult $result): string => $result->title instanceof Htmlable ? $result->title->toHtml() : $result->title,
            $results,
        );
    }
}
