<?php

declare(strict_types=1);

namespace KaririCode\RestApi\Exception;

use KaririCode\Exception\ProtocolException;
use KaririCode\Http\Enum\StatusCode;

// ── Exception: InvalidCursorException ────────────────────────────────
// A page cursor the API did not issue or no longer honours (code 4509).
// ─────────────────────────────────────────────────────────────────────

/**
 * `page[after]` or `page[before]` holds no cursor this API issued, one
 * issued for another collection, filter, sort or caller, or one past its
 * lifetime; or the request holds both, a range the API does not serve.
 * The API answers 400. The parameter is named, the cursor the client sent
 * is not repeated (E-047).
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-006): a kariricode/contract Protocol failure, code REST_4509
 * (RestCode::InvalidCursor). Its private constructor fixes the code; each
 * named constructor states one rule. It implements
 * RequestRejectedException, so a catch of that name takes it with the
 * other failures of its block.
 *
 * Preconditions: built only by its named constructors; a message states
 * the rule and never repeats a value a client supplied (E-047).
 *
 * Thread-safety: an exception, created per failure.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\RestApi\Core\Cursors;
 * use KaririCode\RestApi\Enum\CursorEdge;
 * use KaririCode\RestApi\Exception\InvalidCursorException;
 *
 * $key = str_repeat('k', 32);   // 32 random bytes or more in a real application
 * $now = new DateTimeImmutable('2027-01-10 12:00:00 UTC');
 * $cursors = new Cursors($key);
 *
 * try {
 *     $cursors->read('forged', CursorEdge::After, 'orders', $now);
 * } catch (InvalidCursorException $e) {
 *     $refused = $e;
 * }
 *
 * assert(isset($refused));
 * assert($refused->parameter === 'page[after]' && $refused->status->code() === 400);
 * ```
 *
 * References: JSON:API "Cursor Pagination" profile; ADR-013; KaririCode
 * Specification 4.8.1 §8.4; ADR-005, ADR-006.
 *
 * @see https://github.com/KaririCode-PHP/exception/blob/main/CODE-BLOCKS.md
 *
 * @api
 */
final class InvalidCursorException extends ProtocolException implements RequestRejectedException
{
    /** The status the answer carries. */
    public private(set) StatusCode $status = StatusCode::BadRequest;

    /** @var array<string, string> the header fields the answer carries */
    public private(set) array $headers = [];

    /** The parameter that held the cursor, `page[after]` or `page[before]`; empty for a range. */
    public private(set) string $parameter = '';

    private function __construct(string $message)
    {
        parent::__construct(errorCode: RestCode::InvalidCursor, message: $message);
    }

    public static function notIssued(string $parameter): self
    {
        $failure = new self('The ' . self::quote($parameter) . ' parameter holds no cursor this API issued.');
        $failure->parameter = $parameter;

        return $failure;
    }

    public static function ofAnotherScope(string $parameter): self
    {
        $failure = new self('The cursor of ' . self::quote($parameter) . ' was issued for another collection, filter, sort or caller.');
        $failure->parameter = $parameter;

        return $failure;
    }

    public static function expired(string $parameter): self
    {
        $failure = new self('The cursor of ' . self::quote($parameter) . ' has expired; the walk starts again from the first page.');
        $failure->parameter = $parameter;

        return $failure;
    }

    public static function rangeNotSupported(): self
    {
        return new self('A page is read after a cursor or before one, not between two.');
    }
}
