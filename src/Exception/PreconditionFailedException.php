<?php

declare(strict_types=1);

namespace KaririCode\RestApi\Exception;

use KaririCode\Exception\ConflictException;
use KaririCode\Http\Enum\StatusCode;

// ── Exception: PreconditionFailedException ───────────────────────────
// A precondition of the request that the resource does not meet.
// ─────────────────────────────────────────────────────────────────────

/**
 * Thrown when a precondition the client sent is false on the server: the
 * entity tag of If-Match is no longer current, the resource changed after
 * the date of If-Unmodified-Since, or If-None-Match matches on a request
 * that changes state (412). The resource changed under the client, so it
 * belongs to the Conflict family: the client reads it again before
 * retrying.
 *
 * Preconditions: built only through the named constructor.
 *
 * Thread-safety: an exception, created per failure.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     throw PreconditionFailedException::failed(); // REST_4520, 412
 *
 * References: RFC 9110 §13.1, §13.2.2, §15.5.13; ADR-005.
 *
 * @api
 */
final class PreconditionFailedException extends ConflictException implements RestException
{
    /** @var array<string, string> */
    public readonly array $headers;

    private function __construct(
        RestCode $code,
        string $message,
        public readonly StatusCode $status,
    ) {
        parent::__construct(errorCode: $code, message: $message);
        $this->headers = [];
    }

    public static function failed(): self
    {
        return new self(
            code: RestCode::PreconditionFailed,
            message: 'A precondition of the request does not hold for the current resource: read it again before changing it.',
            status: StatusCode::PreconditionFailed,
        );
    }
}
