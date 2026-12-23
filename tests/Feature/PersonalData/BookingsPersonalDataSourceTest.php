<?php

declare(strict_types=1);

namespace Modules\VenueBookings\Tests\Feature\PersonalData;

use App\Application\PersonalData\Contracts\PersonalDataSourceInterface;
use App\Application\PersonalData\DTOs\PersonalDataExportDTO;
use App\Domain\PersonalData\PersonalDataErasureOutcome;
use App\Domain\PersonalData\ValueObjects\PersonalDataSubject;
use App\Infrastructure\Persistence\Eloquent\Models\EventModel;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\VenueBookings\Domain\Enums\BookingStatus;
use Modules\VenueBookings\Infrastructure\Persistence\Eloquent\Models\BookingModel;
use Modules\VenueBookings\Infrastructure\PersonalData\BookingsPersonalDataSource;
use Modules\VenueBookings\Tests\Support\MakesBookings;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\PersonalData\PersonalDataPerson;
use Tests\Support\PersonalData\PersonalDataSourceTestCase;

/**
 * The bookings as personal data (venue-bookings#188): the booking itself, what the person wrote in
 * its form and what the staff wrote about it.
 */
final class BookingsPersonalDataSourceTest extends PersonalDataSourceTestCase
{
    use MakesBookings;

    private const string TABLE = 'venuebookings_bookings';

    protected ?string $moduleName = 'venue-bookings';

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-11-10 12:00:00');
        $this->setUpRoom();
    }

    protected function personalDataSource(): PersonalDataSourceInterface
    {
        return $this->app->make(BookingsPersonalDataSource::class);
    }

    protected function seedPersonalData(PersonalDataSubject $subject, PersonalDataPerson $person): void
    {
        $user = UserModel::query()->findOrFail($subject->userId());

        $this->makeBooking('cancelled', $user, '2026-11-01')->update([
            'field_values' => [
                $this->field('activity_name', 'Nombre de la actividad', "Cumpleaños de {$person->name()}"),
                $this->field('num_participants', 'Número de participantes', 8),
                $this->field('contact_phone', 'Teléfono de contacto', $person->phone),
                $this->field('contact_email', 'Correo', $person->email),
            ],
            'cancellation_reason' => "{$person->firstName} está de viaje",
            'admin_notes' => "Llamar a {$person->name()} al {$person->phone}",
            'cancelled_at' => now(),
        ]);
        $this->makeBooking('confirmed', $user, '2026-11-20');
    }

    protected function personalDataTables(): array
    {
        return [self::TABLE];
    }

    public function test_every_table_and_column_of_the_module_is_accounted_for(): void
    {
        $covered = [
            // This source: the booking itself, what was written in it and about it
            self::TABLE => [
                'id', 'resource_id', 'user_id', 'date', 'start_time', 'end_time', 'status', 'event_id', 'game_table_id',
                'tournament_id', 'campaign_id', 'field_values', 'cancellation_reason', 'admin_notes', 'confirmed_at',
                'cancelled_at', 'reminder_sent_at', 'created_at', 'updated_at',
            ],
            // The spaces and their opening hours, written by the association
            'venuebookings_resources' => [
                'id', 'name', 'slug', 'description', 'capacity', 'status', 'sort_order', 'field_config', 'created_at', 'updated_at',
            ],
            'venuebookings_operating_schedules' => [
                'id', 'resource_id', 'scheduling_mode', 'slot_duration_minutes', 'min_consecutive_slots',
                'max_consecutive_slots', 'day_schedules', 'created_at', 'updated_at',
            ],
        ];

        $tables = array_values(array_filter(
            array_map(static fn (array $table): string => $table['name'], DB::getSchemaBuilder()->getTables()),
            static fn (string $table): bool => str_starts_with($table, 'venuebookings_'),
        ));

        $this->assertEqualsCanonicalizing(array_keys($covered), $tables, 'A new table needs a source or a reason why it holds nothing about a person.');

        foreach ($covered as $table => $columns) {
            $this->assertEqualsCanonicalizing($columns, DB::getSchemaBuilder()->getColumnListing($table), "A new column of {$table} needs a source or a reason why it holds nothing about a person.");
        }
    }

    public function test_the_copy_holds_the_booking_and_everything_written_in_it(): void
    {
        $user = UserModel::factory()->create();
        $booking = $this->makeBooking('confirmed', $user, '2026-11-20', '18:00', '20:00');
        $booking->update([
            'field_values' => [
                $this->field('activity_name', 'Nombre de la actividad', 'Torneo de ajedrez'),
                $this->field('num_participants', 'Número de participantes', 8),
                $this->field('needs_key', '¿Necesitas llave?', true),
                // Only the administration sees this one on the site: it is still about the person
                $this->field('deposit', 'Fianza', 'Pendiente', 'admin_only'),
                $this->field('empty', 'Vacío', null),
            ],
            'admin_notes' => 'Debe la fianza',
            'confirmed_at' => '2026-11-09 10:00:00',
        ]);

        $export = $this->exportOf($user);

        $row = $export->data['bookings'][0];
        $this->assertSame($booking->id, $row['id']);
        $this->assertSame('Sala grande', $row['space']);
        $this->assertSame(['2026-11-20', '18:00', '20:00', self::VENUE_TIMEZONE], [$row['date'], $row['start_time'], $row['end_time'], $row['timezone']]);
        $this->assertSame('confirmed', $row['status']);
        $this->assertSame('Debe la fianza', $row['organisation_notes']);
        $this->assertSame([
            ['question' => 'Nombre de la actividad', 'answer' => 'Torneo de ajedrez'],
            ['question' => 'Número de participantes', 'answer' => 8],
            ['question' => '¿Necesitas llave?', 'answer' => true],
            ['question' => 'Fianza', 'answer' => 'Pendiente'],
        ], $row['answers']);

        $this->assertSame('Sala grande, 20/11/2026', $export->records[0]->title);
        $fields = $export->records[0]->fields;
        $this->assertSame('Confirmada', $fields['Estado']);
        $this->assertSame('18:00 - 20:00', $fields['Horario']);
        $this->assertSame('8', $fields['Número de participantes']);
        $this->assertSame('Sí', $fields['¿Necesitas llave?']);
        $this->assertSame('Debe la fianza', $fields['Notas de la asociación']);
        $this->assertArrayNotHasKey('Vacío', $fields);
    }

    /** Without Spanish to fall back to, as a site may be set up, an untranslated text shows its key */
    public function test_the_copy_in_english_shows_no_technical_key(): void
    {
        config()->set('app.fallback_locale', 'en');
        app('translator')->setFallback('en');
        app()->setLocale('en');
        $user = UserModel::factory()->create();

        foreach (BookingStatus::cases() as $status) {
            $this->makeBooking($status->value, $user)->update([
                'event_id' => EventModel::factory()->published()->create()->id,
                'game_table_id' => (string) Str::uuid(),
                'campaign_id' => (string) Str::uuid(),
                'tournament_id' => (string) Str::uuid(),
                'cancellation_reason' => 'Ill',
                'admin_notes' => 'Paid',
                'field_values' => [$this->field('needs_key', 'Key?', true)],
            ]);
        }

        $copy = json_encode([$this->personalDataSource()->label(), $this->personalDataSource()->describe(), $this->exportOf($user)], JSON_THROW_ON_ERROR);

        $this->assertStringNotContainsString('venue-bookings::', $copy);
        $this->assertStringContainsString('Confirmed', $copy);
    }

    public function test_repeated_and_numeric_labels_do_not_break_the_copy(): void
    {
        $user = UserModel::factory()->create();
        $this->makeBooking('confirmed', $user)->update(['field_values' => [
            $this->field('one', 'Estado', 'Nuevo'),
            $this->field('two', '2027', 'Sí'),
            $this->field('three', '', 'Suelto'),
        ]]);

        $fields = $this->exportOf($user)->records[0]->fields;

        $this->assertSame('Nuevo', $fields['Estado (2)']);
        $this->assertSame('Sí', $fields['Campo "2027"']);
        $this->assertSame('Suelto', $fields['Campo sin nombre']);
    }

    public function test_the_copy_names_the_event_only_while_it_is_published(): void
    {
        $user = UserModel::factory()->create();
        $published = EventModel::factory()->published()->create(['title' => 'Jornadas de otoño']);
        $hidden = EventModel::factory()->create(['title' => 'Sorpresa', 'is_published' => false]);
        $this->makeBooking('confirmed', $user, '2026-11-20')->update(['event_id' => $published->id]);
        $this->makeBooking('confirmed', $user, '2026-11-21')->update(['event_id' => $hidden->id]);
        $this->makeBooking('confirmed', $user, '2026-11-22')->update(['game_table_id' => (string) Str::uuid()]);

        [$first, $second, $third] = $this->exportOf($user)->records;

        $this->assertSame('Jornadas de otoño', $first->fields['Evento']);
        $this->assertSame('Evento sin publicar', $second->fields['Evento']);
        $this->assertSame('Enlazada, título no disponible', $third->fields['Mesa de juego']);
    }

    public function test_erasing_keeps_the_history_of_the_space(): void
    {
        $user = UserModel::factory()->create();
        $booking = $this->writtenBooking($user, 'completed', '2026-11-01');

        $this->assertSame(PersonalDataErasureOutcome::Anonymized, $this->erase($user));

        $row = $booking->fresh();
        $this->assertInstanceOf(BookingModel::class, $row);
        $this->assertSame([[
            'field_key' => 'num_participants',
            'field_label' => 'Número de participantes',
            'value' => 8,
            'visibility' => 'public',
        ]], $row->field_values);
        $this->assertNull($row->cancellation_reason);
        $this->assertNull($row->admin_notes);
        $this->assertSame(
            [$this->room->id, $user->id, '2026-11-01', '18:00', '20:00', 'completed'],
            [$row->resource_id, $row->user_id, $row->date->format('Y-m-d'), $row->start_time, $row->end_time, $row->status->value],
        );
    }

    /** A custom field may reuse the key of the headcount: only a number of people is kept */
    #[DataProvider('notHeadcounts')]
    public function test_only_a_number_of_people_is_kept_from_the_form(mixed $value): void
    {
        $user = UserModel::factory()->create();
        $booking = $this->makeBooking('completed', $user);
        $booking->update(['field_values' => [$this->field('num_participants', 'Número de participantes', $value)]]);

        $this->erase($user);

        $this->assertNull($booking->fresh()?->field_values);
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function notHeadcounts(): array
    {
        return ['a phone' => ['600123456'], 'a text' => ['Ana y 3 más'], 'nothing' => [null], 'a list' => [['Ana']]];
    }

    #[DataProvider('activeStatuses')]
    public function test_erasing_cancels_a_future_booking_and_frees_the_space(string $status): void
    {
        $user = UserModel::factory()->create();
        $booking = $this->writtenBooking($user, $status, '2026-11-20');

        $this->erase($user);

        $row = $booking->fresh();
        $this->assertSame('cancelled', $row?->status->value);
        $this->assertSame(now()->toDateTimeString(), $row->cancelled_at?->toDateTimeString());
        $this->assertNull($row->cancellation_reason);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function activeStatuses(): array
    {
        return ['pending' => ['pending'], 'confirmed' => ['confirmed']];
    }

    #[DataProvider('links')]
    public function test_a_future_booking_of_an_activity_stays(string $column): void
    {
        $user = UserModel::factory()->create();
        $booking = $this->writtenBooking($user, 'confirmed', '2026-11-20');
        $booking->update([$column => $column === 'event_id' ? EventModel::factory()->published()->create()->id : (string) Str::uuid()]);

        $this->erase($user);

        $row = $booking->fresh();
        $this->assertSame('confirmed', $row?->status->value);
        $this->assertNotNull($row->getAttribute($column));
        $this->assertNull($row->admin_notes);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function links(): array
    {
        return ['event' => ['event_id'], 'game table' => ['game_table_id'], 'campaign' => ['campaign_id'], 'tournament' => ['tournament_id']];
    }

    public function test_a_booking_under_way_or_over_keeps_its_status(): void
    {
        $user = UserModel::factory()->create();
        // It is 12:00 UTC, 13:00 at the venue
        $underWay = $this->makeBooking('confirmed', $user, '2026-11-10', '13:00', '15:00');
        $over = $this->makeBooking('pending', $user, '2026-11-09');
        $nextHour = $this->makeBooking('confirmed', $user, '2026-11-10', '14:00', '15:00');

        $this->erase($user);

        $this->assertSame('confirmed', $underWay->fresh()?->status->value);
        $this->assertSame('pending', $over->fresh()?->status->value);
        $this->assertSame('cancelled', $nextHour->fresh()?->status->value);
    }

    public function test_a_second_erasure_changes_no_row_at_all(): void
    {
        $user = UserModel::factory()->create();
        $this->writtenBooking($user, 'completed', '2026-11-01');
        $this->writtenBooking($user, 'confirmed', '2026-11-20');
        $this->makeBooking('confirmed', $user, '2026-11-10', '13:00', '15:00');
        $this->erase($user);
        $rows = $this->rows();

        $this->travel(1)->days();
        $this->erase($user);

        $this->assertEquals($rows, $this->rows());
    }

    public function test_an_address_with_no_account_has_no_bookings(): void
    {
        $user = UserModel::factory()->create(['email' => 'ana@example.org']);
        $this->writtenBooking($user, 'completed', '2026-11-01');
        $rows = $this->rows();
        $subject = PersonalDataSubject::forEmail('ana@example.org');

        $this->assertTrue($this->personalDataSource()->exportFor($subject)->isEmpty());
        $this->assertSame(PersonalDataErasureOutcome::Erased, $this->personalDataSource()->eraseFor($subject)->outcome);
        $this->assertEquals($rows, $this->rows());
    }

    /**
     * @return array{field_key: string, field_label: string, value: mixed, visibility: string}
     */
    private function field(string $key, string $label, mixed $value, string $visibility = 'public'): array
    {
        return ['field_key' => $key, 'field_label' => $label, 'value' => $value, 'visibility' => $visibility];
    }

    private function writtenBooking(UserModel $user, string $status, string $date): BookingModel
    {
        $booking = $this->makeBooking($status, $user, $date);
        $booking->update([
            'field_values' => [
                $this->field('activity_name', 'Nombre de la actividad', 'Cumpleaños de Ana'),
                $this->field('num_participants', 'Número de participantes', 8),
                $this->field('contact_phone', 'Teléfono de contacto', '600123456'),
            ],
            'cancellation_reason' => 'Ana está enferma',
            'admin_notes' => 'Llamar a Ana',
        ]);

        return $booking;
    }

    private function exportOf(UserModel $user): PersonalDataExportDTO
    {
        return $this->personalDataSource()->exportFor(PersonalDataSubject::forAccount($user->id));
    }

    private function erase(UserModel $user): PersonalDataErasureOutcome
    {
        return DB::transaction(fn () => $this->personalDataSource()->eraseFor(PersonalDataSubject::forAccount($user->id)))->outcome;
    }

    /**
     * @return list<object>
     */
    private function rows(): array
    {
        return array_values(DB::table(self::TABLE)->orderBy('id')->get()->all());
    }
}
