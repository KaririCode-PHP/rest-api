<?php

declare(strict_types=1);

namespace KaririCode\RestApi\Exception;

use KaririCode\Exception\ConflictException;
use KaririCode\Http\Enum\StatusCode;

// ── Exception: PatchConflictException ────────────────────────────────
// A JSON Patch that the current resource does not allow (code 4521).
// ─────────────────────────────────────────────────────────────────────

/**
 * A JSON Patch operation does not apply to the resource as it is now: a
 * location it reads, removes or replaces does not exist, a container it
 * adds to is not there, an array index is out of range, or a test does not
 * hold. The client assumed another state, so the API answers 409 (RFC 5789
 * §2.2, "Conflicting state") and applies none of the operations (RFC 6902
 * §5). The position of the operation, from 0, is typed data.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-006): a kariricode/contract Conflict failure, code REST_4521
 * (RestCode::PatchConflict). Its private constructor fixes the code; each
 * named constructor states one rule.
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
 * use KaririCode\Http\Core\Factory\HttpFactory;
 * use KaririCode\Http\Core\Message\ServerRequest;
 * use KaririCode\RestApi\Core\PatchBody;
 * use KaririCode\RestApi\Exception\PatchConflictException;
 *
 * $request = new ServerRequest(
 *     'PATCH',
 *     '/orders/7',
 *     ['Content-Type' => 'application/json-patch+json'],
 *     (new HttpFactory())->createStream('[{"op":"remove","path":"/coupon"}]'),
 * );
 *
 * try {
 *     (new PatchBody())->apply($request, ['status' => 'open']);
 * } catch (PatchConflictException $e) {
 *     $refused = $e;
 * }
 *
 * assert(isset($refused));
 * assert($refused->operation === 0 && $refused->status->code() === 409);
 * ```
 *
 * References: RFC 6902 §4, §5; RFC 6901 §4; RFC 5789 §2.2; RFC 9110
 * §15.5.10; ADR-010; KaririCode Specification 4.8.1 §8.4; ADR-005,
 * ADR-006.
 *
 * @see https://github.com/KaririCode-PHP/exception/blob/main/CODE-BLOCKS.md
 *
 * @api
 */
final class PatchConflictException extends ConflictException implements RestException
{
    /** The status the answer carries. */
    public private(set) StatusCode $status = StatusCode::Conflict;

    /** @var array<string, string> the header fields the answer carries */
    public private(set) array $headers = [];

    /** The position of the operation, from 0. */
    public private(set) int $operation = 0;

    private function __construct(string $message)
    {
        parent::__construct(errorCode: RestCode::PatchConflict, message: $message);
    }

    public static function locationMissing(int $operation): self
    {
        $failure = new self('A JSON Patch operation names a location the resource does not have.');
        $failure->operation = $operation;

        return $failure;
    }

    public static function testFailed(int $operation): self
    {
        $failure = new self('A JSON Patch test does not hold for the current resource: read it again before changing it.');
        $failure->operation = $operation;

        return $failure;
    }
}
