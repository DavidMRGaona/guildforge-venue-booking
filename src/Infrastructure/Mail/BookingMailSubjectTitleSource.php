<?php

declare(strict_types=1);

namespace Modules\VenueBookings\Infrastructure\Mail;

use App\Application\Authorization\Services\AuthorizationServiceInterface;
use App\Application\Mail\Contracts\MailSubjectTitleSourceInterface;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Str;
use Modules\VenueBookings\Application\Services\BookingMailSubjects;
use Modules\VenueBookings\Infrastructure\Persistence\Eloquent\Models\BookingModel;

/**
 * What the bookings somebody muted are called now (core#1229), completed or not: their space and day,
 * as the mails say. Each person reads their own, as in BookingPolicy::view(); whoever sees or manages
 * the bookings of everybody reads them all, since managing them is what sends the notice of a new one.
 */
final readonly class BookingMailSubjectTitleSource implements MailSubjectTitleSourceInterface
{
    private const array EVERY_BOOKING = ['venuebookings:bookings.view_any', 'venuebookings:bookings.manage'];

    public function __construct(
        private AuthorizationServiceInterface $authorization,
    ) {}

    public function type(): string
    {
        return BookingMailSubjects::BOOKING;
    }

    public function titles(array $ids, Authenticatable $account): array
    {
        $ids = array_values(array_filter($ids, Str::isUuid(...)));

        if ($ids === [] || ! $account instanceof UserModel) {
            return [];
        }

        // Asked once, never for each booking
        $readsEvery = $this->authorization->canAny($account, self::EVERY_BOOKING);
        $query = BookingModel::query()->with('resource:id,name')->whereKey($ids);

        if (! $readsEvery) {
            $query->where('user_id', $account->id);
        }

        $titles = [];

        foreach ($query->get(['id', 'resource_id', 'date']) as $booking) {
            $titles[$booking->id] = BookingMailSubjects::booking($booking->id, $booking->resource->name, $booking->date->format('Y-m-d'))->label;
        }

        return $titles;
    }
}
