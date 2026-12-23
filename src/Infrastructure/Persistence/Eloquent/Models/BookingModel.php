<?php

declare(strict_types=1);

namespace Modules\VenueBookings\Infrastructure\Persistence\Eloquent\Models;

use App\Infrastructure\Persistence\Eloquent\Concerns\StoresInstantsInStorageTimezone;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Carbon\CarbonImmutable;
use DateTimeImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\VenueBookings\Domain\Entities\Booking;
use Modules\VenueBookings\Domain\Enums\BookingStatus;
use Modules\VenueBookings\Domain\ValueObjects\TimeRange;
use Modules\VenueBookings\Infrastructure\Persistence\Eloquent\Casts\TimeOfDay;
use Modules\VenueBookings\Infrastructure\Services\BookingNoticesForgetter;
use Modules\VenueBookings\Infrastructure\Services\BookingSettingsReader;

/**
 * @property string $id
 * @property string $resource_id
 * @property string $user_id
 * @property Carbon $date
 * @property string $start_time
 * @property string $end_time
 * @property BookingStatus $status
 * @property string|null $event_id
 * @property string|null $game_table_id
 * @property string|null $tournament_id
 * @property string|null $campaign_id
 * @property array<int, array{field_key: string, field_label: string, value: mixed, visibility: string}>|null $field_values
 * @property string|null $cancellation_reason
 * @property string|null $admin_notes
 * @property Carbon|null $confirmed_at
 * @property Carbon|null $cancelled_at
 * @property Carbon|null $reminder_sent_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read BookableResourceModel $resource
 * @property-read UserModel|null $user
 * @property-read UserModel|null $account
 */
final class BookingModel extends Model
{
    use HasUuids;
    use StoresInstantsInStorageTimezone;

    protected $table = 'venuebookings_bookings';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $fillable = [
        'id',
        'resource_id',
        'user_id',
        'date',
        'start_time',
        'end_time',
        'status',
        'event_id',
        'game_table_id',
        'tournament_id',
        'campaign_id',
        'field_values',
        'cancellation_reason',
        'admin_notes',
        'confirmed_at',
        'cancelled_at',
        'reminder_sent_at',
    ];

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'date' => 'date:Y-m-d',
            'start_time' => TimeOfDay::class,
            'end_time' => TimeOfDay::class,
            'status' => BookingStatus::class,
            'field_values' => 'array',
            'confirmed_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'reminder_sent_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // A reminder belongs to a date and start time: once a booking is moved,
        // it is due for a new one.
        self::updating(function (BookingModel $booking): void {
            if ($booking->isDirty('reminder_sent_at')) {
                return;
            }

            if ($booking->isDirty('date') || $booking->getOriginal('start_time') !== $booking->getAttribute('start_time')) {
                $booking->setAttribute('reminder_sent_at', null);
            }
        });

        // Its notices on the bell and the mutes about it go with it
        self::deleted(function (BookingModel $booking): void {
            app(BookingNoticesForgetter::class)->forgetBooking($booking->id);
        });
    }

    /**
     * Whether the booking has started now, read in the venue timezone (same rule as the entity).
     */
    public function hasStarted(): bool
    {
        $timezone = app(BookingSettingsReader::class)->getDateTimeZone();

        return CarbonImmutable::now($timezone) >= new DateTimeImmutable("{$this->date->format('Y-m-d')} {$this->start_time}", $timezone);
    }

    /**
     * Whether the booking has ended now, read in the venue timezone (same rule as the entity: a
     * range that crosses midnight ends the next day).
     */
    public function hasEnded(): bool
    {
        $timezone = app(BookingSettingsReader::class)->getDateTimeZone();

        return CarbonImmutable::now($timezone) >= Booking::endOf(
            $this->date->format('Y-m-d'),
            new TimeRange($this->start_time, $this->end_time),
            $timezone,
        );
    }

    /**
     * @return BelongsTo<BookableResourceModel, $this>
     */
    public function resource(): BelongsTo
    {
        return $this->belongsTo(BookableResourceModel::class, 'resource_id');
    }

    /**
     * @return BelongsTo<UserModel, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(UserModel::class, 'user_id');
    }

    /**
     * Whoever booked, deactivated accounts included.
     *
     * @return BelongsTo<UserModel, $this>
     */
    public function account(): BelongsTo
    {
        return $this->belongsTo(UserModel::class, 'user_id')->withTrashed();
    }

    /**
     * Whether whoever booked names nobody any more: nothing is written about them either.
     */
    public function isOfAnonymizedAccount(): bool
    {
        return $this->account?->anonymized_at !== null;
    }
}
