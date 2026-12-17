<?php

declare(strict_types=1);

namespace KaririCode\RestApi\Core;

use KaririCode\RestApi\ValueObject\MediaRange;
use KaririCode\RestApi\ValueObject\MediaType;

// ── Value: AcceptHeader ──────────────────────────────────────────────
// The media ranges of an Accept header field, read within limits.
// ─────────────────────────────────────────────────────────────────────

/**
 * Reads the members of an Accept field value (RFC 9110 §12.5.1): media
 * ranges, their parameters and the weight `q`, from 0 to 1 with up to
 * three decimals. Empty members of the list are skipped. A field longer
 * than 8 KiB, with more than 64 members, or with a member out of the
 * grammar is disregarded as a whole, as RFC 9110 lets a server do, so the
 * response is not negotiated rather than refused.
 *
 * Preconditions: none.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     AcceptHeader::read('application/hal+json, application/json;q=0.8'); // two ranges, 1000 and 800
 *     AcceptHeader::read('text/html;level'); // null: disregarded
 *
 * References: RFC 9110 §5.6.1, §12.4.2, §12.5.1; ADR-002.
 *
 * @internal
 */
final readonly class AcceptHeader
{
    private const int MAX_LENGTH = 8192;

    private const int MAX_MEMBERS = 64;

    /** @return list<MediaRange>|null the ranges, or null when the field is disregarded */
    public static function read(string $field): ?array
    {
        if (strlen($field) > self::MAX_LENGTH) {
            return null;
        }

        $member = MediaType::TOKEN . '\/' . MediaType::TOKEN . MediaType::PARAMETERS;
        $list = '/\A[\t ,]*' . $member . '(?:[\t ]*,[\t ,]*' . $member . ')*[\t ,]*\z/';
        $count = preg_match_all(pattern: '/(' . MediaType::TOKEN . ')\/(' . MediaType::TOKEN . ')(' . MediaType::PARAMETERS . ')/', subject: $field, matches: $parts);

        if ($count > self::MAX_MEMBERS || preg_match($list, $field) !== 1) {
            return null;
        }

        $ranges = [];

        foreach ($parts[1] as $index => $type) {
            $range = self::range(type: $type, subtype: $parts[2][$index] ?? '', parameters: $parts[3][$index] ?? '');

            if ($range === null) {
                return null;
            }

            $ranges[] = $range;
        }

        return $ranges;
    }

    private static function range(string $type, string $subtype, string $parameters): ?MediaRange
    {
        $read = MediaType::read($parameters);
        $weight = self::weight($read['q'] ?? '1');
        unset($read['q']);

        if ($weight === null || ($type === '*' && $subtype !== '*')) {
            return null;
        }

        return new MediaRange(type: strtolower($type), subtype: strtolower($subtype), parameters: $read, weight: $weight);
    }

    /**
     * A qvalue in thousandths, read from its digits rather than through a
     * float; null when it is not one (RFC 9110 §12.4.2).
     */
    private static function weight(string $qvalue): ?int
    {
        if (preg_match('/\A(?:0(?:\.(\d{0,3}))?|1(?:\.0{0,3})?)\z/', $qvalue, $digits) !== 1) {
            return null;
        }

        return str_starts_with($qvalue, '1') ? 1000 : (int) str_pad($digits[1] ?? '', 3, '0');
    }
}
