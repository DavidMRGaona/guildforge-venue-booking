<?php

declare(strict_types=1);

namespace Modules\VenueBookings\Tests\Integration\Mail;

use App\Application\Mail\Contracts\MailSubjectTitleSourceInterface;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Modules\VenueBookings\Domain\Enums\BookingStatus;
use Modules\VenueBookings\Infrastructure\Mail\BookingMailSubjectTitleSource;
use Modules\VenueBookings\Tests\Support\MakesBookings;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Authorization\CreatesUsersWithPermissions;
use Tests\Support\Mail\MailSubjectTitleSourceTestCase;

/**
 * What a muted booking is called now (core#1229): the contract's checks, and who reads it.
 */
final class BookingMailSubjectTitleSourceTest extends MailSubjectTitleSourceTestCase
{
    use CreatesUsersWithPermissions;
    use MakesBookings;

    protected ?string $moduleName = 'venue-bookings';

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpRoom();
    }

    protected function mailSubjectTitleSource(): MailSubjectTitleSourceInterface
    {
        return $this->app->make(BookingMailSubjectTitleSource::class);
    }

    protected function createTitledSubject(UserModel $account): string
    {
        return $this->makeBooking('pending', $account)->id;
    }

    protected function createTitledSubjectHiddenFrom(UserModel $account): string
    {
        return $this->makeBooking('pending')->id;
    }

    protected function changeSubjectTitle(string $id): string
    {
        $this->room->update(['name' => 'Sala norte']);

        return 'Sala norte, 10/11/2026';
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function statuses(): iterable
    {
        foreach (BookingStatus::cases() as $status) {
            yield $status->value => [$status->value];
        }
    }

    #[DataProvider('statuses')]
    public function test_the_person_who_booked_reads_it_whatever_its_status(string $status): void
    {
        $owner = UserModel::factory()->create();
        $booking = $this->makeBooking($status, $owner);

        $this->assertSame('Sala grande, 10/11/2026', $this->mailSubjectTitleFor($owner, $booking->id));
    }

    /** Whoever manages them is told of each new one */
    public function test_whoever_sees_or_manages_every_booking_reads_any_and_nobody_else_does(): void
    {
        $booking = $this->makeBooking('pending');

        foreach (['view_any', 'manage'] as $action) {
            $staff = $this->editorWithPermissions(['venuebookings:bookings.'.$action]);
            $this->assertSame('Sala grande, 10/11/2026', $this->mailSubjectTitleFor($staff, $booking->id));
        }

        $this->assertNull($this->mailSubjectTitleFor($this->editorWithPermissions(['venuebookings:bookings.create']), $booking->id));
    }
}
