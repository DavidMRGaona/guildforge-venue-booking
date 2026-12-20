<?php

declare(strict_types=1);

namespace Modules\VenueBookings\Notifications\Support;

use App\Application\Mail\Content\DTOs\MailContentBlock;
use App\Notifications\Support\EscapesMarkdown;
use App\Notifications\Support\MailPart;

/**
 * A mail line holding values a person wrote (an account's name, a space's name, a reason),
 * venue-bookings#184. The line itself is the module's Markdown, as it always was; the values are
 * text: escaped with EscapesMarkdown where the mail renders Markdown (HTML), and as written in the
 * plain text part, which Laravel never renders, so no backslash shows there. Without Markdown
 * punctuation in the values the mail reads exactly as before, in both parts.
 */
final class LiteralValueLine
{
    /**
     * «**Label:** value», the booking's data lines; what follows the value is the module's own text.
     */
    public static function labelled(string $label, string $value, string $after = ''): MailPart
    {
        return self::part(
            '**'.$label.':** '.EscapesMarkdown::escape(self::oneLine($value)).$after,
            '**'.$label.':** '.self::oneLine($value).$after,
        );
    }

    /**
     * A line of the module's translations, with its replacements written by people.
     *
     * @param  array<string, string>  $replace
     */
    public static function translated(string $key, array $replace): MailPart
    {
        $escaped = array_map(static fn (string $value): string => EscapesMarkdown::escape(self::oneLine($value)), $replace);
        $plain = array_map(self::oneLine(...), $replace);

        return self::part((string) __($key, $escaped), (string) __($key, $plain));
    }

    /**
     * The HTML is encoded here as Blade's {{ }} encodes a plain line, since a part is printed as it is.
     */
    private static function part(string $markdown, string $text): MailPart
    {
        return MailPart::of(new MailContentBlock(e(self::oneLine($markdown)), self::oneLine($text)));
    }

    /**
     * One line, as Laravel's MailMessage::line() leaves a plain string (a part keeps its breaks).
     */
    private static function oneLine(string $value): string
    {
        return trim(implode(' ', array_map(trim(...), preg_split('/\r\n|\r|\n/', $value) ?: [$value])));
    }
}
