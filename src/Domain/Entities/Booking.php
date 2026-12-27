<?php

declare(strict_types=1);

namespace Modules\VenueBookings\Domain\Entities;

use DateTimeImmutable;
use DateTimeZone;
use Modules\VenueBookings\Domain\Enums\BookingStatus;
use Modules\VenueBookings\Domain\Exceptions\BookingNotEndedException;
use Modules\VenueBookings\Domain\Exceptions\BookingNotStartedException;
use Modules\VenueBookings\Domain\Exceptions\InvalidStatusTransitionException;
use Modules\VenueBookings\Domain\ValueObjects\BookableResourceId;
use Modules\VenueBookings\Domain\ValueObjects\BookingFieldValue;
use Modules\VenueBookings\Domain\ValueObjects\BookingId;
use Modules\VenueBookings\Domain\ValueObjects\TimeRange;

final class Booking
{
    /**
     * @param  array<BookingFieldValue>  $fieldValues
     */
    public function __construct(
        public readonly BookingId $id,
        public readonly BookableResourceId $resourceId,
        public readonly string $userId,
        public readonly string $date,
        public readonly TimeRange $timeRange,
        public BookingStatus $status = BookingStatus::Pending,
        public ?string $eventId = null,
        public ?string $gameTableId = null,
        public ?string $tournamentId = null,
        public ?string $campaignId = null,
        public array $fieldValues = [],
        public ?string $cancellationReason = null,
        public ?string $adminNotes = null,
        public ?DateTimeImmutable $confirmedAt = null,
        public ?DateTimeImmutable $cancelledAt = null,
    ) {}

    public function confirm(): void
    {
        $this->transitionTo(BookingStatus::Confirmed);
        $this->confirmedAt = new DateTimeImmutable;
    }

    public function cancel(?string $reason = null): void
    {
        $this->transitionTo(BookingStatus::Cancelled);
        $this->cancellationReason = $reason;
        $this->cancelledAt = new DateTimeImmutable;
    }

    public function reject(?string $reason = null): void
    {
        $this->transitionTo(BookingStatus::Rejected);
        $this->cancellationReason = $reason;
    }

    /**
     * A booking can only be completed once it has ended: $now is compared with the end read in the
     * venue timezone the caller passes. Completed is final and counts as something that happened
     * (the activity contract reads it), so it cannot be recorded ahead of time.
     */
    public function markCompleted(DateTimeImmutable $now, DateTimeZone $timezone): void
    {
        if ($this->status->canTransitionTo(BookingStatus::Completed) && $now < $this->endsAt($timezone)) {
            throw BookingNotEndedException::forSlot($this->date, $this->timeRange->endTime);
        }

        $this->transitionTo(BookingStatus::Completed);
    }

    /**
     * A no-show can only be recorded from the start time on: $now is compared with the start
     * read in the venue timezone the caller passes.
     */
    public function markNoShow(DateTimeImmutable $now, DateTimeZone $timezone): void
    {
        if ($this->status->canTransitionTo(BookingStatus::NoShow) && ! $this->hasStarted($now, $timezone)) {
            throw BookingNotStartedException::forSlot($this->date, $this->timeRange->startTime);
        }

        $this->transitionTo(BookingStatus::NoShow);
    }

    /**
     * A pending booking nobody approved expires once it has ended: $now is compared with the
     * end read in the venue timezone the caller passes. While under way it can still be approved.
     */
    public function expire(DateTimeImmutable $now, DateTimeZone $timezone): void
    {
        if ($this->status->canTransitionTo(BookingStatus::Expired) && $now < $this->endsAt($timezone)) {
            throw BookingNotEndedException::forSlot($this->date, $this->timeRange->endTime);
        }

        $this->transitionTo(BookingStatus::Expired);
    }

    public function isCancellable(): bool
    {
        return $this->status->isActive();
    }

    /**
     * When the booking starts. Date and times are stored as venue wall-clock values,
     * so they are read in the venue timezone the caller passes.
     */
    public function startsAt(DateTimeZone $timezone): DateTimeImmutable
    {
        return new DateTimeImmutable("{$this->date} {$this->timeRange->startTime}", $timezone);
    }

    /**
     * When the booking ends, read in the venue timezone the caller passes. A range that
     * crosses midnight ends on the next day.
     *
     * The end date is worked out first and the end read straight from it, so an end time
     * that happens twice (clocks going back) is always the same moment, whatever day the
     * booking starts: moving an instant a day forward would keep the offset it started with.
     */
    public function endsAt(DateTimeZone $timezone): DateTimeImmutable
    {
        return self::endOf($this->date, $this->timeRange, $timezone);
    }

    /**
     * The end of a booking that starts on $date (`Y-m-d`) in the given range, for callers that hold
     * a stored row and not an entity (the activity source), so the rule is written once.
     */
    public static function endOf(string $date, TimeRange $timeRange, DateTimeZone $timezone): DateTimeImmutable
    {
        $endDate = $timeRange->crossesMidnight()
            ? (new DateTimeImmutable($date, new DateTimeZone('UTC')))->modify('+1 day')->format('Y-m-d')
            : $date;

        return new DateTimeImmutable("{$endDate} {$timeRange->endTime}", $timezone);
    }

    /**
     * Whether this booking takes up any of $range starting on $date. The real start and end
     * decide (dates are the calendar day each range starts on), so a range that crosses
     * midnight meets the early hours of the next day.
     */
    public function overlaps(string $date, TimeRange $range): bool
    {
        // Times are wall clock, so UTC only carries them
        $utc = new DateTimeZone('UTC');
        $start = new DateTimeImmutable("{$date} {$range->startTime}", $utc);
        $end = new DateTimeImmutable("{$date} {$range->endTime}", $utc);

        if ($range->crossesMidnight()) {
            $end = $end->modify('+1 day');
        }

        return $this->startsAt($utc) < $end && $this->endsAt($utc) > $start;
    }

    /**
     * Whether the booking has started at $now: from its start time on (inclusive),
     * whatever timezone $now is expressed in.
     */
    public function hasStarted(DateTimeImmutable $now, DateTimeZone $timezone): bool
    {
        return self::startHasPassed($this->startsAt($timezone), $now);
    }

    /**
     * The one rule for «already started»: from the start moment on (inclusive). Shared by
     * hasStarted() and by whoever asks before a booking exists (the proposal's early warning).
     */
    public static function startHasPassed(DateTimeImmutable $startsAt, DateTimeImmutable $now): bool
    {
        return $now >= $startsAt;
    }

    /**
     * The same booking on another resource, date or time range, with everything else kept.
     */
    public function movedTo(BookableResourceId $resourceId, string $date, TimeRange $timeRange): self
    {
        return new self(
            id: $this->id,
            resourceId: $resourceId,
            userId: $this->userId,
            date: $date,
            timeRange: $timeRange,
            status: $this->status,
            eventId: $this->eventId,
            gameTableId: $this->gameTableId,
            tournamentId: $this->tournamentId,
            campaignId: $this->campaignId,
            fieldValues: $this->fieldValues,
            cancellationReason: $this->cancellationReason,
            adminNotes: $this->adminNotes,
            confirmedAt: $this->confirmedAt,
            cancelledAt: $this->cancelledAt,
        );
    }

    /**
     * A completed booking or a no-show says that something happened, so correcting its day or times cannot take
     * it ahead of time either (venue-booking#216): the same moments as markCompleted() and markNoShow(). The rest
     * of it is corrected whenever it was, also one already ahead of time.
     *
     * @param  self  $previous  as it was before movedTo()
     *
     * @throws BookingNotEndedException
     * @throws BookingNotStartedException
     */
    public function assertNotAheadOfTime(self $previous, DateTimeImmutable $now, DateTimeZone $timezone): void
    {
        if (! $this->takesPlaceAtAnotherTimeThan($previous)) {
            return;
        }

        if ($this->status === BookingStatus::Completed && $now < $this->endsAt($timezone)) {
            throw BookingNotEndedException::forSlot($this->date, $this->timeRange->endTime);
        }

        if ($this->status === BookingStatus::NoShow && ! $this->hasStarted($now, $timezone)) {
            throw BookingNotStartedException::forSlot($this->date, $this->timeRange->startTime);
        }
    }

    /**
     * Whether $other starts at a different moment (date or start time; seconds ignored).
     */
    public function startsAtAnotherTimeThan(self $other): bool
    {
        return $this->date !== $other->date
            || substr($this->timeRange->startTime, 0, 5) !== substr($other->timeRange->startTime, 0, 5);
    }

    /**
     * Whether $other is on another resource or starts or ends at another time (seconds ignored).
     */
    public function takesPlaceElsewhereOrAtAnotherTimeThan(self $other): bool
    {
        // Resource ids are UUIDs, whatever their letter case
        return strtolower($this->resourceId->value) !== strtolower($other->resourceId->value)
            || $this->takesPlaceAtAnotherTimeThan($other);
    }

    private function takesPlaceAtAnotherTimeThan(self $other): bool
    {
        return $this->startsAtAnotherTimeThan($other)
            || substr($this->timeRange->endTime, 0, 5) !== substr($other->timeRange->endTime, 0, 5);
    }

    public function belongsTo(string $userId): bool
    {
        return $this->userId === $userId;
    }

    private function transitionTo(BookingStatus $newStatus): void
    {
        if (! $this->status->canTransitionTo($newStatus)) {
            throw InvalidStatusTransitionException::fromTo(
                $this->status->value,
                $newStatus->value,
            );
        }

        $this->status = $newStatus;
    }
}
