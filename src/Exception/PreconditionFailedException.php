<?php

declare(strict_types=1);

namespace KaririCode\RestApi\Exception;

use KaririCode\Exception\ConflictException;
use KaririCode\Http\Enum\StatusCode;

// ── Exception: PreconditionFailedException ───────────────────────────
// A precondition that does not hold (code 4520).
// ─────────────────────────────────────────────────────────────────────

/**
 * A precondition of the request, If-Match, If-Unmodified-Since or
 * If-None-Match, does not hold for the current resource: someone changed it
 * since the client read it, or it exists where the client wanted to create
 * it. The API answers 412 (RFC 9110 §15.5.13).
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-006): a kariricode/contract Conflict failure, code REST_4520
 * (RestCode::PreconditionFailed). Its private constructor fixes the code;
 * each named constructor states one rule.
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
 * use KaririCode\Http\Core\Message\ServerRequest;
 * use KaririCode\RestApi\Core\Preconditions;
 * use KaririCode\RestApi\Exception\PreconditionFailedException;
 * use KaririCode\RestApi\Exception\RestCode;
 * use KaririCode\RestApi\ValueObject\EntityTag;
 *
 * $request = new ServerRequest('PUT', '/orders/7', ['If-Match' => '"v4"']);
 *
 * try {
 *     (new Preconditions())->assert($request, new EntityTag('v5'));
 * } catch (PreconditionFailedException $e) {
 *     $refused = $e;
 * }
 *
 * assert(isset($refused));
 * assert($refused->errorCode === RestCode::PreconditionFailed && $refused->status->code() === 412);
 * ```
 *
 * References: RFC 9110 §13.1.1, §13.1.2, §13.1.4, §13.2.2, §15.5.13; ADR-003; KaririCode
 * Specification 4.8.1 §8.4; ADR-005, ADR-006.
 *
 * @see https://github.com/KaririCode-PHP/exception/blob/main/CODE-BLOCKS.md
 *
 * @api
 */
final class PreconditionFailedException extends ConflictException implements RestException
{
    /** The status the answer carries. */
    public private(set) StatusCode $status = StatusCode::PreconditionFailed;

    /** @var array<string, string> the header fields the answer carries */
    public private(set) array $headers = [];

    private function __construct(string $message)
    {
        parent::__construct(errorCode: RestCode::PreconditionFailed, message: $message);
    }

    public static function failed(): self
    {
        return new self('A precondition of the request does not hold for the current resource: read it again before changing it.');
    }
}
