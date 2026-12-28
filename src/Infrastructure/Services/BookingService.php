<?php

declare(strict_types=1);

namespace Modules\VenueBookings\Infrastructure\Services;

use App\Application\Analytics\Services\UsagePublisherInterface;
use App\Application\Authorization\Services\AuthorizationServiceInterface;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\DB;
use Modules\VenueBookings\Application\DTOs\CancelBookingDTO;
use Modules\VenueBookings\Application\DTOs\CreateBookingDTO;
use Modules\VenueBookings\Application\DTOs\MoveBookingDTO;
use Modules\VenueBookings\Application\DTOs\Response\BookingResponseDTO;
use Modules\VenueBookings\Application\Services\BookingAccountInterface;
use Modules\VenueBookings\Application\Services\BookingLockInterface;
use Modules\VenueBookings\Application\Services\BookingServiceInterface;
use Modules\VenueBookings\Application\Services\SlotAvailabilityServiceInterface;
use Modules\VenueBookings\Domain\Entities\BookableResource;
use Modules\VenueBookings\Domain\Entities\Booking;
use Modules\VenueBookings\Domain\Entities\OperatingSchedule;
use Modules\VenueBookings\Domain\Enums\BookingStatus;
use Modules\VenueBookings\Domain\Events\BookingCancelled;
use Modules\VenueBookings\Domain\Events\BookingCompleted;
use Modules\VenueBookings\Domain\Events\BookingConfirmed;
use Modules\VenueBookings\Domain\Events\BookingCreated;
use Modules\VenueBookings\Domain\Events\BookingExpired;
use Modules\VenueBookings\Domain\Events\BookingMoved;
use Modules\VenueBookings\Domain\Events\BookingNoShow;
use Modules\VenueBookings\Domain\Events\BookingRejected;
use Modules\VenueBookings\Domain\Exceptions\AccountUnavailableException;
use Modules\VenueBookings\Domain\Exceptions\BookableResourceUnavailableException;
use Modules\VenueBookings\Domain\Exceptions\BookingAlreadyStartedException;
use Modules\VenueBookings\Domain\Exceptions\BookingCancellationNotAllowedException;
use Modules\VenueBookings\Domain\Exceptions\BookingNotCancellableException;
use Modules\VenueBookings\Domain\Exceptions\BookingNotEndedException;
use Modules\VenueBookings\Domain\Exceptions\BookingNotStartedException;
use Modules\VenueBookings\Domain\Exceptions\SlotOutsideScheduleException;
use Modules\VenueBookings\Domain\Exceptions\SlotUnavailableException;
use Modules\VenueBookings\Domain\Repositories\BookableResourceRepositoryInterface;
use Modules\VenueBookings\Domain\Repositories\BookingRepositoryInterface;
use Modules\VenueBookings\Domain\Repositories\OperatingScheduleRepositoryInterface;
use Modules\VenueBookings\Domain\ValueObjects\BookableResourceId;
use Modules\VenueBookings\Domain\ValueObjects\BookingFieldValue;
use Modules\VenueBookings\Domain\ValueObjects\BookingId;
use Modules\VenueBookings\Domain\ValueObjects\TimeRange;
use Modules\VenueBookings\Infrastructure\Analytics\VenueBookingsUsageEvents;

final readonly class BookingService implements BookingServiceInterface
{
    public function __construct(
        private BookingRepositoryInterface $bookingRepository,
        private SlotAvailabilityServiceInterface $slotAvailabilityService,
        private BookingSettingsReader $settingsReader,
        private OperatingScheduleRepositoryInterface $scheduleRepository,
        private AuthorizationServiceInterface $authorization,
        private BookingRules $rules,
        private BookableResourceRepositoryInterface $resourceRepository,
        private BookingLockInterface $lock,
        private UsagePublisherInterface $usage,
        private BookingAccountInterface $accounts,
    ) {}

    public function createBooking(CreateBookingDTO $dto): BookingResponseDTO
    {
        $timeRange = TimeRange::written($dto->startTime, $dto->endTime);

        // The website sends the day whose slots the range was picked from; one past that day's
        // midnight is stored on the day it takes place
        $schedule = $this->scheduleRepository->findByResource(BookableResourceId::fromString($dto->resourceId));
        $date = $schedule?->startDateOf($dto->date, $timeRange) ?? $dto->date;

        $created = $this->create($dto, $date, applySettingsRules: true);

        // Only the website's way of booking: the staff's and the approved events' are not counted
        $this->usage->record(VenueBookingsUsageEvents::BOOKING_CREATED, [
            'slot_bucket' => $schedule?->slotsCoveredOn($date, $timeRange) ?? 1,
            'status' => $created->status->value,
            'linked' => $dto->gameTableId !== null || $dto->campaignId !== null || $dto->tournamentId !== null,
        ]);

        return $created;
    }

    public function createBookingAsStaff(CreateBookingDTO $dto, ?string $adminNotes = null): BookingResponseDTO
    {
        // The staff write the day the booking starts on
        return $this->create($dto, $dto->date, applySettingsRules: false, adminNotes: $adminNotes);
    }

    public function createBookingForApprovedEvent(CreateBookingDTO $dto, ?string $adminNotes = null): BookingResponseDTO
    {
        // Approving the event is the staff's review: the booking skips the settings rules and the
        // approval of the space, like the panel's, and is confirmed whatever the approval mode
        return $this->create($dto, $dto->date, applySettingsRules: false, confirmed: true, adminNotes: $adminNotes);
    }

    public function moveBookingAsStaff(MoveBookingDTO $dto): BookingResponseDTO
    {
        $id = BookingId::fromString($dto->bookingId);
        $booking = $this->bookingRepository->findOrFail($id);
        $resourceId = BookableResourceId::fromString($dto->resourceId);
        $timeRange = TimeRange::written($dto->startTime, $dto->endTime);

        // A finished booking takes up no slot: the staff correct its record without the space's checks
        if ($booking->status->isFinal()) {
            [, $moved] = $this->changeHolding($dto->handedTo, $id, fn (Booking $current): Booking => $this->corrected($current, $current->movedTo($resourceId, $dto->date, $timeRange)));

            return BookingResponseDTO::fromEntity($moved);
        }

        $resource = $this->resourceRepository->find($resourceId);

        if (! $resourceId->equals($booking->resourceId) && $resource instanceof BookableResource && ! $resource->isActive()) {
            throw BookableResourceUnavailableException::withId($dto->resourceId);
        }

        $lockedResourceId = strtolower($resource?->id->value ?? $dto->resourceId);

        [$booking, $moved] = $this->lock->forBooking($booking->userId, $lockedResourceId, fn (): array => $this->changeHolding($dto->handedTo, $id, function (Booking $current) use ($dto, $resourceId, $timeRange): Booking {
            $moved = $current->movedTo($resourceId, $dto->date, $timeRange);

            // Finished while this waited (cancelled with its account, say): it takes up no slot
            if ($current->status->isFinal()) {
                return $this->corrected($current, $moved);
            }

            // A booking keeping its start may be lengthened or change room while under way
            if ($moved->startsAtAnotherTimeThan($current) && $this->hasStarted($moved)) {
                throw BookingAlreadyStartedException::forSlot($dto->date, $timeRange->startTime);
            }

            $this->assertFitsSchedule($resourceId, $dto->date, $timeRange);

            if ($this->bookingRepository->hasOverlappingBooking($resourceId, $dto->date, $timeRange, $current->id)) {
                throw SlotUnavailableException::forTimeRange($dto->date, $timeRange->startTime, $timeRange->endTime);
            }

            return $moved;
        }));

        // Once, after the lock is released; the event itself waits for any open transaction
        if (! $booking->status->isFinal() && $moved->takesPlaceElsewhereOrAtAnotherTimeThan($booking)) {
            BookingMoved::dispatch(
                $booking->id->value,
                $booking->userId,
                $booking->resourceId->value,
                $booking->date,
                substr($booking->timeRange->startTime, 0, 5),
                substr($booking->timeRange->endTime, 0, 5),
                $dto->notifyOwner,
            );
        }

        return BookingResponseDTO::fromEntity($moved);
    }

    private function create(
        CreateBookingDTO $dto,
        string $date,
        bool $applySettingsRules,
        bool $confirmed = false,
        ?string $adminNotes = null,
    ): BookingResponseDTO {
        $timeRange = TimeRange::written($dto->startTime, $dto->endTime);
        $resourceId = BookableResourceId::fromString($dto->resourceId);

        // Only active resources are offered on the booking page. An unknown one is refused below,
        // where it has no schedule.
        $resource = $this->resourceRepository->find($resourceId);

        if ($resource instanceof BookableResource && ! $resource->isActive()) {
            throw BookableResourceUnavailableException::withId($dto->resourceId);
        }

        $initialStatus = ! $confirmed && $this->settingsReader->requiresApproval()
            ? BookingStatus::Pending
            : BookingStatus::Confirmed;

        $fieldValues = array_map(
            BookingFieldValue::fromArray(...),
            $dto->fieldValues,
        );

        $booking = new Booking(
            id: BookingId::generate(),
            resourceId: $resourceId,
            userId: $dto->userId,
            date: $date,
            timeRange: $timeRange,
            status: $initialStatus,
            eventId: $dto->eventId,
            gameTableId: $dto->gameTableId,
            tournamentId: $dto->tournamentId,
            campaignId: $dto->campaignId,
            fieldValues: $fieldValues,
            adminNotes: $adminNotes,
            confirmedAt: $initialStatus === BookingStatus::Confirmed
                ? new \DateTimeImmutable
                : null,
        );

        // Checked and saved under the lock: two requests cannot both pass the active booking
        // limit or the overlap check. The events go out once the lock is released.
        // Locked by the stored id of the resource when it exists, not by the id as it was sent
        $lockedResourceId = strtolower($resource?->id->value ?? $dto->resourceId);

        $this->lock->forBooking($dto->userId, $lockedResourceId, fn () => DB::transaction(function () use ($booking, $dto, $date, $resourceId, $timeRange, $applySettingsRules, $confirmed): void {
            $this->assertAccountCanBook($dto->userId, approvedEvent: $confirmed);

            // Whoever asks, a slot that has already started cannot be booked
            if ($this->hasStarted($booking)) {
                throw BookingAlreadyStartedException::forSlot($date, $timeRange->startTime);
            }

            // The rules of the settings share the space among members booking on the website,
            // administrators included; staff booking in the panel make the exception on purpose
            if ($applySettingsRules) {
                $this->rules->assertCanBook($dto->userId, $date, $timeRange->startTime);
            }

            $this->assertFitsSchedule($resourceId, $date, $timeRange);

            if (! $this->slotAvailabilityService->isSlotAvailable($dto->resourceId, $date, $timeRange)) {
                throw SlotUnavailableException::forTimeRange($date, $timeRange->startTime, $timeRange->endTime);
            }

            $this->bookingRepository->save($booking);
        }));

        BookingCreated::dispatch(
            $booking->id->value,
            $booking->resourceId->value,
            $booking->userId,
            $booking->date,
            $booking->timeRange->startTime,
            $booking->timeRange->endTime,
        );

        if ($initialStatus === BookingStatus::Confirmed) {
            BookingConfirmed::dispatch($booking->id->value, $booking->userId);
        }

        return BookingResponseDTO::fromEntity($booking);
    }

    public function confirmBooking(string $bookingId): BookingResponseDTO
    {
        $booking = $this->transition($bookingId, static fn (Booking $booking) => $booking->confirm());

        BookingConfirmed::dispatch($booking->id->value, $booking->userId);

        return BookingResponseDTO::fromEntity($booking);
    }

    public function cancelBooking(CancelBookingDTO $dto): BookingResponseDTO
    {
        [$cancelled, $wasConfirmed] = $this->cancel($dto, function (Booking $booking) use ($dto): void {
            // Permission first: someone who may not cancel never learns the booking exists
            if (! $this->canCancel($dto->userId, $booking->userId)) {
                throw BookingCancellationNotAllowedException::forUser($dto->bookingId, $dto->userId);
            }

            if ($this->hasStarted($booking)) {
                throw BookingCancellationNotAllowedException::alreadyStarted($dto->bookingId);
            }

            if (! $booking->isCancellable()) {
                throw BookingNotCancellableException::withId($dto->bookingId);
            }
        });

        // The reason is never sent. Who cancels another person's booking from the website holds
        // `bookings.cancel_any`; the panel's cancellation is counted by the panel's own events
        $this->usage->record(VenueBookingsUsageEvents::BOOKING_CANCELLED, [
            'by' => $dto->userId === $cancelled->userId ? 'owner' : 'staff',
            'was_confirmed' => $wasConfirmed,
        ]);

        return BookingResponseDTO::fromEntity($cancelled);
    }

    public function cancelBookingAsStaff(CancelBookingDTO $dto): BookingResponseDTO
    {
        [$cancelled] = $this->cancel($dto);

        return BookingResponseDTO::fromEntity($cancelled);
    }

    public function canCancel(string $userId, string $bookingOwnerId): bool
    {
        $user = UserModel::query()->find($userId);

        if ($user === null) {
            return false;
        }

        if ($userId === $bookingOwnerId && $this->authorization->can($user, 'venuebookings:bookings.cancel_own')) {
            return true;
        }

        return $this->authorization->can($user, 'venuebookings:bookings.cancel_any');
    }

    /**
     * @param  (Closure(Booking): void)|null  $assertAllowed
     * @return array{Booking, bool} the cancelled booking and whether it was confirmed
     */
    private function cancel(CancelBookingDTO $dto, ?Closure $assertAllowed = null): array
    {
        $wasConfirmed = false;

        $booking = $this->transition($dto->bookingId, function (Booking $booking) use ($dto, $assertAllowed, &$wasConfirmed): void {
            if ($assertAllowed instanceof Closure) {
                $assertAllowed($booking);
            }

            $wasConfirmed = $booking->status === BookingStatus::Confirmed;
            $booking->cancel($this->reasonFor($booking, $dto->reason));
        });

        BookingCancelled::dispatch(
            $booking->id->value,
            $booking->userId,
            $booking->cancellationReason,
            $wasConfirmed,
        );

        return [$booking, $wasConfirmed];
    }

    /**
     * Changes the status of a booking as it is right now, held meanwhile: one read earlier would
     * bring back what an erasure took away, or undo what somebody else just did.
     *
     * @param  Closure(Booking): void  $transition
     * @param  MoveBookingDTO|null  $correction  where and when it really was, for the transition to look at
     */
    private function transition(string $bookingId, Closure $transition, ?MoveBookingDTO $correction = null): Booking
    {
        [, $booking] = $this->change(BookingId::fromString($bookingId), static function (Booking $booking) use ($transition, $correction): Booking {
            if ($correction instanceof MoveBookingDTO) {
                $booking = $booking->movedTo(BookableResourceId::fromString($correction->resourceId), $correction->date, TimeRange::written($correction->startTime, $correction->endTime));
            }

            $transition($booking);

            return $booking;
        });

        return $booking;
    }

    /**
     * @param  string|null  $userId  an account to hold before the booking, in the order an erasure takes them
     * @param  Closure(Booking): Booking  $change
     * @return array{Booking, Booking}
     */
    private function changeHolding(?string $userId, BookingId $id, Closure $change): array
    {
        return DB::transaction(function () use ($userId, $id, $change): array {
            if ($userId !== null) {
                $this->accounts->hold($userId);
            }

            return $this->change($id, $change);
        });
    }

    /**
     * @param  Closure(Booking): Booking  $change
     * @return array{Booking, Booking} the booking it read, and the one it saved
     */
    private function change(BookingId $id, Closure $change): array
    {
        return DB::transaction(function () use ($id, $change): array {
            $current = $this->bookingRepository->findForUpdateOrFail($id);
            $changed = $change($current);
            $this->bookingRepository->save($changed);

            return [$current, $changed];
        });
    }

    /**
     * No reason is kept about an account that names nobody any more: it would name it again.
     */
    private function reasonFor(Booking $booking, ?string $reason): ?string
    {
        return $reason === null || $this->accounts->isAnonymized($booking->userId) ? null : $reason;
    }

    /**
     * Taken before anything of the booking, as an erasure takes it: either the erasure finds the
     * new booking or this finds the account gone.
     *
     * An approval takes no lock here: the core holds the author's account before the proposal
     * (core#1197), and a core older than that holds only the proposal, which the erasure needs too,
     * so asking for the account then would leave each waiting for the other. Either way the erasure
     * reaches the bookings only once the approval commits.
     *
     * @throws AccountUnavailableException
     */
    private function assertAccountCanBook(string $userId, bool $approvedEvent): void
    {
        if (! $approvedEvent) {
            $this->accounts->hold($userId);
        } elseif ($this->accounts->isAnonymized($userId)) {
            throw AccountUnavailableException::cannotBook($userId);
        }
    }

    public function rejectBooking(string $bookingId, ?string $reason = null): BookingResponseDTO
    {
        $booking = $this->transition($bookingId, fn (Booking $booking) => $booking->reject($this->reasonFor($booking, $reason)));

        BookingRejected::dispatch($booking->id->value, $booking->userId, $booking->cancellationReason);

        return BookingResponseDTO::fromEntity($booking);
    }

    public function markCompleted(string $bookingId, ?MoveBookingDTO $correction = null): BookingResponseDTO
    {
        $timezone = $this->settingsReader->getDateTimeZone();
        $booking = $this->transition($bookingId, static fn (Booking $booking) => $booking->markCompleted(CarbonImmutable::now($timezone), $timezone), $correction);

        BookingCompleted::dispatch($booking->id->value, $booking->userId);

        return BookingResponseDTO::fromEntity($booking);
    }

    public function markNoShow(string $bookingId, ?MoveBookingDTO $correction = null): BookingResponseDTO
    {
        $timezone = $this->settingsReader->getDateTimeZone();
        $booking = $this->transition($bookingId, static fn (Booking $booking) => $booking->markNoShow(CarbonImmutable::now($timezone), $timezone), $correction);

        BookingNoShow::dispatch($booking->id->value, $booking->userId);

        return BookingResponseDTO::fromEntity($booking);
    }

    public function expireBooking(string $bookingId): BookingResponseDTO
    {
        $timezone = $this->settingsReader->getDateTimeZone();
        $booking = $this->transition($bookingId, static fn (Booking $booking) => $booking->expire(CarbonImmutable::now($timezone), $timezone));

        BookingExpired::dispatch($booking->id->value, $booking->userId);

        // Done by the hourly task: recorded as the system, with nothing about the booking
        $this->usage->record(VenueBookingsUsageEvents::BOOKING_EXPIRED);

        return BookingResponseDTO::fromEntity($booking);
    }

    /**
     * The range, starting on $date, must be made of the slots the booking page offers: those of
     * $date, or those the day before lists past its midnight. The day is open, the range starts
     * and ends on slot boundaries (one whole block in block mode) and, in slot mode, it spans
     * between the minimum and the maximum consecutive slots.
     */
    private function assertFitsSchedule(BookableResourceId $resourceId, string $date, TimeRange $timeRange): void
    {
        $schedule = $this->scheduleRepository->findByResource($resourceId);

        if (! $schedule instanceof OperatingSchedule) {
            throw SlotOutsideScheduleException::forTimeRange($date, $timeRange->startTime, $timeRange->endTime);
        }

        $schedule->assertFits($date, $timeRange);
    }

    /**
     * A finished booking, held, with its new space and times: never one that happened ahead of time.
     *
     * @throws BookingNotEndedException
     * @throws BookingNotStartedException
     */
    private function corrected(Booking $current, Booking $moved): Booking
    {
        $timezone = $this->settingsReader->getDateTimeZone();
        $moved->assertNotAheadOfTime($current, CarbonImmutable::now($timezone), $timezone);

        return $moved;
    }

    /**
     * Whether the booking has started now, read in the venue timezone.
     */
    private function hasStarted(Booking $booking): bool
    {
        $timezone = $this->settingsReader->getDateTimeZone();

        return $booking->hasStarted(CarbonImmutable::now($timezone), $timezone);
    }
}
