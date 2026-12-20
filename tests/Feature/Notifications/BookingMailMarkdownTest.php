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

    private const string MARKDOWN = '[x](https://example.com) *uno* _dos_';

    protected function setUp(): void
    {
        parent::setUp();

        app()->setLocale('es');
        $this->registerOnAdminPanel([BookingResource::class]);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function values(): array
    {
        return [
            'name in the greeting' => ['greeting'],
            'name of whoever booked, to managers' => ['created-user'],
            'space, to managers' => ['created-resource'],
            'space when received' => ['received-resource'],
            'space when confirmed' => ['confirmed-resource'],
            'space in the reminder' => ['reminder-resource'],
            'space it was before a move' => ['moved-previous-resource'],
            'reason of a rejection' => ['rejected-reason'],
            'reason of a cancellation' => ['cancelled-reason'],
        ];
    }

    #[DataProvider('values')]
    public function test_a_value_written_by_a_person_is_literal_text(string $case): void
    {
        $mail = $this->mail($case, self::MARKDOWN);

        $html = (string) $mail->render();
        $text = $this->text($mail);

        $this->assertStringContainsString(self::MARKDOWN, $html);
        $this->assertStringNotContainsString('href="https://example.com"', $html);
        $this->assertStringNotContainsString('<em>', $html);
        $this->assertStringContainsString(self::MARKDOWN, $text);
        $this->assertStringNotContainsString('\\', $text);
    }

    #[DataProvider('values')]
    public function test_a_value_without_markdown_reads_as_before(string $case): void
    {
        $mail = $this->mail($case, 'Sala 1.2 (planta baja) - Ana & Luis');

        $this->assertStringContainsString('Sala 1.2 (planta baja) - Ana &amp; Luis', (string) $mail->render());
        $this->assertStringContainsString('Sala 1.2 (planta baja) - Ana & Luis', $this->text($mail));
        $this->assertStringNotContainsString('\\', $this->text($mail));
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

    private function text(MailMessage $mail): string
    {
        return (string) $this->app->make(Markdown::class)->renderText((string) $mail->markdown, $mail->data());
    }
}
