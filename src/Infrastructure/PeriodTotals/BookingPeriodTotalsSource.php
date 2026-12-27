<?php

declare(strict_types=1);

namespace Modules\VenueBookings\Infrastructure\PeriodTotals;

use App\Application\PeriodTotals\Contracts\PeriodTotalsSourceInterface;
use App\Application\PeriodTotals\DTOs\PeriodTotalDTO;
use App\Application\Services\TimezoneServiceInterface;
use App\Domain\PeriodActivities\ValueObjects\ActivityPeriod;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Modules\VenueBookings\Infrastructure\Activity\CompletedBookings;
use Modules\VenueBookings\Infrastructure\Persistence\Eloquent\Models\BookingModel;

/**
 * How much the venue was used in a period (core#1333), for the yearly report: the bookings that
 * were completed and the different days with one. Whoever booked, also accounts that left: only the
 * figure is told, never a space, a person nor a day.
 *
 * What cannot be counted is an exception that goes up, never a 0.
 */
final readonly class BookingPeriodTotalsSource implements PeriodTotalsSourceInterface
{
    /** Consumers store the type and the keys: they never change */
    public const string TYPE = 'venue-bookings.usage';

    public function __construct(
        private CompletedBookings $completed,
        private TimezoneServiceInterface $timezone,
    ) {}

    public function type(): string
    {
        return self::TYPE;
    }

    public function label(): string
    {
        return __('venue-bookings::messages.period_totals.label');
    }

    public function totals(ActivityPeriod $period): array
    {
        return [
            new PeriodTotalDTO(
                'completed_bookings',
                __('venue-bookings::messages.period_totals.completed_bookings'),
                $this->completedIn($period)->count(),
            ),
            new PeriodTotalDTO(
                'days_used',
                __('venue-bookings::messages.period_totals.days_used'),
                // SQLite keeps the text it was given, with or without a time: date() leaves the day alone
                $this->completedIn($period)->distinct()->count(DB::raw('date(date)')),
            ),
        ];
    }

    /**
     * The day of a booking is a day of the venue, the one it starts, without an hour or a zone: it
     * is compared as it is written with the days people see the period start and end, never with an
     * instant.
     *
     * @return Builder<BookingModel>
     */
    private function completedIn(ActivityPeriod $period): Builder
    {
        return $this->completed->query()
            ->where('date', '>=', $this->timezone->toDisplay($period->start)->format('Y-m-d'))
            ->where('date', '<', $this->timezone->toDisplay($period->end)->format('Y-m-d'));
    }
}
