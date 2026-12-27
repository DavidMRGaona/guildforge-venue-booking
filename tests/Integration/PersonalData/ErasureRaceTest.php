<?php

declare(strict_types=1);

namespace Modules\VenueBookings\Tests\Integration\PersonalData;

use App\Application\Proposals\Services\EventProposalRequestServiceInterface;
use App\Application\Proposals\Services\ProposalServiceInterface;
use App\Application\Services\UserServiceInterface;
use App\Domain\Proposals\Enums\ProposalStatus;
use App\Domain\Proposals\Enums\ProposalType;
use App\Domain\Proposals\Exceptions\ProposalNotFoundException;
use App\Infrastructure\Persistence\Eloquent\Models\EventModel;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Modules\VenueBookings\Application\DTOs\CreateBookingDTO;
use Modules\VenueBookings\Application\DTOs\MoveBookingDTO;
use Modules\VenueBookings\Application\Services\BookingServiceInterface;
use Modules\VenueBookings\Domain\Exceptions\AccountUnavailableException;
use Modules\VenueBookings\Infrastructure\Persistence\Eloquent\Models\BookingModel;
use Modules\VenueBookings\Infrastructure\Proposals\BookingProposalRequest;
use Modules\VenueBookings\Infrastructure\Services\BookingEditor;
use Modules\VenueBookings\Tests\Support\MakesBookings;
use Modules\VenueBookings\Tests\Support\OpensResourceEveryDay;
use PHPUnit\Framework\Attributes\RequiresEnvironmentVariable;
use Tests\Support\Authorization\CreatesUsersWithPermissions;
use Tests\Support\Modules\ModuleTestCase;

/**
 * An anonymization still running when something else writes, on two real connections (PostgreSQL
 * only: SQLite has no row locks). The other one must wait for it before reading what it saves, and
 * once it commits, find the booking emptied or the account gone.
 *
 * The rows are committed, so the second connection sees them: the database is migrated again for
 * whatever test comes next.
 */
// Skipped before anything boots: with no wrapping transaction, booting on SQLite would leave the
// in-memory database marked as migrated for the next test classes
#[RequiresEnvironmentVariable('DB_CONNECTION', 'pgsql')]
final class ErasureRaceTest extends ModuleTestCase
{
    use CreatesUsersWithPermissions;
    use MakesBookings;
    use OpensResourceEveryDay;
    use RefreshDatabase;

    private const string SECOND = 'venue_bookings_race';

    /** @var list<string> */
    protected array $connectionsToTransact = [];

    protected ?string $moduleName = 'venue-bookings';

    protected bool $autoEnableModule = true;

    private string $first;

    private UserModel $user;

    private ?UserModel $reviewer = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-11-10 12:00:00');
        $this->first = (string) config('database.default');
        config(['database.connections.'.self::SECOND => config('database.connections.'.$this->first)]);

        $this->setUpRoom();
        $this->openEveryDay($this->room->id, '10:00', '22:00');
        $this->user = UserModel::factory()->create();
    }

    protected function tearDown(): void
    {
        DB::setDefaultConnection($this->first);

        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }

        DB::purge(self::SECOND);
        RefreshDatabaseState::$migrated = false;

        parent::tearDown();
    }

    public function test_a_staff_action_waits_for_the_erasure_and_reads_the_booking_emptied(): void
    {
        $id = $this->linkedBooking('pending');
        $confirm = fn () => $this->app->make(BookingServiceInterface::class)->confirmBooking($id);
        $this->startAnonymizing();

        $this->assertWaitsFor('for update', $confirm);
        DB::commit();
        $this->onSecond($confirm);

        $this->assertEmptied($id, 'confirmed');
    }

    public function test_moving_a_booking_waits_for_the_erasure_and_reads_it_emptied(): void
    {
        $id = $this->linkedBooking('confirmed');
        $move = fn () => $this->app->make(BookingServiceInterface::class)
            ->moveBookingAsStaff(new MoveBookingDTO($id, $this->room->id, '2026-11-21', '18:00', '20:00'));
        $this->startAnonymizing();

        $this->assertWaitsFor('for update', $move);
        DB::commit();
        $this->onSecond($move);

        $this->assertEmptied($id, 'confirmed');
        $this->assertSame('2026-11-21', BookingModel::query()->findOrFail($id)->date->format('Y-m-d'));
    }

    public function test_the_edit_page_waits_for_the_erasure_before_reading_the_booking(): void
    {
        $id = $this->linkedBooking('confirmed');
        $this->startAnonymizing();
        // Read by the page's request while the erasure has not committed yet
        $open = $this->onSecond(static fn (): BookingModel => BookingModel::query()->findOrFail($id));
        $save = fn () => $this->app->make(BookingEditor::class)->save($open, ['admin_notes' => 'Llamar a Ana']);

        $this->assertWaitsFor('for update', $save);
        DB::commit();
        $this->onSecond($save);

        $this->assertEmptied($id, 'confirmed');
    }

    public function test_booking_waits_for_the_erasure_and_is_then_refused(): void
    {
        $book = fn () => $this->app->make(BookingServiceInterface::class)
            ->createBooking(new CreateBookingDTO($this->room->id, $this->user->id, '2026-11-20', '18:00', '20:00'));
        $this->startAnonymizing();

        $this->assertWaitsFor('for no key update', $book);
        DB::commit();

        try {
            $this->onSecond($book);
            $this->fail('The booking should have been refused');
        } catch (AccountUnavailableException) {
            $this->assertSame(0, BookingModel::query()->count());
        }
    }

    public function test_handing_a_booking_over_waits_for_the_erasure_and_is_then_refused(): void
    {
        $booking = $this->makeBooking('confirmed', UserModel::factory()->create(), '2026-11-20');
        $hand = fn () => $this->app->make(BookingEditor::class)->save($booking, ['user_id' => $this->user->id]);
        $this->startAnonymizing();

        $this->assertWaitsFor('for no key update', $hand);
        DB::commit();

        $this->expectException(AccountUnavailableException::class);
        $this->onSecond($hand);
    }

    /** As an erasure takes them, so neither waits for the other half way (venue-booking#218) */
    public function test_moving_a_booking_and_handing_it_over_holds_the_account_first(): void
    {
        $booking = $this->makeBooking('confirmed', UserModel::factory()->create(), '2026-11-20');
        $held = [];
        DB::listen(static function (QueryExecuted $query) use (&$held): void {
            if (preg_match('/from "(users|venuebookings_\w+|\w*bookings)".* for (?:no key )?update/', $query->sql, $match) === 1) {
                $held[] = $match[1];
            }
        });

        $this->app->make(BookingServiceInterface::class)
            ->moveBookingAsStaff(new MoveBookingDTO($booking->id, $this->room->id, '2026-11-21', '18:00', '20:00', handedTo: $this->user->id));

        $this->assertSame(['users', $booking->getTable()], $held);
    }

    public function test_approving_a_proposal_waits_for_the_erasure_and_no_longer_finds_it(): void
    {
        $event = $this->proposalAskingForTheRoom();
        $reviewer = $this->reviewer();
        $approve = fn () => $this->app->make(ProposalServiceInterface::class)->approve($reviewer->id, ProposalType::Event, $event->id);
        $this->startAnonymizing();

        $this->assertWaitsFor('for no key update', $approve);
        DB::commit();

        try {
            $this->onSecond($approve);
            $this->fail('The proposal should be gone');
        } catch (ProposalNotFoundException) {
            $this->assertSame(0, BookingModel::query()->where('resource_id', $this->room->id)->count());
        }
    }

    /**
     * The core holds the author's account while it approves (core#1197), so the erasure waits before
     * it reads anything and no note written meanwhile outlives the account.
     */
    public function test_the_erasure_waits_for_an_approval_and_then_empties_its_booking(): void
    {
        $event = $this->proposalAskingForTheRoom();
        $reviewer = $this->reviewer();
        $erase = fn () => $this->app->make(UserServiceInterface::class)->anonymize($this->user->id);
        DB::beginTransaction();
        $this->app->make(ProposalServiceInterface::class)->approve($reviewer->id, ProposalType::Event, $event->id);
        $this->assertSame('Llamar a Ana', BookingModel::query()->where('event_id', $event->id)->sole()->admin_notes);

        $this->assertWaitsFor('for no key update', $erase);
        DB::commit();
        $this->onSecond($erase);

        // Emptied, and still the event's: it goes on without its author
        $booking = BookingModel::query()->where('event_id', $event->id)->sole();
        $this->assertNull($booking->admin_notes);
        $this->assertSame('confirmed', $booking->status->value);
    }

    private function proposalAskingForTheRoom(): EventModel
    {
        $event = EventModel::factory()->proposal(ProposalStatus::PendingReview, $this->user)->create([
            'start_date' => CarbonImmutable::parse('2026-11-20 18:00', self::VENUE_TIMEZONE),
            'end_date' => CarbonImmutable::parse('2026-11-20 20:00', self::VENUE_TIMEZONE),
        ]);
        $this->app->make(EventProposalRequestServiceInterface::class)->saveRequested($event->id, [
            BookingProposalRequest::KEY => ['wanted' => '1', 'values' => ['resource' => $this->room->id, 'note' => 'Llamar a Ana']],
        ]);

        return $event;
    }

    private function reviewer(): UserModel
    {
        return $this->reviewer ??= $this->editorWithPermissions(['events.view_any', 'events.update', 'events.review']);
    }

    /** Linked to a game table, so the erasure does not cancel it */
    private function linkedBooking(string $status): string
    {
        $booking = $this->makeBooking($status, $this->user, '2026-11-20');
        $booking->update([
            'game_table_id' => '0199f0c0-0000-7000-8000-000000000001',
            'field_values' => [['field_key' => 'contact_phone', 'field_label' => 'Teléfono', 'value' => '600123456', 'visibility' => 'public']],
            'admin_notes' => 'Llamar a Ana',
        ]);

        return $booking->id;
    }

    private function assertEmptied(string $id, string $status): void
    {
        $row = BookingModel::query()->findOrFail($id);
        $this->assertNull($row->field_values);
        $this->assertNull($row->admin_notes);
        $this->assertSame($status, $row->status->value);
    }

    /** The whole anonymization, left uncommitted: its row locks stay held */
    private function startAnonymizing(): void
    {
        DB::beginTransaction();
        $this->app->make(UserServiceInterface::class)->anonymize($this->user->id);
    }

    /**
     * The attempt gives up after a short timeout, which proves it waited, and it gave up on the
     * query that takes the lock, so nothing it saves was read before holding it.
     *
     * @param  Closure(): mixed  $attempt
     */
    private function assertWaitsFor(string $lock, Closure $attempt): void
    {
        try {
            $this->onSecond($attempt);
            $this->fail('It did not wait');
        } catch (QueryException $exception) {
            $this->assertSame('55P03', $exception->getCode(), 'Expected a lock timeout');
            $this->assertStringContainsString($lock, $exception->getSql());
        }
    }

    /**
     * @template TResult
     *
     * @param  Closure(): TResult  $work
     * @return TResult
     */
    private function onSecond(Closure $work): mixed
    {
        DB::setDefaultConnection(self::SECOND);

        try {
            DB::statement("SET lock_timeout = '300ms'");

            return $work();
        } finally {
            DB::setDefaultConnection($this->first);
        }
    }
}
