<?php

declare(strict_types=1);

namespace KaririCode\RestApi\Core;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;

// ── Value: HttpDate ──────────────────────────────────────────────────
// The three formats of an HTTP date, read and written.
// ─────────────────────────────────────────────────────────────────────

/**
 * Reads a date in any of the three formats RFC 9110 §5.6.7 asks a
 * recipient to accept: IMF-fixdate, the obsolete RFC 850 form and
 * asctime; writes IMF-fixdate, the one a sender generates. A value in
 * none of them, or whose day of the week is not its date's, is null: a
 * recipient ignores If-Modified-Since and If-Unmodified-Since then
 * (§13.1.3, §13.1.4). A two-digit year reads in 1970–2069.
 *
 * Preconditions: none.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     HttpDate::read('Sun, 06 Nov 1994 08:49:37 GMT')?->getTimestamp(); // 784111777
 *     HttpDate::write(new DateTimeImmutable('@784111777'));            // "Sun, 06 Nov 1994 08:49:37 GMT"
 *
 * References: RFC 9110 §5.6.7; ADR-003.
 *
 * @internal
 */
final readonly class HttpDate
{
    /** IMF-fixdate, RFC 850 and asctime, in the order RFC 9110 lists them. */
    private const array FORMATS = ['!D, d M Y H:i:s \G\M\T', '!l, d-M-y H:i:s \G\M\T', '!D M j H:i:s Y'];

    public static function read(string $field): ?DateTimeImmutable
    {
        $text = preg_replace('/ {2,}/', ' ', trim($field)) ?? '';

        foreach (self::FORMATS as $format) {
            $date = DateTimeImmutable::createFromFormat(format: $format, datetime: $text, timezone: new DateTimeZone('UTC'));

            if ($date !== false && $date->format(substr($format, 1)) === $text) {
                return $date;
            }
        }

        return null;
    }

    public static function write(DateTimeInterface $date): string
    {
        return DateTimeImmutable::createFromInterface($date)->setTimezone(new DateTimeZone('UTC'))->format('D, d M Y H:i:s \G\M\T');
    }
}
