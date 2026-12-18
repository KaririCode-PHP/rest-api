<?php

declare(strict_types=1);

namespace KaririCode\RestApi\Exception;

use KaririCode\Exception\ProtocolException;
use KaririCode\Http\Enum\StatusCode;

// ── Exception: MalformedPreconditionException ────────────────────────
// A precondition header that does not parse (code 4506).
// ─────────────────────────────────────────────────────────────────────

/**
 * If-Match or If-None-Match is not a list of entity tags or "*"; the API
 * answers 400. The field is named, the value the client sent is not
 * repeated (E-047).
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-006): a kariricode/contract Protocol failure, code REST_4506
 * (RestCode::MalformedPrecondition). Its private constructor fixes the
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
 *     EntityTags::read('If-Match', 'v1');   // MalformedPreconditionException REST_4506, 400
 *
 * References: RFC 9110 §8.8.3, §13.1.1, §13.1.2; ADR-003; KaririCode
 * Specification 4.8.1 §8.4; ADR-005, ADR-006.
 *
 * @see https://github.com/KaririCode-PHP/exception/blob/main/CODE-BLOCKS.md
 *
 * @api
 */
final class MalformedPreconditionException extends ProtocolException implements RequestRejectedException
{
    /** The status the answer carries. */
    public private(set) StatusCode $status = StatusCode::BadRequest;

    /** @var array<string, string> the header fields the answer carries */
    public private(set) array $headers = [];

    /** The header field, If-Match or If-None-Match. */
    public private(set) string $field = '';

    private function __construct(string $message)
    {
        parent::__construct(errorCode: RestCode::MalformedPrecondition, message: $message);
    }

    public static function notEntityTags(string $field): self
    {
        $failure = new self('The ' . self::quote($field) . ' header field is not a list of entity tags or "*".');
        $failure->field = $field;

        return $failure;
    }
}
