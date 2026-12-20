<?php

declare(strict_types=1);

namespace Modules\VenueBookings\Tests\Feature\Notifications;

use App\Application\Mail\Content\Contracts\EditableMailInterface;
use App\Application\Mail\Content\Services\EditableMailRegistryInterface;
use App\Application\Mail\Content\Services\MailContentStoreInterface;
use App\Domain\Mail\Content\MailButton;
use App\Domain\Mail\Content\MailContentDocument;
use Carbon\CarbonImmutable;
use Illuminate\Mail\Markdown;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Messages\MailMessage;
use InvalidArgumentException;
use Modules\VenueBookings\Notifications\BookingCancelledNotification;
use Modules\VenueBookings\Notifications\BookingConfirmedNotification;
use Modules\VenueBookings\Notifications\BookingMovedNotification;
use Modules\VenueBookings\Notifications\BookingReceivedNotification;
use Modules\VenueBookings\Notifications\BookingRejectedNotification;
use Modules\VenueBookings\Notifications\BookingReminderNotification;
use Modules\VenueBookings\Notifications\EditableMails\BookingCancelledEditableMail;
use Modules\VenueBookings\Notifications\EditableMails\BookingConfirmedEditableMail;
use Modules\VenueBookings\Notifications\EditableMails\BookingMovedEditableMail;
use Modules\VenueBookings\Notifications\EditableMails\BookingReceivedEditableMail;
use Modules\VenueBookings\Notifications\EditableMails\BookingRejectedEditableMail;
use Modules\VenueBookings\Notifications\EditableMails\BookingReminderEditableMail;
use Modules\VenueBookings\Tests\Support\ReadsMailMarkdown;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Modules\ModuleTestCase;

/**
 * The mails whoever booked receives, editable from the panel (venue-bookings#182): the lines with
 * the booking's data stay, and a mail nobody customized says exactly what it said before.
 */
final class BookingEditableMailsTest extends ModuleTestCase
{
    use ReadsMailMarkdown;

    protected ?string $moduleName = 'venue-bookings';

    protected bool $autoEnableModule = true;

    private const string BOOKING_ID = '0193a7c4-5f1e-7a3b-9c2d-1e2f3a4b5c6d';

    private const string NAME = 'John';

    private const string RESOURCE = 'Sala grande';

    private const string DATE = '2026-03-16';

    protected function setUp(): void
    {
        parent::setUp();

        app()->setLocale('es');
    }

    /**
     * @return array<string, array{class-string<EditableMailInterface>, string, bool}>
     */
    public static function mails(): array
    {
        return [
            'received' => [BookingReceivedEditableMail::class, 'venue-bookings.booking_received', true],
            'confirmed' => [BookingConfirmedEditableMail::class, 'venue-bookings.booking_confirmed', true],
            'moved' => [BookingMovedEditableMail::class, 'venue-bookings.booking_moved', true],
            'reminder' => [BookingReminderEditableMail::class, 'venue-bookings.booking_reminder', true],
            'rejected' => [BookingRejectedEditableMail::class, 'venue-bookings.booking_rejected', false],
            'cancelled' => [BookingCancelledEditableMail::class, 'venue-bookings.booking_cancelled', false],
        ];
    }

    /**
     * @param  class-string<EditableMailInterface>  $class
     */
    #[DataProvider('mails')]
    public function test_registered_with_the_module_and_its_slots(string $class, string $key, bool $buttons): void
    {
        $registration = $this->app->make(EditableMailRegistryInterface::class)->find($key);

        $this->assertSame($class, $registration?->class);
        $this->assertSame('venue-bookings', $registration->module);

        $slots = $this->app->make($class)->slots();
        $this->assertTrue($slots->subject);
        $this->assertTrue($slots->body);
        $this->assertTrue($slots->signOff);
        $this->assertSame($buttons, $slots->mainButton);
        $this->assertSame($buttons, $slots->extraButtons);
    }

    public function test_the_mail_to_managers_is_not_editable(): void
    {
        $keys = array_map(
            static fn ($registration): string => $registration->key,
            $this->app->make(EditableMailRegistryInterface::class)->all(),
        );

        $this->assertSame([], array_values(array_filter($keys, static fn (string $key): bool => str_contains($key, 'booking_created'))));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function unchangedMails(): array
    {
        return [
            'received' => ['received'],
            'confirmed' => ['confirmed'],
            'moved' => ['moved'],
            'reminder' => ['reminder'],
            'rejected with a reason' => ['rejected'],
            'rejected without a reason' => ['rejected-no-reason'],
            'cancelled with a reason' => ['cancelled'],
            'cancelled without a reason' => ['cancelled-no-reason'],
        ];
    }

    #[DataProvider('unchangedMails')]
    public function test_not_customized_mail_is_unchanged(string $mail): void
    {
        [$notification, $before] = $this->sentAndBefore($mail);

        $sent = $notification->toMail(new AnonymousNotifiable);

        $this->assertSame($before->subject, $sent->subject);
        $this->assertSame((string) $before->render(), (string) $sent->render());
        $this->assertSame($this->text($before), $this->text($sent));
    }

    public function test_customized_subject_body_buttons_and_sign_off_keep_the_data_lines(): void
    {
        $this->save(BookingConfirmedEditableMail::class, new MailContentDocument(
            subject: 'Todo listo, {{name}}: {{resource}} el {{date}}',
            body: '<p>Recoge las llaves en <a href="https://example.test/llaves">conserjería</a> antes de las <span data-type="mergeTag" data-id="start_time"></span>.</p>',
            signOff: 'Deja el local como lo encontraste',
            mainButton: new MailButton('Normas del local', 'https://example.test/normas'),
            extraButtons: [new MailButton('Ver mis reservas', '{{bookings_url}}')],
            fingerprint: '',
        ));

        $mail = $this->confirmed()->toMail(new AnonymousNotifiable);
        $html = (string) $mail->render();
        $text = $this->text($mail);

        $this->assertSame('Todo listo, John: Sala grande el 16/03/2026', $mail->subject);
        $this->assertStringContainsString('antes de las 10:00.', $html);
        $this->assertStringNotContainsString(__('venue-bookings::messages.emails.booking_confirmed.intro'), $html);
        $this->assertStringContainsString('¡Hola, John!', $html);
        $this->assertSame(['**Espacio:** Sala grande', '**Fecha:** 16/03/2026', '**Horario:** 10:00 - 12:00'], array_slice($this->markdownLines($mail), 1));
        $this->assertStringContainsString('href="https://example.test/normas"', $html);
        $this->assertStringContainsString(url('/reservas/mis-reservas'), $html);
        $this->assertStringContainsString('Deja el local como lo encontraste', $html);
        $this->assertStringContainsString('conserjería (https://example.test/llaves)', $text);
    }

    public function test_values_are_never_html_or_markdown(): void
    {
        $this->save(BookingReceivedEditableMail::class, new MailContentDocument(
            subject: null,
            body: '<p>Espacio: <span data-type="mergeTag" data-id="resource"></span></p>',
            signOff: null,
            mainButton: null,
            extraButtons: [],
            fingerprint: '',
        ));

        $mail = (new BookingReceivedNotification(self::BOOKING_ID, self::NAME, '<b>Sala</b> *uno*', self::DATE, '10:00', '12:00'))
            ->toMail(new AnonymousNotifiable);

        $html = (string) $mail->render();
        $this->assertStringContainsString('Espacio: &lt;b&gt;Sala&lt;/b&gt; *uno*', $html);
        $this->assertStringContainsString('Espacio: <b>Sala</b> *uno*', $this->text($mail));
    }

    public function test_only_text_mails_keep_their_button_and_reason(): void
    {
        $this->save(BookingRejectedEditableMail::class, new MailContentDocument(
            subject: 'No ha podido ser, {{name}}',
            body: '<p>Escríbenos y buscamos otro día. <span data-type="mergeTag" data-id="reason"></span></p>',
            signOff: 'Gracias por tu paciencia',
            mainButton: null,
            extraButtons: [],
            fingerprint: '',
        ));

        $mail = (new BookingRejectedNotification(self::BOOKING_ID, self::NAME, self::RESOURCE, self::DATE, '10:00', '12:00', 'El local está cerrado'))
            ->toMail(new AnonymousNotifiable);
        $html = (string) $mail->render();

        $this->assertSame('No ha podido ser, John', $mail->subject);
        $this->assertStringContainsString('Escríbenos y buscamos otro día. El local está cerrado', $html);
        $this->assertSame('**Motivo:** El local está cerrado', $this->markdownLines($mail)[4]);
        $this->assertSame(__('venue-bookings::messages.emails.booking_rejected.view_bookings'), $mail->actionText);
        $this->assertSame(url('/reservas/mis-reservas'), $mail->actionUrl);
        $this->assertStringContainsString('Gracias por tu paciencia', $html);
    }

    public function test_a_rejection_without_reason_fills_its_marker_with_nothing(): void
    {
        $this->save(BookingCancelledEditableMail::class, new MailContentDocument(
            subject: null,
            body: '<p>Motivo:[<span data-type="mergeTag" data-id="reason"></span>]</p>',
            signOff: null,
            mainButton: null,
            extraButtons: [],
            fingerprint: '',
        ));

        $html = (string) (new BookingCancelledNotification(self::BOOKING_ID, self::NAME, self::RESOURCE, self::DATE, '10:00', '12:00'))
            ->toMail(new AnonymousNotifiable)->render();

        $this->assertStringContainsString('Motivo:[]', $html);
    }

    public function test_the_moved_mail_names_what_the_booking_was(): void
    {
        $this->save(BookingMovedEditableMail::class, new MailContentDocument(
            subject: null,
            body: '<p>Antes: <span data-type="mergeTag" data-id="previous_resource"></span>, <span data-type="mergeTag" data-id="previous_date"></span>, <span data-type="mergeTag" data-id="previous_start_time"></span>-<span data-type="mergeTag" data-id="previous_end_time"></span>.</p>',
            signOff: null,
            mainButton: null,
            extraButtons: [],
            fingerprint: '',
        ));

        $mail = $this->moved()->toMail(new AnonymousNotifiable);

        $this->assertStringContainsString('Antes: Sala pequeña, 15/03/2026, 18:00-20:00.', (string) $mail->render());
        $this->assertSame('**Antes:** Sala pequeña, 15/03/2026, 18:00 - 20:00', $this->markdownLines($mail)[4]);
    }

    /**
     * @param  class-string<EditableMailInterface>  $class
     */
    #[DataProvider('mails')]
    public function test_preview_uses_sample_data_and_unsaved_content(string $class, string $key, bool $buttons): void
    {
        $mail = $this->app->make($class);

        $original = (string) $mail->preview(null, null)->render();
        $changed = $mail->preview(new MailContentDocument('Asunto sin guardar de {{name}}', null, null, null, [], ''), null);

        $this->assertStringContainsString(__('venue-bookings::messages.emails.editable.sample.name'), $original);
        $this->assertStringContainsString(__('venue-bookings::messages.emails.editable.sample.resource'), $original);
        $this->assertSame('Asunto sin guardar de '.__('venue-bookings::messages.emails.editable.sample.name'), $changed->subject);
        $this->assertNull($this->app->make(MailContentStoreInterface::class)->find($key));
    }

    public function test_the_sample_booking_is_a_week_from_today_in_the_venue_s_time_zone(): void
    {
        config()->set('modules.settings.venue-bookings.timezone', 'Pacific/Kiritimati');
        // Already 2 March at the venue (UTC+14), still 1 March in Europe
        $this->travelTo(CarbonImmutable::create(2026, 3, 1, 12, 0, 0, 'UTC'));

        $mail = $this->app->make(BookingMovedEditableMail::class)->preview(null, null);

        $this->assertContains('**Fecha:** 09/03/2026', $this->markdownLines($mail));
        $this->assertContains('**Antes:** '.__('venue-bookings::messages.emails.editable.sample.previous_resource').', 08/03/2026, 17:00 - 20:00', $this->markdownLines($mail));
    }

    /**
     * @param  class-string<EditableMailInterface>  $class
     */
    #[DataProvider('mails')]
    public function test_defaults_are_the_mail_s_own_text(string $class, string $key, bool $buttons): void
    {
        $mail = $this->app->make($class);
        $prefix = 'venue-bookings::messages.emails.'.substr($key, strlen('venue-bookings.'));

        $this->assertSame(__($prefix.'.subject', ['resource' => '{{resource}}', 'date' => '{{date}}']), $mail->defaultSubject());
        $this->assertSame('<p>'.e(__($prefix.'.intro')).'</p>', $mail->defaultBody());
        $this->assertSame('', $mail->defaultSignOff());
        $this->assertSame($buttons ? __($prefix.'.view_bookings') : null, $mail->defaultMainButton()?->label);
        $this->assertSame($buttons ? '{{bookings_url}}' : null, $mail->defaultMainButton()?->url);
        $this->assertSame([], $mail->variants());
    }

    /**
     * @param  class-string<EditableMailInterface>  $class
     */
    #[DataProvider('mails')]
    public function test_placeholders_name_what_the_mail_knows(string $class, string $key, bool $buttons): void
    {
        $placeholders = [];
        foreach ($this->app->make($class)->placeholders() as $placeholder) {
            $placeholders[$placeholder->name] = $placeholder;
        }

        $expected = ['name', 'site', 'resource', 'date', 'start_time', 'end_time', 'bookings_url'];
        $expected = match ($key) {
            'venue-bookings.booking_moved' => [...$expected, 'previous_resource', 'previous_date', 'previous_start_time', 'previous_end_time'],
            'venue-bookings.booking_rejected', 'venue-bookings.booking_cancelled' => [...$expected, 'reason'],
            default => $expected,
        };

        $this->assertSame($expected, array_keys($placeholders));
        $this->assertTrue($placeholders['bookings_url']->isLink);
        $mayBeEmpty = array_keys(array_filter($placeholders, static fn ($placeholder): bool => $placeholder->mayBeEmpty));
        $this->assertSame(isset($placeholders['reason']) ? ['reason'] : [], $mayBeEmpty);
    }

    /**
     * The notification as sent now and the mail as it was written before it became editable.
     *
     * @return array{BookingReceivedNotification|BookingConfirmedNotification|BookingMovedNotification|BookingReminderNotification|BookingRejectedNotification|BookingCancelledNotification, MailMessage}
     */
    private function sentAndBefore(string $mail): array
    {
        $date = '16/03/2026';
        $url = url('/reservas/mis-reservas');
        $data = static fn (string $key, MailMessage $message, string $time = '10:00 - 12:00'): MailMessage => $message
            ->line('**'.__("{$key}.resource").':** '.self::RESOURCE)
            ->line('**'.__("{$key}.date").':** '.$date)
            ->line('**'.__("{$key}.time").':** '.$time);
        $start = static fn (string $key): MailMessage => (new MailMessage)
            ->subject(__("{$key}.subject", ['resource' => self::RESOURCE, 'date' => $date]))
            ->greeting(__("{$key}.greeting", ['name' => self::NAME]))
            ->line(__("{$key}.intro"));

        $plain = static fn (string $type): MailMessage => $data(
            "venue-bookings::messages.emails.booking_{$type}",
            $start("venue-bookings::messages.emails.booking_{$type}"),
        )->action(__("venue-bookings::messages.emails.booking_{$type}.view_bookings"), $url);
        $withReason = static function (string $type, ?string $reason) use ($start, $data, $url): MailMessage {
            $key = "venue-bookings::messages.emails.booking_{$type}";
            $before = $data($key, $start($key));
            if ($reason !== null) {
                $before->line('**'.__("{$key}.reason").':** '.$reason);
            }

            return $before->action(__("{$key}.view_bookings"), $url);
        };
        $rejected = static fn (?string $reason): BookingRejectedNotification => new BookingRejectedNotification(
            self::BOOKING_ID, self::NAME, self::RESOURCE, self::DATE, '10:00', '12:00', $reason,
        );
        $cancelled = static fn (?string $reason): BookingCancelledNotification => new BookingCancelledNotification(
            self::BOOKING_ID, self::NAME, self::RESOURCE, self::DATE, '10:00', '12:00', $reason,
        );

        return match ($mail) {
            'received' => [
                new BookingReceivedNotification(self::BOOKING_ID, self::NAME, self::RESOURCE, self::DATE, '10:00', '12:00'),
                $plain('received'),
            ],
            'confirmed' => [$this->confirmed(), $plain('confirmed')],
            'reminder' => [
                new BookingReminderNotification(self::BOOKING_ID, self::NAME, self::RESOURCE, self::DATE, '10:00', '12:00'),
                $plain('reminder'),
            ],
            'rejected' => [$rejected('El local está cerrado'), $withReason('rejected', 'El local está cerrado')],
            'rejected-no-reason' => [$rejected(null), $withReason('rejected', null)],
            'cancelled' => [$cancelled('Avería en la calefacción'), $withReason('cancelled', 'Avería en la calefacción')],
            'cancelled-no-reason' => [$cancelled(null), $withReason('cancelled', null)],
            'moved' => [
                $this->moved(),
                $data('venue-bookings::messages.emails.booking_moved', $start('venue-bookings::messages.emails.booking_moved'))
                    ->line('**'.__('venue-bookings::messages.emails.booking_moved.before').':** Sala pequeña, 15/03/2026, 18:00 - 20:00')
                    ->action(__('venue-bookings::messages.emails.booking_moved.view_bookings'), $url),
            ],
            default => throw new InvalidArgumentException("Unknown mail {$mail}"),
        };
    }

    private function confirmed(): BookingConfirmedNotification
    {
        return new BookingConfirmedNotification(self::BOOKING_ID, self::NAME, self::RESOURCE, self::DATE, '10:00', '12:00');
    }

    private function moved(): BookingMovedNotification
    {
        return new BookingMovedNotification(
            self::BOOKING_ID, self::NAME, self::RESOURCE, self::DATE, '10:00:00', '12:00:00',
            'Sala pequeña', '2026-03-15', '18:00:00', '20:00:00',
        );
    }

    /**
     * @param  class-string<EditableMailInterface>  $class
     */
    private function save(string $class, MailContentDocument $document): void
    {
        $this->app->make(MailContentStoreInterface::class)->save($this->app->make($class)->key(), $document);
    }

    private function text(MailMessage $mail): string
    {
        return (string) $this->app->make(Markdown::class)->renderText((string) $mail->markdown, $mail->data());
    }
}
