<?php

declare(strict_types=1);

namespace Modules\VenueBookings\Tests\Integration\PeriodTotals;

use App\Application\PeriodTotals\Contracts\PeriodTotalsSourceInterface;
use App\Application\Services\TimezoneServiceInterface;
use App\Domain\PeriodActivities\ValueObjects\ActivityPeriod;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Modules\VenueBookings\Domain\Enums\BookingStatus;
use Modules\VenueBookings\Infrastructure\PeriodTotals\BookingPeriodTotalsSource;
use Modules\VenueBookings\Infrastructure\Persistence\Eloquent\Models\BookingModel;
use Modules\VenueBookings\Tests\Support\MakesBookings;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Support\PeriodTotals\PeriodTotalsSourceTestCase;
use Tests\Support\Time\UsesUtcStorage;

/**
 * How much the venue was used in a period (core#1333): the completed bookings and the different
 * days with one, only as figures. Everything runs with the dates stored in UTC, where a day
 * compared with an instant takes in the last day of the year before and leaves out its own.
 */
final class BookingPeriodTotalsSourceTest extends PeriodTotalsSourceTestCase
{
    use MakesBookings;
    use UsesUtcStorage;

    protected ?string $moduleName = 'venue-bookings';

    private int $queriesAsked = 0;

    /** Which query fails, from 1: none with 0 */
    private int $failingQuery = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->useUtcStorage();
        $this->setUpRoom();
    }

    protected function periodTotalsSource(): PeriodTotalsSourceInterface
    {
        return $this->app->make(BookingPeriodTotalsSource::class);
    }

    protected function createCountedInPeriodTotals(DateTimeImmutable $at): void
    {
        $this->bookingAt('completed', $at);
    }

    protected function createUncountedInPeriodTotals(DateTimeImmutable $at): void
    {
        foreach (BookingStatus::cases() as $status) {
            if ($status !== BookingStatus::Completed) {
                $this->bookingAt($status->value, $at);
                // On a day of its own too, or a day already counted would hide it
                $this->bookingAt($status->value, $at->modify('+1 day'));
            }
        }
    }

    public function test_the_type_the_keys_and_the_names_are_fixed(): void
    {
        $this->assertSame('venue-bookings.usage', $this->periodTotalsSource()->type());
        $this->assertSame(['completed_bookings' => 0, 'days_used' => 0], $this->figuresOf2026());

        $this->app->setLocale('es');
        $this->assertSame('Uso del local', $this->periodTotalsSource()->label());
        $this->assertSame(['Reservas completadas', 'Días con alguna reserva completada'], $this->names());

        $this->app->setLocale('en');
        $this->assertSame('Venue usage', $this->periodTotalsSource()->label());
        $this->assertSame(['Completed bookings', 'Days with a completed booking'], $this->names());
    }

    public function test_the_names_never_tell_a_space_nor_what_a_setting_says(): void
    {
        $names = $this->names();
        config()->set('modules.settings.venue-bookings.custom_fields', [['key' => 'secret', 'label' => 'Sala secreta', 'enabled' => true]]);
        config()->set('modules.settings.venue-bookings.time_block_presets', [['name' => 'Sala secreta', 'open' => '10:00', 'close' => '14:00']]);
        $this->makeBooking(date: '2026-05-16', room: $this->makeRoom('Sala secreta'));

        $this->assertSame($names, $this->names());
        $this->assertSame('Uso del local', $this->periodTotalsSource()->label());
    }

    public function test_a_day_with_several_bookings_or_several_spaces_is_one_day(): void
    {
        $other = $this->makeRoom('Sala pequeña');
        $this->makeBooking(date: '2026-05-16', start: '10:00', end: '12:00');
        $this->makeBooking(date: '2026-05-16', start: '12:00', end: '14:00');
        $this->makeBooking(date: '2026-05-16', start: '16:00', end: '18:00');
        $this->makeBooking(date: '2026-05-16', start: '10:00', end: '12:00', room: $other);
        $this->makeBooking(date: '2026-05-17', room: $other);

        $this->assertSame(['completed_bookings' => 5, 'days_used' => 2], $this->figuresOf2026());
    }

    /** SQLite keeps whatever text it is given, and a migration of the module writes the day alone */
    public function test_a_day_written_in_two_ways_is_one_day(): void
    {
        $this->makeBooking(date: '2026-05-16');
        DB::table('venuebookings_bookings')->where('id', $this->makeBooking(date: '2026-05-16')->id)->update(['date' => '2026-05-16']);
        DB::table('venuebookings_bookings')->where('id', $this->makeBooking(date: '2026-05-16')->id)->update(['date' => '2026-05-16 00:00:00']);

        $this->assertSame(['completed_bookings' => 3, 'days_used' => 1], $this->figuresOf2026());
    }

    public function test_a_booking_that_crosses_midnight_counts_once_on_the_day_it_starts(): void
    {
        $this->makeBooking(date: '2026-12-31', start: '22:00', end: '02:00');

        $this->assertSame(['completed_bookings' => 1, 'days_used' => 1], $this->figuresOf2026());
        $this->assertSame(['completed_bookings' => 0, 'days_used' => 0], $this->figures('2027-01-01', '2028-01-01'));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function statusesThatNeverCount(): array
    {
        $statuses = [];

        foreach (BookingStatus::cases() as $status) {
            if ($status !== BookingStatus::Completed) {
                $statuses[$status->value] = [$status->value];
            }
        }

        return $statuses;
    }

    #[DataProvider('statusesThatNeverCount')]
    public function test_only_completed_bookings_count(string $status): void
    {
        $this->makeBooking(date: '2026-05-16');
        $this->makeBooking($status, date: '2026-05-17');

        $this->assertSame(['completed_bookings' => 1, 'days_used' => 1], $this->figuresOf2026());
    }

    /** Only a figure leaves the module, so whose the booking is makes no difference */
    public function test_the_bookings_of_accounts_that_left_still_count(): void
    {
        $deactivated = UserModel::factory()->create();
        $this->makeBooking(user: $deactivated, date: '2026-05-16');
        $deactivated->delete();

        $anonymized = UserModel::factory()->create();
        $this->makeBooking(user: $anonymized, date: '2026-05-17');
        $anonymized->forceFill(['anonymized_at' => now()])->save();
        $anonymized->delete();

        $this->assertSame(['completed_bookings' => 2, 'days_used' => 2], $this->figuresOf2026());
    }

    /** The database takes them away with their space, and the figure goes down (README) */
    public function test_the_bookings_of_a_deleted_space_or_account_are_no_longer_there_to_count(): void
    {
        $gone = $this->makeRoom('Sala pequeña');
        $account = UserModel::factory()->create();
        $this->makeBooking(date: '2026-05-16');
        $this->makeBooking(date: '2026-05-17', room: $gone);
        $this->makeBooking(user: $account, date: '2026-05-18');
        $this->assertSame(['completed_bookings' => 3, 'days_used' => 3], $this->figuresOf2026());

        $gone->delete();
        $account->forceDelete();

        $this->assertSame(['completed_bookings' => 1, 'days_used' => 1], $this->figuresOf2026());
    }

    /**
     * Ahead of the site, behind it, and on the other side of the date line
     *
     * @return array<string, array{string}>
     */
    public static function venueTimezones(): array
    {
        return [
            'the same as the site' => ['Europe/Madrid'],
            'ahead' => ['Asia/Tokyo'],
            'behind' => ['America/Los_Angeles'],
            'far ahead' => ['Pacific/Kiritimati'],
        ];
    }

    /** The day of a booking is written in the venue's zone and counted as it is written, never converted */
    #[DataProvider('venueTimezones')]
    public function test_the_day_is_the_one_written_on_the_booking_whatever_the_zone_of_the_venue(string $timezone): void
    {
        config()->set('modules.settings.venue-bookings.timezone', $timezone);

        foreach (['00:00', '12:00', '23:00'] as $start) {
            $end = sprintf('%02d:30', (int) $start);
            $this->makeBooking(date: '2025-12-31', start: $start, end: $end);
            $this->makeBooking(date: '2026-01-01', start: $start, end: $end);
            $this->makeBooking(date: '2026-12-31', start: $start, end: $end);
            $this->makeBooking(date: '2027-01-01', start: $start, end: $end);
        }

        $this->assertSame(['completed_bookings' => 3, 'days_used' => 1], $this->figures('2025-01-01', '2026-01-01'));
        $this->assertSame(['completed_bookings' => 6, 'days_used' => 2], $this->figuresOf2026());
        $this->assertSame(['completed_bookings' => 3, 'days_used' => 1], $this->figures('2027-01-01', '2028-01-01'));
    }

    public function test_it_counts_in_the_database_without_reading_any_booking(): void
    {
        $this->makeBooking(date: '2026-05-16');
        $read = 0;
        BookingModel::retrieved(static function () use (&$read): void {
            $read++;
        });
        DB::enableQueryLog();

        $this->figuresOf2026();

        $queries = array_column(DB::getQueryLog(), 'query');
        DB::disableQueryLog();
        $this->assertSame(0, $read);
        $this->assertNotSame([], $queries);

        foreach ($queries as $query) {
            $this->assertStringContainsStringIgnoringCase('count(', $query);
        }
    }

    /** One at a time: with all of them failing, a total that hides its failure goes unseen behind the other */
    public function test_what_cannot_be_counted_is_a_failure_and_never_a_zero(): void
    {
        $this->makeBooking(date: '2026-05-16');
        DB::connection()->beforeExecuting(function (): void {
            if (++$this->queriesAsked === $this->failingQuery) {
                throw new RuntimeException('This query fails.');
            }
        });

        $this->figuresOf2026();
        $queries = $this->queriesAsked;
        $this->assertGreaterThanOrEqual(2, $queries, 'Each total is counted in the database.');
        $hidden = [];

        foreach (range(1, $queries) as $number) {
            $this->queriesAsked = 0;
            $this->failingQuery = $number;

            try {
                $hidden[$number] = $this->figuresOf2026();
            } catch (RuntimeException) {
                // What the core expects: it gives the source as not read
            }
        }

        $this->assertSame([], $hidden, 'A query failed and the source gave figures all the same.');
    }

    private function bookingAt(string $status, DateTimeImmutable $at): void
    {
        $start = $this->app->make(TimezoneServiceInterface::class)->toDisplay($at);

        $this->makeBooking(
            $status,
            date: $start->format('Y-m-d'),
            start: $start->format('H:i'),
            end: $start->modify('+1 hour')->format('H:i'),
        );
    }

    /**
     * @return array<string, int>
     */
    private function figuresOf2026(): array
    {
        return $this->figures('2026-01-01', '2027-01-01');
    }

    /**
     * @return array<string, int>
     */
    private function figures(string $from, string $to): array
    {
        return array_column($this->periodTotalsSource()->totals($this->period($from, $to)), 'count', 'key');
    }

    /**
     * @return list<string>
     */
    private function names(): array
    {
        return array_column($this->periodTotalsSource()->totals($this->period('2026-01-01', '2027-01-01')), 'label');
    }

    private function period(string $from, string $to): ActivityPeriod
    {
        $timezone = $this->app->make(TimezoneServiceInterface::class);

        return new ActivityPeriod($timezone->fromDisplayWallTime($from.' 00:00'), $timezone->fromDisplayWallTime($to.' 00:00'));
    }
}
