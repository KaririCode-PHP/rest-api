<?php

declare(strict_types=1);

namespace KaririCode\RestApi\Exception;

use KaririCode\Exception\ErrorCode;
use KaririCode\Http\Enum\StatusCode;
use Throwable;

// ── Exception: RestException ─────────────────────────────────────────
// The marker every exception of the package carries.
// ─────────────────────────────────────────────────────────────────────

/**
 * Lets a caller catch what the package throws with one type. Every one
 * carries its code and the HTTP status that answers it, with the header
 * fields that answer needs (the media types a 415 accepts, say), so
 * `RestProblemMiddleware` can write the exact status where the family
 * alone would give a coarser one.
 *
 * Preconditions: none.
 *
 * Thread-safety: an interface.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Http\Core\Factory\HttpFactory;
 * use KaririCode\Http\Core\Message\ServerRequest;
 * use KaririCode\RestApi\Core\JsonBody;
 * use KaririCode\RestApi\Exception\RestCode;
 * use KaririCode\RestApi\Exception\RestException;
 *
 * $request = new ServerRequest(
 *     'POST',
 *     '/orders',
 *     ['Content-Type' => 'text/plain'],
 *     (new HttpFactory())->createStream('total=90'),
 * );
 *
 * try {
 *     (new JsonBody())->read($request);
 * } catch (RestException $e) {
 *     $refused = $e;
 * }
 *
 * assert(isset($refused));
 * assert($refused->errorCode === RestCode::UnsupportedMediaType && $refused->status->code() === 415);
 * ```
 *
 * References: ADR-005; RFC 9110 §15.5.
 *
 * @api
 */
interface RestException extends Throwable
{
    public ErrorCode $errorCode { get; }

    public StatusCode $status { get; }

    /** @var array<string, string> header fields the answer carries */
    public array $headers { get; }
}
