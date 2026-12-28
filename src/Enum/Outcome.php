<?php

declare(strict_types=1);

namespace KaririCode\RestApi\Enum;

// ── Enum: Outcome ────────────────────────────────────────────────────
// What the preconditions of a request decide.
// ─────────────────────────────────────────────────────────────────────

/**
 * The result of evaluating the preconditions of a request (RFC 9110
 * §13.2.2): perform the method, answer 304 for a GET or a HEAD whose
 * representation the client already has, answer 412 for a precondition
 * that does not hold, or answer 428 when the API requires a precondition
 * the request does not carry (RFC 6585 §3).
 *
 * Preconditions: none.
 *
 * Thread-safety: an enum.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Http\Core\Message\ServerRequest;
 * use KaririCode\RestApi\Core\Preconditions;
 * use KaririCode\RestApi\Enum\Outcome;
 * use KaririCode\RestApi\ValueObject\EntityTag;
 *
 * $request = new ServerRequest('GET', '/orders/7', ['If-None-Match' => '"v5"']);
 *
 * $outcome = (new Preconditions())->evaluate($request, new EntityTag('v5'));
 *
 * assert($outcome === Outcome::NotModified);   // answer 304
 * ```
 *
 * References: RFC 9110 §13.2.2; RFC 6585 §3; ADR-003.
 *
 * @api
 */
enum Outcome
{
    case Proceed;
    case NotModified;
    case PreconditionFailed;
    case PreconditionRequired;
}
