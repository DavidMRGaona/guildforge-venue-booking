<?php

declare(strict_types=1);

namespace Modules\VenueBookings\Tests\Feature\Analytics;

use App\Application\Analytics\Services\UsageFilterRegistryInterface;
use Illuminate\Support\Str;
use Modules\VenueBookings\Infrastructure\Persistence\Eloquent\Models\BookableResourceModel;
use Tests\Support\Analytics\UsageFilterTestCase;

/**
 * The filters of the booking page that the usage analytics may report (core#944): the space, by
 * its slug, and the calendar view.
 */
final class VenueBookingsUsageFiltersTest extends UsageFilterTestCase
{
    protected ?string $moduleName = 'venue-bookings';

    public function test_the_booking_page_declares_the_space_by_slug_and_the_view(): void
    {
        $this->makeSpace('sala-grande', 'active');
        $this->makeSpace('sala-pequena', 'active');
        $this->makeSpace('almacen', 'inactive');

        $filters = app(UsageFilterRegistryInterface::class)->forPage('VenueBookings/Index');

        $this->assertSame(['month', 'week', 'day'], $filters['view']);
        $slugs = $filters['space'];
        $this->assertIsArray($slugs);
        $this->assertContains('sala-grande', $slugs);
        $this->assertContains('sala-pequena', $slugs);
        $this->assertNotContains('almacen', $slugs);
        $this->assertEqualsCanonicalizing(['space', 'view'], array_keys($filters));
    }

    public function test_the_other_pages_declare_nothing(): void
    {
        $this->assertNoUsageFilters('VenueBookings/MyBookings');
    }

    private function makeSpace(string $slug, string $status): void
    {
        BookableResourceModel::create([
            'id' => (string) Str::uuid(),
            'name' => $slug,
            'slug' => $slug,
            'status' => $status,
            'sort_order' => 0,
        ]);
    }
}
