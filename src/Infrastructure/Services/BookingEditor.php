<?php

declare(strict_types=1);

namespace Modules\VenueBookings\Infrastructure\Services;

use Illuminate\Support\Facades\DB;
use Modules\VenueBookings\Application\Services\BookingAccountInterface;
use Modules\VenueBookings\Domain\Exceptions\AccountUnavailableException;
use Modules\VenueBookings\Infrastructure\Persistence\Eloquent\Models\BookingModel;

/**
 * What the staff save from the edit page besides the move and the status, which BookingService
 * writes. The page may have been filled before the account was anonymized or the booking handed to
 * somebody else, so what it may write is decided again here, with the booking held.
 */
final readonly class BookingEditor
{
    public function __construct(private BookingAccountInterface $accounts) {}

    /**
     * Whether the person chosen can have the booking, asked before anything else of the page is
     * saved. It waits for an erasure under way; save() asks again.
     *
     * @param  array<string, mixed>  $data
     * @param  string  $filledFor  whoever had the booking when the page was filled
     *
     * @throws AccountUnavailableException
     */
    public function assertCanBeHandedOver(array $data, string $filledFor): void
    {
        $person = $this->personChosen($data, $filledFor);

        if ($person !== null) {
            DB::transaction(fn () => $this->accounts->hold($person));
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  string|null  $filledFor  whoever had the booking when the page was filled; null for
     *                                  whoever $booking says
     * @param  string|null  $emptiedFor  the person the page emptied the texts for, if it did: what
     *                                   comes for them was written afterwards
     *
     * @throws AccountUnavailableException when it is handed to an account that is gone
     */
    public function save(BookingModel $booking, array $data, ?string $filledFor = null, ?string $emptiedFor = null): void
    {
        $filledFor ??= $booking->user_id;
        $person = $this->personChosen($data, $filledFor);

        // The status has its own ways of changing, and a person nobody chose now is only the one the
        // page was filled for: a page opened a while ago would bring either back
        unset($data['status'], $data['user_id']);

        DB::transaction(function () use ($booking, $data, $filledFor, $person, $emptiedFor): void {
            // The account first, then the booking: the order an erasure takes them in
            if ($person !== null) {
                $this->accounts->hold($person);
                $data['user_id'] = $person;
            }

            BookingModel::query()->whereKey($booking->getKey())->lockForUpdate()->value('id');
            $booking->refresh();

            $handedOver = $person !== null && ! $this->same($person, $booking->user_id);
            // Another page may have handed it over already: what this one holds would then replace
            // texts of theirs that it never showed
            $writtenForThem = $handedOver && $emptiedFor !== null && $this->same($person, $emptiedFor);

            // Written about somebody who no longer has the booking, or who names nobody any more
            if (! $writtenForThem && (! $this->same($filledFor, $booking->user_id) || $this->accounts->isAnonymized($booking->user_id))) {
                $data = array_diff_key($data, array_flip(BookingTexts::COLUMNS));
            }

            if ($handedOver) {
                $data = [...$data, ...BookingTexts::forSomebodyElse($booking, $data, $writtenForThem)];
            }

            $booking->update($data);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function personChosen(array $data, string $filledFor): ?string
    {
        $person = $data['user_id'] ?? null;

        return is_string($person) && ! $this->same($person, $filledFor) ? $person : null;
    }

    private function same(string $one, string $other): bool
    {
        return strtolower($one) === strtolower($other);
    }
}
