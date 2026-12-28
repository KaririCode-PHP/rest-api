<?php

declare(strict_types=1);

namespace KaririCode\RestApi\ValueObject;

use KaririCode\RestApi\Enum\CursorEdge;
use KaririCode\RestApi\Exception\RestConfigurationException;

// ── Value: Cursor ────────────────────────────────────────────────────
// A page cursor the API issued, read back from a request.
// ─────────────────────────────────────────────────────────────────────

/**
 * The sort keys of the row a cursor falls on, and the side of it the page
 * is read from: the boundary a keyset query (kariricode/query-filter's
 * `SeekBoundary`, say) seeks past.
 *
 * Preconditions: one to eight integer keys, in a list.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\RestApi\Enum\CursorEdge;
 * use KaririCode\RestApi\ValueObject\Cursor;
 *
 * $cursor = new Cursor(CursorEdge::After, [3, 812]);   // the sort keys of the last row shown
 *
 * assert($cursor->keys === [3, 812]);
 * assert(!Cursor::holds(['812']));
 * ```
 *
 * References: JSON:API "Cursor Pagination" profile; ADR-013.
 *
 * @api
 */
final readonly class Cursor
{
    /** The most keys a cursor holds. */
    public const int MAX_KEYS = 8;

    /** @var non-empty-list<int> */
    public array $keys;

    /**
     * @param list<int> $keys
     *
     * @throws RestConfigurationException 4570 for keys that are not one to eight integers in a list
     */
    public function __construct(
        public CursorEdge $edge,
        array $keys,
    ) {
        if (!self::holds($keys)) {
            throw RestConfigurationException::cursorKeys();
        }

        $this->keys = $keys;
    }

    /**
     * Whether the value is one to eight integer keys in a list: the rule
     * of the keys a cursor is issued for and read back with.
     *
     * @phpstan-assert-if-true non-empty-list<int> $keys
     *
     * @psalm-assert-if-true non-empty-list<int> $keys
     */
    public static function holds(mixed $keys): bool
    {
        return is_array($keys) && $keys !== [] && count($keys) <= self::MAX_KEYS && array_is_list($keys)
            && !array_any($keys, static fn(mixed $key): bool => !is_int($key));
    }
}
