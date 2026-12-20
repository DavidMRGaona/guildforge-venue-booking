<?php

declare(strict_types=1);

namespace Modules\VenueBookings\Tests\Support;

use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * A mail's greeting and lines as the Markdown the mail renders: lines holding values people wrote
 * are parts with their own plain text (venue-bookings#184), read here as their Markdown.
 */
trait ReadsMailMarkdown
{
    /**
     * @return list<string>
     */
    private function markdownLines(MailMessage $mail): array
    {
        return array_values(array_map($this->markdown(...), $mail->introLines));
    }

    private function markdownGreeting(MailMessage $mail): string
    {
        return $this->markdown($mail->greeting);
    }

    private function markdown(mixed $line): string
    {
        return $line instanceof Htmlable ? $line->toHtml() : (is_string($line) ? $line : '');
    }
}
