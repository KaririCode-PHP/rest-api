<?php

declare(strict_types=1);

namespace KaririCode\RestApi\Exception;

use KaririCode\Exception\ValidationException;
use KaririCode\Http\Enum\StatusCode;

// ── Exception: UnprocessablePatchException ───────────────────────────
// A patch the API cannot process (code 4508).
// ─────────────────────────────────────────────────────────────────────

/**
 * The patch document parses, but the API cannot process it. Its result is
 * not a JSON object or array, so it is no representation of the resource: a
 * merge patch that is a scalar or null, or a JSON Patch that replaces or
 * removes the whole document. Or the operations of a JSON Patch ask for more
 * than one request may: a location deeper than 512 levels, copies that take
 * more than the limit of the content, or too many members to build again.
 * The API answers 422 (RFC 5789 §2.2, "Unprocessable request"); the rules of
 * the resource itself stay with the handler.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-006): a kariricode/contract Validation failure, code REST_4508
 * (RestCode::UnprocessablePatch). Its private constructor fixes the code;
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
 * ```php
 * use KaririCode\Http\Core\Factory\HttpFactory;
 * use KaririCode\Http\Core\Message\ServerRequest;
 * use KaririCode\RestApi\Core\PatchBody;
 * use KaririCode\RestApi\Exception\RestCode;
 * use KaririCode\RestApi\Exception\UnprocessablePatchException;
 *
 * $request = new ServerRequest(
 *     'PATCH',
 *     '/orders/7',
 *     ['Content-Type' => 'application/merge-patch+json'],
 *     (new HttpFactory())->createStream('null'),
 * );
 *
 * try {
 *     (new PatchBody())->apply($request, ['status' => 'open']);
 * } catch (UnprocessablePatchException $e) {
 *     $refused = $e;
 * }
 *
 * assert(isset($refused));
 * assert($refused->errorCode === RestCode::UnprocessablePatch && $refused->status->code() === 422);
 * ```
 *
 * References: RFC 5789 §2.2; RFC 7396 §2; RFC 6902 §4; RFC 9110
 * §15.5.21; ADR-010; KaririCode Specification 4.8.1 §8.4; ADR-005,
 * ADR-006.
 *
 * @see https://github.com/KaririCode-PHP/exception/blob/main/CODE-BLOCKS.md
 *
 * @api
 */
final class UnprocessablePatchException extends ValidationException implements RequestRejectedException
{
    /** The status the answer carries. */
    public private(set) StatusCode $status = StatusCode::UnprocessableContent;

    /** @var array<string, string> the header fields the answer carries */
    public private(set) array $headers = [];

    private function __construct(string $message)
    {
        parent::__construct(errorCode: RestCode::UnprocessablePatch, message: $message);
    }

    public static function notAContainer(): self
    {
        return new self('The patched resource is not a JSON object or array.');
    }

    public static function beyondTheLimits(): self
    {
        return new self('The JSON Patch asks for more work than one request may: split it, or send a value instead of copying it.');
    }
}
