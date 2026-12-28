<?php

declare(strict_types=1);

namespace KaririCode\RestApi\Exception;

use KaririCode\Exception\ProtocolException;
use KaririCode\Http\Enum\StatusCode;

// ── Exception: PreconditionRequiredException ─────────────────────────
// A change without the precondition the API requires (code 4504).
// ─────────────────────────────────────────────────────────────────────

/**
 * The API requires a condition on every change, and the PUT, PATCH or DELETE
 * carries no If-Match, no If-None-Match and no If-Unmodified-Since that reads
 * as a date. The API answers 428 (RFC 6585 §3). Only If-Match with the tag the
 * client read keeps it from overwriting a newer version, so the message asks
 * for that one.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-006): a kariricode/contract Protocol failure, code REST_4504
 * (RestCode::PreconditionRequired). Its private constructor fixes the
 * code; each named constructor states one rule. It implements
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
 * use KaririCode\Http\Core\Message\ServerRequest;
 * use KaririCode\RestApi\Core\Preconditions;
 * use KaririCode\RestApi\Exception\PreconditionRequiredException;
 * use KaririCode\RestApi\Exception\RestCode;
 * use KaririCode\RestApi\ValueObject\EntityTag;
 *
 * $request = new ServerRequest('DELETE', '/orders/7');
 *
 * try {
 *     (new Preconditions(requireForUnsafe: true))->assert($request, new EntityTag('v5'));
 * } catch (PreconditionRequiredException $e) {
 *     $refused = $e;
 * }
 *
 * assert(isset($refused));
 * assert($refused->errorCode === RestCode::PreconditionRequired && $refused->status->code() === 428);
 * ```
 *
 * References: RFC 6585 §3; RFC 9110 §13.1.1, §13.1.2, §13.1.4; ADR-003; KaririCode
 * Specification 4.8.1 §8.4; ADR-005, ADR-006.
 *
 * @see https://github.com/KaririCode-PHP/exception/blob/main/CODE-BLOCKS.md
 *
 * @api
 */
final class PreconditionRequiredException extends ProtocolException implements RequestRejectedException
{
    /** The status the answer carries. */
    public private(set) StatusCode $status = StatusCode::PreconditionRequired;

    /** @var array<string, string> the header fields the answer carries */
    public private(set) array $headers = [];

    private function __construct(string $message)
    {
        parent::__construct(errorCode: RestCode::PreconditionRequired, message: $message);
    }

    public static function ifMatchMissing(): self
    {
        return new self('The request must be conditional to change the resource: send If-Match with the entity tag you hold.');
    }
}
