<?php

declare(strict_types=1);

namespace KaririCode\RestApi\Core;

use KaririCode\RestApi\Exception\RestConfigurationException;
use KaririCode\RestApi\ValueObject\MediaRange;
use KaririCode\RestApi\ValueObject\MediaType;

// ── Service: Negotiator ──────────────────────────────────────────────
// Chooses the media type a response takes from the Accept header.
// ─────────────────────────────────────────────────────────────────────

/**
 * Proactive negotiation (RFC 9110 §12.1): for each media type the server
 * offers, the most specific range of the Accept header that matches it
 * gives its weight; the type with the highest weight wins, then the one a
 * more specific range named, then the one the server offered first. A
 * weight of 0 means not acceptable. Without an Accept header, or with one
 * the server disregards (AcceptHeader), the first offered type is chosen.
 * Null means nothing offered is acceptable: the API answers 406.
 *
 * Preconditions: at least one media type, each offered once.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\RestApi\Core\Negotiator;
 * use KaririCode\RestApi\ValueObject\MediaType;
 *
 * $negotiator = new Negotiator([
 *     new MediaType('application', 'hal+json'),
 *     new MediaType('application', 'json'),
 * ]);
 *
 * $chosen = $negotiator->negotiate('application/json;q=0.9, text/html');
 *
 * assert($chosen?->essence === 'application/json');
 * assert($negotiator->negotiate('text/csv') === null);
 * ```
 *
 * References: RFC 9110 §12.1, §12.4.2, §12.5.1; ADR-002.
 *
 * @api
 */
final readonly class Negotiator
{
    /**
     * @param list<MediaType> $offered in the order the server prefers them
     *
     * @throws RestConfigurationException 4570 for an empty list, something else than MediaType, or a type offered twice
     */
    public function __construct(public array $offered)
    {
        $essences = [];

        foreach (array_keys($offered) as $key) {
            $essences[] = self::essence($offered[$key]);
        }

        if ($offered === [] || !array_is_list($offered) || count(array_unique($essences)) !== count($essences)) {
            throw RestConfigurationException::offeredNotMediaTypes();
        }
    }

    /** @throws RestConfigurationException 4570 for something else than MediaType */
    private static function essence(mixed $type): string
    {
        return $type instanceof MediaType ? $type->essence : throw RestConfigurationException::offeredNotMediaTypes();
    }

    /** The media type to respond with; null when the Accept header allows none of the offered ones. */
    public function negotiate(?string $accept): ?MediaType
    {
        $ranges = $accept === null ? null : AcceptHeader::read($accept);

        if ($ranges === null) {
            return $this->offered[0];
        }

        $chosen = null;
        $best = null;

        // One pass, in the server's order: a type displaces the one chosen
        // only with a higher weight, or the same weight from a more
        // specific range, so a tie keeps the type offered first.
        foreach ($this->offered as $type) {
            $score = self::score($type, $ranges);

            if ($score !== null && $score[0] > 0 && ($best === null || $score[0] > $best[0] || ($score[0] === $best[0] && $score[1] > $best[1]))) {
                $chosen = $type;
                $best = $score;
            }
        }

        return $chosen;
    }

    /**
     * The weight of the most specific range that matches the type, and how
     * specific that range is; of equally specific ranges, the highest
     * weight. Null when no range matches the type.
     *
     * @param list<MediaRange> $ranges
     *
     * @return array{int, int}|null
     */
    private static function score(MediaType $type, array $ranges): ?array
    {
        $score = null;

        foreach ($ranges as $range) {
            $specificity = $range->specificity($type);

            if ($specificity === null) {
                continue;
            }

            if ($score === null || $specificity > $score[1]) {
                $score = [$range->weight, $specificity];
            } elseif ($specificity === $score[1]) {
                $score = [max($score[0], $range->weight), $specificity];
            }
        }

        return $score;
    }
}
