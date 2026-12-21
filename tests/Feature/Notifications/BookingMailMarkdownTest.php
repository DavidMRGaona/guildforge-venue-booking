<?php

declare(strict_types=1);

namespace Modules\VenueBookings\Tests\Feature\Notifications;

use Illuminate\Mail\Markdown;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Messages\MailMessage;
use InvalidArgumentException;
use Modules\VenueBookings\Filament\Resources\BookingResource;
use Modules\VenueBookings\Notifications\BookingCancelledNotification;
use Modules\VenueBookings\Notifications\BookingConfirmedNotification;
use Modules\VenueBookings\Notifications\BookingCreatedNotification;
use Modules\VenueBookings\Notifications\BookingMovedNotification;
use Modules\VenueBookings\Notifications\BookingReceivedNotification;
use Modules\VenueBookings\Notifications\BookingRejectedNotification;
use Modules\VenueBookings\Notifications\BookingReminderNotification;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Modules\InteractsWithModulePanel;
use Tests\Support\Modules\ModuleTestCase;

/**
 * What a person writes (an account's name, a space's name, the reason given when rejecting or
 * cancelling) is text in every booking mail (venue-bookings#184): never a link, an image or
 * emphasis, and never a backslash in the plain text part.
 */
final class BookingMailMarkdownTest extends ModuleTestCase
{
    use InteractsWithModulePanel;

    protected ?string $moduleName = 'venue-bookings';

    protected bool $autoEnableModule = true;

    private const string BOOKING_ID = '0193a7c4-5f1e-7a3b-9c2d-1e2f3a4b5c6d';

    private const string PLAIN = 'Sala 1.2 (planta baja) - Ana & Luis';

    protected function setUp(): void
    {
        parent::setUp();

        app()->setLocale('es');
        $this->registerOnAdminPanel([BookingResource::class]);
    }

    /**
     * Where a person's words go in each mail.
     *
     * @return list<string>
     */
    private static function cases(): array
    {
        return [
            'greeting', 'created-user', 'created-resource', 'received-resource', 'confirmed-resource',
            'reminder-resource', 'moved-previous-resource', 'rejected-reason', 'cancelled-reason',
        ];
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function markdownValues(): array
    {
        $values = [
            '[x](https://example.com)',
            '*uno*',
            '_dos_',
            '<script>',
            '<https://example.com>',
            '![i](https://example.com/a.png)',
            '`c`',
            'C:\\x',
        ];

        $data = [];
        foreach (self::cases() as $case) {
            foreach ($values as $value) {
                $data["{$case}: {$value}"] = [$case, $value];
            }
        }

        return $data;
    }

    /**
     * @return array<string, array{string}>
     */
    public static function places(): array
    {
        return array_combine(self::cases(), array_map(static fn (string $case): array => [$case], self::cases()));
    }

    #[DataProvider('markdownValues')]
    public function test_a_value_written_by_a_person_is_literal_text(string $case, string $value): void
    {
        $mail = $this->mail($case, $value);

        $html = (string) $mail->render();
        $text = $this->text($mail);

        $this->assertStringContainsString(e($value), $html);
        $this->assertStringNotContainsString('href="https://example.com', $html);
        foreach (['<img', '<code', '<script', '<em', '&amp;lt;', '&amp;gt;', '&amp;amp;'] as $unwanted) {
            $this->assertStringNotContainsString($unwanted, $html);
        }
        $this->assertStringContainsString($value, $text);
        $this->assertSame(substr_count($value, '\\'), substr_count($text, '\\'), 'No backslash added to the plain text');
    }

    #[DataProvider('places')]
    public function test_a_value_with_common_punctuation_reads_as_before(string $case): void
    {
        $sent = $this->mail($case, self::PLAIN);
        $before = $this->before($case, self::PLAIN);

        $this->assertSame($before->subject, $sent->subject);
        $this->assertSame((string) $before->render(), (string) $sent->render());
        $this->assertSame($this->text($before), $this->text($sent));
    }

    public function test_a_reason_on_several_lines_stays_one_line_as_before(): void
    {
        $mail = $this->mail('rejected-reason', "Cerrado por obras\n  hasta el lunes");

        $this->assertStringContainsString('Cerrado por obras hasta el lunes', (string) $mail->render());
        $this->assertStringContainsString('Cerrado por obras hasta el lunes', $this->text($mail));
    }

    public function test_the_mail_to_managers_is_unchanged_without_markdown(): void
    {
        $key = 'venue-bookings::messages.emails.booking_created';
        $notification = new BookingCreatedNotification(self::BOOKING_ID, 'John', 'Sala grande', '2026-03-16', '10:00', '12:00');
        $before = (new MailMessage)
            ->subject(__("{$key}.subject", ['resource' => 'Sala grande', 'date' => '16/03/2026']))
            ->greeting(__("{$key}.greeting"))
            ->line(__("{$key}.intro", ['user' => 'John']))
            ->line('**'.__("{$key}.resource").':** Sala grande')
            ->line('**'.__("{$key}.date").':** 16/03/2026')
            ->line('**'.__("{$key}.time").':** 10:00 - 12:00')
            ->action(__("{$key}.view_booking"), BookingResource::getUrl('edit', ['record' => self::BOOKING_ID]));

        $sent = $notification->toMail(new AnonymousNotifiable);

        $this->assertSame($before->subject, $sent->subject);
        $this->assertSame((string) $before->render(), (string) $sent->render());
        $this->assertSame($this->text($before), $this->text($sent));
    }

    private function mail(string $case, string $value): MailMessage
    {
        $booking = [self::BOOKING_ID, 'John', 'Sala grande', '2026-03-16', '10:00', '12:00'];

        $notification = match ($case) {
            'greeting' => new BookingConfirmedNotification(self::BOOKING_ID, $value, 'Sala grande', '2026-03-16', '10:00', '12:00'),
            'created-user' => new BookingCreatedNotification(self::BOOKING_ID, $value, 'Sala grande', '2026-03-16', '10:00', '12:00'),
            'created-resource' => new BookingCreatedNotification(self::BOOKING_ID, 'John', $value, '2026-03-16', '10:00', '12:00'),
            'received-resource' => new BookingReceivedNotification(self::BOOKING_ID, 'John', $value, '2026-03-16', '10:00', '12:00'),
            'confirmed-resource' => new BookingConfirmedNotification(self::BOOKING_ID, 'John', $value, '2026-03-16', '10:00', '12:00'),
            'reminder-resource' => new BookingReminderNotification(self::BOOKING_ID, 'John', $value, '2026-03-16', '10:00', '12:00'),
            'moved-previous-resource' => new BookingMovedNotification(
                ...[...$booking, $value, '2026-03-15', '18:00', '20:00'],
            ),
            'rejected-reason' => new BookingRejectedNotification(...[...$booking, $value]),
            'cancelled-reason' => new BookingCancelledNotification(...[...$booking, $value]),
            default => throw new InvalidArgumentException("Unknown case {$case}"),
        };

        return $notification->toMail(new AnonymousNotifiable);
    }

    /**
     * The mail as it was written before venue-bookings#184, with the value as it is.
     */
    private function before(string $case, string $value): MailMessage
    {
        $name = in_array($case, ['greeting', 'created-user'], true) ? $value : 'John';
        $resource = in_array($case, ['created-resource', 'received-resource', 'confirmed-resource', 'reminder-resource'], true) ? $value : 'Sala grande';
        $data = static fn (string $key, MailMessage $mail, string $time): MailMessage => $mail
            ->line('**'.__("{$key}.resource").':** '.$resource)
            ->line('**'.__("{$key}.date").':** 16/03/2026')
            ->line('**'.__("{$key}.time").':** '.$time);

        if (str_starts_with($case, 'created-')) {
            $key = 'venue-bookings::messages.emails.booking_created';
            $mail = (new MailMessage)
                ->subject(__("{$key}.subject", ['resource' => $resource, 'date' => '16/03/2026']))
                ->greeting(__("{$key}.greeting"))
                ->line(__("{$key}.intro", ['user' => $name]));

            return $data($key, $mail, '10:00 - 12:00')
                ->action(__("{$key}.view_booking"), BookingResource::getUrl('edit', ['record' => self::BOOKING_ID]));
        }

        $type = match ($case) {
            'greeting' => 'confirmed',
            default => explode('-', $case)[0],
        };
        $key = "venue-bookings::messages.emails.booking_{$type}";
        $mail = $data($key, (new MailMessage)
            ->subject(__("{$key}.subject", ['resource' => $resource, 'date' => '16/03/2026']))
            ->greeting(__("{$key}.greeting", ['name' => $name]))
            ->line(__("{$key}.intro")), '10:00 - 12:00');

        match ($type) {
            'moved' => $mail->line('**'.__("{$key}.before").':** '.$value.', 15/03/2026, 18:00 - 20:00'),
            'rejected', 'cancelled' => $mail->line('**'.__("{$key}.reason").':** '.$value),
            default => $mail,
        };

        return $mail->action(__("{$key}.view_bookings"), url('/reservas/mis-reservas'));
    }

    private function text(MailMessage $mail): string
    {
        return (string) $this->app->make(Markdown::class)->renderText((string) $mail->markdown, $mail->data());
    }
}
