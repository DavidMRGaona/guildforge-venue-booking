<?php

declare(strict_types=1);

namespace Modules\VenueBookings\Infrastructure\Services;

use App\Application\Analytics\Services\UsagePublisherInterface;
use App\Application\Authorization\Services\AuthorizationServiceInterface;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Carbon\CarbonImmutable;
use Modules\VenueBookings\Application\DTOs\CancelBookingDTO;
use Modules\VenueBookings\Application\DTOs\CreateBookingDTO;
use Modules\VenueBookings\Application\DTOs\MoveBookingDTO;
use Modules\VenueBookings\Application\DTOs\Response\BookingResponseDTO;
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
use Modules\VenueBookings\Domain\Exceptions\BookableResourceUnavailableException;
use Modules\VenueBookings\Domain\Exceptions\BookingAlreadyStartedException;
use Modules\VenueBookings\Domain\Exceptions\BookingCancellationNotAllowedException;
use Modules\VenueBookings\Domain\Exceptions\BookingNotCancellableException;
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
    ) {}

    public function createBooking(CreateBookingDTO $dto): BookingResponseDTO
    {
        // The website sends the day whose slots the range was picked from; one past that day's
        // midnight is stored on the day it takes place
        $schedule = $this->scheduleRepository->findByResource(BookableResourceId::fromString($dto->resourceId));
        $date = $schedule?->startDateOf($dto->date, new TimeRange($dto->startTime, $dto->endTime)) ?? $dto->date;

        $created = $this->create($dto, $date, applySettingsRules: true);

        // Only the website's way of booking: the staff's and the approved events' are not counted
        $this->usage->record(VenueBookingsUsageEvents::BOOKING_CREATED, [
            'slot_bucket' => $schedule?->slotsCoveredOn($date, new TimeRange($dto->startTime, $dto->endTime)) ?? 1,
            'status' => $created->status->value,
            'linked' => $dto->gameTableId !== null || $dto->campaignId !== null || $dto->tournamentId !== null,
        ]);

        return $created;
    }

    public function createBookingAsStaff(CreateBookingDTO $dto): BookingResponseDTO
    {
        // The staff write the day the booking starts on
        return $this->create($dto, $dto->date, applySettingsRules: false);
    }

    public function createBookingForApprovedEvent(CreateBookingDTO $dto, ?string $adminNotes = null): BookingResponseDTO
    {
        // Approving the event is the staff's review: the booking skips the settings rules and the
        // approval of the space, like the panel's, and is confirmed whatever the approval mode
        return $this->create($dto, $dto->date, applySettingsRules: false, confirmed: true, adminNotes: $adminNotes);
    }

    public function moveBookingAsStaff(MoveBookingDTO $dto): BookingResponseDTO
    {
        $booking = $this->bookingRepository->findOrFail(BookingId::fromString($dto->bookingId));
        $resourceId = BookableResourceId::fromString($dto->resourceId);
        $timeRange = new TimeRange($dto->startTime, $dto->endTime);
        $moved = $booking->movedTo($resourceId, $dto->date, $timeRange);

        // A finished booking takes up no slot: the staff correct its record freely
        if ($booking->status->isFinal()) {
            $this->bookingRepository->save($moved);

            return BookingResponseDTO::fromEntity($moved);
        }

        $resource = $this->resourceRepository->find($resourceId);

        if (! $resourceId->equals($booking->resourceId) && $resource instanceof BookableResource && ! $resource->isActive()) {
            throw BookableResourceUnavailableException::withId($dto->resourceId);
        }

        $lockedResourceId = strtolower($resource?->id->value ?? $dto->resourceId);

        $this->lock->forBooking($booking->userId, $lockedResourceId, function () use ($booking, $moved, $dto, $resourceId, $timeRange): void {
            // A booking keeping its start may be lengthened or change room while under way
            if ($moved->startsAtAnotherTimeThan($booking) && $this->hasStarted($moved)) {
                throw BookingAlreadyStartedException::forSlot($dto->date, $dto->startTime);
            }

            $this->assertFitsSchedule($resourceId, $dto->date, $timeRange);

            if ($this->bookingRepository->hasOverlappingBooking($resourceId, $dto->date, $timeRange, $booking->id)) {
                throw SlotUnavailableException::forTimeRange($dto->date, $dto->startTime, $dto->endTime);
            }

            $this->bookingRepository->save($moved);
        });

        // Once, after the lock is released; the event itself waits for any open transaction
        if ($moved->takesPlaceElsewhereOrAtAnotherTimeThan($booking)) {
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
        $timeRange = new TimeRange($dto->startTime, $dto->endTime);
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

        $this->lock->forBooking($dto->userId, $lockedResourceId, function () use ($booking, $dto, $date, $resourceId, $timeRange, $applySettingsRules): void {
            // Whoever asks, a slot that has already started cannot be booked
            if ($this->hasStarted($booking)) {
                throw BookingAlreadyStartedException::forSlot($date, $dto->startTime);
            }

            // The rules of the settings share the space among members booking on the website,
            // administrators included; staff booking in the panel make the exception on purpose
            if ($applySettingsRules) {
                $this->rules->assertCanBook($dto->userId, $date, $dto->startTime);
            }

            $this->assertFitsSchedule($resourceId, $date, $timeRange);

            if (! $this->slotAvailabilityService->isSlotAvailable($dto->resourceId, $date, $timeRange)) {
                throw SlotUnavailableException::forTimeRange($date, $dto->startTime, $dto->endTime);
            }

            $this->bookingRepository->save($booking);
        });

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
        $booking = $this->bookingRepository->findOrFail(BookingId::fromString($bookingId));
        $booking->confirm();
        $this->bookingRepository->save($booking);

        BookingConfirmed::dispatch($booking->id->value, $booking->userId);

        return BookingResponseDTO::fromEntity($booking);
    }

    public function cancelBooking(CancelBookingDTO $dto): BookingResponseDTO
    {
        $booking = $this->bookingRepository->findOrFail(BookingId::fromString($dto->bookingId));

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

        $wasConfirmed = $booking->status === BookingStatus::Confirmed;
        $cancelled = $this->cancel($booking, $dto->reason);

        // The reason is never sent. Who cancels another person's booking from the website holds
        // `bookings.cancel_any`; the panel's cancellation is counted by the panel's own events
        $this->usage->record(VenueBookingsUsageEvents::BOOKING_CANCELLED, [
            'by' => $dto->userId === $booking->userId ? 'owner' : 'staff',
            'was_confirmed' => $wasConfirmed,
        ]);

        return $cancelled;
    }

    public function cancelBookingAsStaff(CancelBookingDTO $dto): BookingResponseDTO
    {
        $booking = $this->bookingRepository->findOrFail(BookingId::fromString($dto->bookingId));

        return $this->cancel($booking, $dto->reason);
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

    private function cancel(Booking $booking, ?string $reason): BookingResponseDTO
    {
        $wasConfirmed = $booking->status === BookingStatus::Confirmed;
        $booking->cancel($reason);
        $this->bookingRepository->save($booking);

        BookingCancelled::dispatch(
            $booking->id->value,
            $booking->userId,
            $reason,
            $wasConfirmed,
        );

        return BookingResponseDTO::fromEntity($booking);
    }

    public function rejectBooking(string $bookingId, ?string $reason = null): BookingResponseDTO
    {
        $booking = $this->bookingRepository->findOrFail(BookingId::fromString($bookingId));
        $booking->reject($reason);
        $this->bookingRepository->save($booking);

        BookingRejected::dispatch($booking->id->value, $booking->userId, $reason);

        return BookingResponseDTO::fromEntity($booking);
    }

    public function markCompleted(string $bookingId): BookingResponseDTO
    {
        $booking = $this->bookingRepository->findOrFail(BookingId::fromString($bookingId));
        $timezone = $this->settingsReader->getDateTimeZone();
        $booking->markCompleted(CarbonImmutable::now($timezone), $timezone);
        $this->bookingRepository->save($booking);

        BookingCompleted::dispatch($booking->id->value, $booking->userId);

        return BookingResponseDTO::fromEntity($booking);
    }

    public function markNoShow(string $bookingId): BookingResponseDTO
    {
        $booking = $this->bookingRepository->findOrFail(BookingId::fromString($bookingId));
        $timezone = $this->settingsReader->getDateTimeZone();
        $booking->markNoShow(CarbonImmutable::now($timezone), $timezone);
        $this->bookingRepository->save($booking);

        BookingNoShow::dispatch($booking->id->value, $booking->userId);

        return BookingResponseDTO::fromEntity($booking);
    }

    public function expireBooking(string $bookingId): BookingResponseDTO
    {
        $booking = $this->bookingRepository->findOrFail(BookingId::fromString($bookingId));
        $timezone = $this->settingsReader->getDateTimeZone();
        $booking->expire(CarbonImmutable::now($timezone), $timezone);
        $this->bookingRepository->save($booking);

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
     * Whether the booking has started now, read in the venue timezone.
     */
    private function hasStarted(Booking $booking): bool
    {
        $timezone = $this->settingsReader->getDateTimeZone();

        return $booking->hasStarted(CarbonImmutable::now($timezone), $timezone);
    }
}
