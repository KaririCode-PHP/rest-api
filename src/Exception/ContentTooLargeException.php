<?php

declare(strict_types=1);

namespace KaririCode\RestApi\Exception;

use KaririCode\Exception\ProtocolException;
use KaririCode\Http\Enum\StatusCode;

// ── Exception: ContentTooLargeException ──────────────────────────────
// Request content above the limit (code 4502).
// ─────────────────────────────────────────────────────────────────────

/**
 * The request content is larger than the API takes; the API answers 413
 * (RFC 9110 §15.5.14). The limit is the API's own.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-006): a kariricode/contract Protocol failure, code REST_4502
 * (RestCode::ContentTooLarge). Its private constructor fixes the code;
 * each named constructor states one rule. It implements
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
 *     $jsonBody->read($requestOf2MiB);   // the 1 MiB default: ContentTooLargeException REST_4502, 413
 *
 * References: RFC 9110 §15.5.14; OWASP ASVS 5.0 V15.2.2; ADR-003;
 * KaririCode Specification 4.8.1 §8.4; ADR-005, ADR-006.
 *
 * @see https://github.com/KaririCode-PHP/exception/blob/main/CODE-BLOCKS.md
 *
 * @api
 */
final class ContentTooLargeException extends ProtocolException implements RequestRejectedException
{
    /** The status the answer carries. */
    public private(set) StatusCode $status = StatusCode::ContentTooLarge;

    /** @var array<string, string> the header fields the answer carries */
    public private(set) array $headers = [];

    /** The limit, in bytes. */
    public private(set) int $limit = 0;

    private function __construct(string $message)
    {
        parent::__construct(errorCode: RestCode::ContentTooLarge, message: $message);
    }

    public static function aboveLimit(int $limit): self
    {
        $failure = new self('The request content is larger than ' . $limit . ' bytes.');
        $failure->limit = $limit;

        return $failure;
    }
}
