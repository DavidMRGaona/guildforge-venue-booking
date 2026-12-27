<?php

declare(strict_types=1);

namespace Modules\VenueBookings\Application\Services;

use Modules\VenueBookings\Application\DTOs\CancelBookingDTO;
use Modules\VenueBookings\Application\DTOs\CreateBookingDTO;
use Modules\VenueBookings\Application\DTOs\MoveBookingDTO;
use Modules\VenueBookings\Application\DTOs\Response\BookingResponseDTO;
use Modules\VenueBookings\Domain\Exceptions\AccountUnavailableException;
use Modules\VenueBookings\Domain\Exceptions\BookableResourceUnavailableException;
use Modules\VenueBookings\Domain\Exceptions\BookingAlreadyStartedException;
use Modules\VenueBookings\Domain\Exceptions\BookingCancellationNotAllowedException;
use Modules\VenueBookings\Domain\Exceptions\BookingLimitExceededException;
use Modules\VenueBookings\Domain\Exceptions\BookingNotEndedException;
use Modules\VenueBookings\Domain\Exceptions\BookingNotFoundException;
use Modules\VenueBookings\Domain\Exceptions\BookingNotStartedException;
use Modules\VenueBookings\Domain\Exceptions\MaximumSlotsExceededException;
use Modules\VenueBookings\Domain\Exceptions\MinimumSlotsNotMetException;
use Modules\VenueBookings\Domain\Exceptions\SlotOutsideScheduleException;
use Modules\VenueBookings\Domain\Exceptions\SlotUnavailableException;
use Modules\VenueBookings\Domain\Exceptions\TooFarToBookException;
use Modules\VenueBookings\Domain\Exceptions\TooSoonToBookException;

interface BookingServiceInterface
{
    /**
     * Create a booking from the website. The DTO's date is the day whose slots the range was
     * picked from; a range starting past that day's midnight is stored on the next day, the
     * day it takes place. Refused for any caller, administrators included, once the slot has
     * started (venue timezone), when a settings rule forbids it (active bookings per user,
     * minimum advance, days ahead), when the range is not made of the resource's slots for
     * that day or spans fewer or more consecutive slots than allowed, or when it overlaps
     * an active booking. Nobody books for an account that was deactivated or anonymized.
     *
     * @throws AccountUnavailableException
     * @throws BookingAlreadyStartedException
     * @throws BookingLimitExceededException
     * @throws TooSoonToBookException
     * @throws TooFarToBookException
     * @throws SlotOutsideScheduleException
     * @throws MinimumSlotsNotMetException
     * @throws MaximumSlotsExceededException
     * @throws SlotUnavailableException
     */
    public function createBooking(CreateBookingDTO $dto): BookingResponseDTO;

    /**
     * Create a booking from the admin panel, which authorizes the caller. The DTO's date is the
     * day the booking starts on. The same checks as
     * createBooking() except the settings rules (active bookings per user, minimum advance,
     * days ahead): the staff make the exception on purpose. $adminNotes are their notes.
     *
     * @throws AccountUnavailableException
     * @throws BookableResourceUnavailableException
     * @throws BookingAlreadyStartedException
     * @throws SlotOutsideScheduleException
     * @throws MinimumSlotsNotMetException
     * @throws MaximumSlotsExceededException
     * @throws SlotUnavailableException
     */
    public function createBookingAsStaff(CreateBookingDTO $dto, ?string $adminNotes = null): BookingResponseDTO;

    /**
     * Create the booking an approved event proposal asked for, while the approval runs (its
     * transaction is still open). The same checks as createBookingAsStaff(); the booking is
     * confirmed even when the settings ask to approve bookings, and keeps $adminNotes. Its
     * notices go out once the approval commits, and never when it rolls back. Refused only when
     * the author's account is anonymized: a deactivated one still has its event approved.
     *
     * @throws AccountUnavailableException
     * @throws BookableResourceUnavailableException
     * @throws BookingAlreadyStartedException
     * @throws SlotOutsideScheduleException
     * @throws MinimumSlotsNotMetException
     * @throws MaximumSlotsExceededException
     * @throws SlotUnavailableException
     */
    public function createBookingForApprovedEvent(CreateBookingDTO $dto, ?string $adminNotes = null): BookingResponseDTO;

    /**
     * Move a booking to another resource, date or time range from the admin panel, which
     * authorizes the caller. A finished booking is moved without the space's checks, but the
     * times of a completed one only change to others that have ended, and those of a no-show to
     * others that have started (venue timezone). An active one is refused onto an inactive
     * resource, when its start changes to a moment already past, when the range does not fit the
     * resource's slots, or when it overlaps another active booking; the settings rules do not apply.
     * Inside the caller's transaction the slot stays locked until it ends, and nobody is told before.
     *
     * @throws BookingNotFoundException
     * @throws AccountUnavailableException
     * @throws BookableResourceUnavailableException
     * @throws BookingAlreadyStartedException
     * @throws SlotOutsideScheduleException
     * @throws MinimumSlotsNotMetException
     * @throws MaximumSlotsExceededException
     * @throws SlotUnavailableException
     * @throws BookingNotEndedException
     * @throws BookingNotStartedException
     */
    public function moveBookingAsStaff(MoveBookingDTO $dto): BookingResponseDTO;

    public function confirmBooking(string $bookingId): BookingResponseDTO;

    /**
     * Cancel a booking on behalf of the user in the DTO, when canCancel() allows it and the
     * booking has not started yet (venue timezone). Staff use cancelBookingAsStaff(), which has no cutoff.
     *
     * @throws BookingCancellationNotAllowedException
     */
    public function cancelBooking(CancelBookingDTO $dto): BookingResponseDTO;

    /**
     * Whether the user may cancel a booking owned by $bookingOwnerId on the website:
     * their own with the cancel_own permission, anyone's with cancel_any.
     */
    public function canCancel(string $userId, string $bookingOwnerId): bool;

    /**
     * Cancel any booking from the admin panel. The panel authorizes the caller. As when rejecting
     * one, no reason is kept about an anonymized account.
     */
    public function cancelBookingAsStaff(CancelBookingDTO $dto): BookingResponseDTO;

    public function rejectBooking(string $bookingId, ?string $reason = null): BookingResponseDTO;

    /**
     * @param  MoveBookingDTO|null  $correction  where and when it really was, when the staff correct it at once
     *                                           (venue-booking#218): like that of a finished booking, without the
     *                                           space's checks nor telling anybody. It has to have ended there
     *
     * @throws BookingNotEndedException
     */
    public function markCompleted(string $bookingId, ?MoveBookingDTO $correction = null): BookingResponseDTO;

    /**
     * @param  MoveBookingDTO|null  $correction  as in markCompleted(). It has to have started there
     *
     * @throws BookingNotStartedException
     */
    public function markNoShow(string $bookingId, ?MoveBookingDTO $correction = null): BookingResponseDTO;

    /**
     * Expire a pending booking that has ended, read in the venue timezone. Nobody is mailed.
     */
    public function expireBooking(string $bookingId): BookingResponseDTO;
}
