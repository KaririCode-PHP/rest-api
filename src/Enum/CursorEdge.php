<?php

declare(strict_types=1);

namespace KaririCode\RestApi\Enum;

// ── Enum: CursorEdge ─────────────────────────────────────────────────
// Which side of a cursor a page is read from.
// ─────────────────────────────────────────────────────────────────────

/**
 * After or before a cursor: the page after it follows the sort, the page
 * before it walks the sort backward. The enum is backed (ARFA 1.3 E-003):
 * the request syntax of the JSON:API cursor pagination profile reads each
 * value as a member of `page`, `page[after]` and `page[before]`.
 *
 * Preconditions: none.
 *
 * Thread-safety: an enum.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\RestApi\Enum\CursorEdge;
 *
 * assert(CursorEdge::After->parameter() === 'page[after]');
 * assert(CursorEdge::from('before') === CursorEdge::Before);
 * ```
 *
 * References: JSON:API "Cursor Pagination" profile; ADR-013.
 *
 * @api
 */
enum CursorEdge: string
{
    case After = 'after';
    case Before = 'before';

    /** The query parameter that carries the cursor. */
    public function parameter(): string
    {
        return 'page[' . $this->value . ']';
    }
}
