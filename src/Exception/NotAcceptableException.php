<?php

declare(strict_types=1);

namespace KaririCode\RestApi\Exception;

use KaririCode\Exception\ProtocolException;
use KaririCode\Http\Enum\StatusCode;

// ── Exception: NotAcceptableException ────────────────────────────────
// A representation the Accept header does not allow (code 4500).
// ─────────────────────────────────────────────────────────────────────

/**
 * The resource has no representation the Accept header of the request
 * allows. The message lists the media types the resource has, which are
 * the API's own; the API answers 406 (RFC 9110 §15.5.7).
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-006): a kariricode/contract Protocol failure, code REST_4500
 * (RestCode::NotAcceptable). Its private constructor fixes the code; each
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
 * use KaririCode\Hateoas\Core\Resource\Resource;
 * use KaririCode\Http\Core\Message\ServerRequest;
 * use KaririCode\RestApi\Core\Responder;
 * use KaririCode\RestApi\Exception\NotAcceptableException;
 * use KaririCode\RestApi\Exception\RestCode;
 *
 * $request = new ServerRequest('GET', '/orders/7', ['Accept' => 'text/csv']);
 *
 * try {
 *     (new Responder())->ok($request, new Resource(['total' => 90]));
 * } catch (NotAcceptableException $e) {
 *     $refused = $e;
 * }
 *
 * assert(isset($refused));
 * assert($refused->errorCode === RestCode::NotAcceptable && $refused->status->code() === 406);
 * ```
 *
 * References: RFC 9110 §12.5.1, §15.5.7; ADR-002; KaririCode Specification
 * 4.8.1 §8.4; ADR-005, ADR-006.
 *
 * @see https://github.com/KaririCode-PHP/exception/blob/main/CODE-BLOCKS.md
 *
 * @api
 */
final class NotAcceptableException extends ProtocolException implements RequestRejectedException
{
    /** The status the answer carries. */
    public private(set) StatusCode $status = StatusCode::NotAcceptable;

    /** @var array<string, string> the header fields the answer carries */
    public private(set) array $headers = [];

    /** @var list<string> the media types the resource has */
    public private(set) array $available = [];

    private function __construct(string $message)
    {
        parent::__construct(errorCode: RestCode::NotAcceptable, message: $message);
    }

    /** @param list<string> $available the media types the resource has */
    public static function noneAccepted(array $available): self
    {
        $failure = new self('The resource is available as ' . implode(', ', array_map(self::quote(...), $available)) . '; the Accept header allows none of them.');
        $failure->available = $available;

        return $failure;
    }
}
