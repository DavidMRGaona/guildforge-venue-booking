<?php

declare(strict_types=1);

namespace Modules\VenueBookings\Infrastructure\Services;

use Illuminate\Support\Facades\DB;
use Modules\VenueBookings\Application\Services\BookingAccountInterface;
use Modules\VenueBookings\Domain\Exceptions\AccountUnavailableException;
use Modules\VenueBookings\Infrastructure\Persistence\Eloquent\Models\BookingModel;

/**
 * What the staff save from the edit page besides the move and the status, which BookingService
 * writes. The page may have been opened before the account was anonymized, so whether the booking
 * takes texts is decided again here.
 */
final readonly class BookingEditor
{
    /** What people write in a booking or about it */
    public const array TEXTS = ['field_values', 'cancellation_reason', 'admin_notes'];

    public function __construct(private BookingAccountInterface $accounts) {}

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws AccountUnavailableException when it is handed to an account that is gone
     */
    public function save(BookingModel $booking, array $data): void
    {
        // Its own ways of changing: a page opened a while ago would bring an old one back
        unset($data['status']);

        DB::transaction(function () use ($booking, $data): void {
            $person = $data['user_id'] ?? null;

            // The account first, then the booking: the order an erasure takes them in
            if (is_string($person) && strtolower($person) !== strtolower($booking->user_id)) {
                $this->accounts->hold($person);
            }

            BookingModel::query()->whereKey($booking->getKey())->lockForUpdate()->value('id');
            $booking->refresh();

            // Texts about an account that names nobody would name them again, even when the
            // booking is handed to somebody else in the same save
            if ($this->accounts->isAnonymized($booking->user_id)) {
                $data = array_diff_key($data, array_flip(self::TEXTS));
            }

            $booking->update($data);
        });
    }
}
