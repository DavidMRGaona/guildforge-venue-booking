<?php

declare(strict_types=1);

namespace Modules\VenueBookings\Domain\ValueObjects;

use InvalidArgumentException;

/**
 * The hours are kept as `HH:MM`, however they come (`9:00` from the panel, `09:00:00` from the database):
 * everything here, and whoever reads them, compares them as text.
 *
 * Stored bookings and schedules are read with the constructor, so it never refuses an hour: one that cannot be
 * read is kept as it is. What somebody writes goes through written(). `24:00` stays as written, since a day from
 * `00:00` to `24:00` would end where it starts, but as an end it is the same moment as `00:00` of the next day.
 */
final readonly class TimeRange
{
    /** An hour a range may start at, as somebody may write it */
    public const string START = '/^\s*(?:[01]?\d|2[0-3]):[0-5]\d(?::[0-5]\d)?\s*$/D';

    /** The same for the end, midnight as `24:00` too */
    public const string END = '/^\s*(?:(?:[01]?\d|2[0-3]):[0-5]\d(?::[0-5]\d)?|24:00(?::00)?)\s*$/D';

    private const string MIDNIGHT = '24:00';

    public string $startTime;

    public string $endTime;

    public function __construct(string $startTime, string $endTime)
    {
        if ($startTime === $endTime) {
            throw new InvalidArgumentException("Start time and end time cannot be equal ({$startTime}).");
        }

        $this->startTime = self::hour($startTime);
        $this->endTime = self::hour($endTime);
    }

    /**
     * The range somebody has written, to create or move a booking.
     *
     * @throws InvalidArgumentException when either is not an hour, or both are the same one
     */
    public static function written(string $startTime, string $endTime): self
    {
        if (preg_match(self::START, $startTime) !== 1 || preg_match(self::END, $endTime) !== 1) {
            throw new InvalidArgumentException('A time is not an hour of the day.');
        }

        return new self(self::hour($startTime), self::hour($endTime));
    }

    /** "HH:MM" of "H:MM", "HH:MM" or "HH:MM:SS", also with a dot, as schedules may say it; anything else is kept as it is. */
    private static function hour(string $time): string
    {
        return preg_match('/^\s*(\d{1,2})[:.](\d{2})(?::\d{2})?\s*$/D', $time, $parts) === 1
            ? sprintf('%02d:%s', (int) $parts[1], $parts[2])
            : $time;
    }

    public function crossesMidnight(): bool
    {
        return $this->endTime < $this->startTime;
    }

    /** Whether it ends on the day after the one it starts on, midnight itself included */
    public function endsTheNextDay(): bool
    {
        return $this->endTime === self::MIDNIGHT || $this->crossesMidnight();
    }

    /** Whether both end at the same time of the day, seen from the day each one starts */
    public function endsAtTheSameTimeAs(self $other): bool
    {
        return $this->endOnTheClock() === $other->endOnTheClock();
    }

    /** The end as a clock shows it: midnight is `00:00` */
    public function endOnTheClock(): string
    {
        return $this->endTime === self::MIDNIGHT ? '00:00' : $this->endTime;
    }

    public function overlaps(self $other): bool
    {
        $thisSegments = $this->toMinuteSegments();
        $otherSegments = $other->toMinuteSegments();

        foreach ($thisSegments as [$aStart, $aEnd]) {
            foreach ($otherSegments as [$bStart, $bEnd]) {
                if ($aStart < $bEnd && $aEnd > $bStart) {
                    return true;
                }
            }
        }

        return false;
    }

    public function durationMinutes(): int
    {
        $start = strtotime($this->startTime);
        $end = strtotime($this->endTime);

        if ($this->crossesMidnight()) {
            $end += 86400;
        }

        return (int) (($end - $start) / 60);
    }

    public function contains(string $time): bool
    {
        if ($this->crossesMidnight()) {
            return $time >= $this->startTime || $time < $this->endTime;
        }

        return $time >= $this->startTime && $time < $this->endTime;
    }

    /**
     * @return array<array{int, int}>
     */
    private function toMinuteSegments(): array
    {
        $start = $this->timeToMinutes($this->startTime);
        $end = $this->timeToMinutes($this->endTime);

        if ($this->crossesMidnight()) {
            return [[$start, 1440], [0, $end]];
        }

        return [[$start, $end]];
    }

    private function timeToMinutes(string $time): int
    {
        [$hours, $minutes] = explode(':', $time);

        return (int) $hours * 60 + (int) $minutes;
    }

    /**
     * @return array{start_time: string, end_time: string}
     */
    public function toArray(): array
    {
        return [
            'start_time' => $this->startTime,
            'end_time' => $this->endTime,
        ];
    }

    /**
     * @param  array{start_time: string, end_time: string}  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            startTime: $data['start_time'],
            endTime: $data['end_time'],
        );
    }
}
