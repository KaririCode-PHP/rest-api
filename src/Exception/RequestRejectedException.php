<?php

declare(strict_types=1);

namespace KaririCode\RestApi\Exception;

// ── Exception: RequestRejectedException ──────────────────────────────
// A request the API cannot serve as it was sent (codes 4500–4506).
// ─────────────────────────────────────────────────────────────────────

/**
 * The client asks for a representation the resource does not have (406),
 * sends content of another media type or coding (415), sends more content
 * than the API takes (413), sends content or a precondition that does not
 * parse (400), or changes a resource without the precondition the API
 * requires (428). The client fixes the request. Each carries the status
 * and the header fields of the answer.
 *
 * Implemented by the final failures ContentTooLargeException (REST_4502),
 * MalformedContentException (REST_4503), MalformedPreconditionException
 * (REST_4506), NotAcceptableException (REST_4500),
 * PreconditionRequiredException (REST_4504),
 * UnsupportedContentCodingException (REST_4505),
 * UnsupportedMediaTypeException (REST_4501), MalformedPatchException
 * (REST_4507), UnprocessablePatchException (REST_4508),
 * InvalidCursorException (REST_4509). Since 2.0.0 it is an
 * interface: each failure is its own final class (ADR-006), and a catch of
 * this name keeps working.
 *
 * Preconditions: implemented only by the final exceptions of this
 * namespace.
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
 * use KaririCode\RestApi\Exception\RequestRejectedException;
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
 * } catch (RequestRejectedException $e) {
 *     $refused = $e;
 * }
 *
 * assert(isset($refused));
 * // answer with the status and the header fields the failure carries
 * assert($refused->status->code() === 415 && isset($refused->headers['Accept']));
 * ```
 *
 * References: KaririCode Specification 4.8.1 §8.4; ADR-005, ADR-006.
 *
 * @see https://github.com/KaririCode-PHP/exception/blob/main/CODE-BLOCKS.md
 *
 * @api
 */
interface RequestRejectedException extends RestException {}
