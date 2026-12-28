<?php

declare(strict_types=1);

namespace KaririCode\RestApi\Core;

use DateTimeInterface;
use KaririCode\RestApi\Enum\Outcome;
use KaririCode\RestApi\Exception\PreconditionFailedException;
use KaririCode\RestApi\Exception\PreconditionRequiredException;
use KaririCode\RestApi\Exception\RequestRejectedException;
use KaririCode\RestApi\ValueObject\EntityTag;
use KaririCode\RestApi\ValueObject\EntityTags;
use Psr\Http\Message\ServerRequestInterface;

// ── Service: Preconditions ───────────────────────────────────────────
// Evaluates If-Match, If-Unmodified-Since, If-None-Match and If-Modified-Since.
// ─────────────────────────────────────────────────────────────────────

/**
 * Evaluates the preconditions of a request against the current entity tag
 * and modification date of the resource, in the order RFC 9110 §13.2.2
 * sets: If-Match, strongly, else If-Unmodified-Since; then If-None-Match,
 * weakly, else If-Modified-Since for GET and HEAD. A null tag is a
 * resource without a current representation. Dates compare to the
 * second, an HTTP date's resolution; a date that does not parse is
 * ignored. With `requireForUnsafe`, a PUT, PATCH or DELETE that carries no
 * If-Match, If-None-Match or valid If-Unmodified-Since needs one (428). Only
 * an If-Match with the tag the client read keeps it from overwriting a newer
 * version: an If-None-Match with another tag proceeds. `assert()` is the guard a
 * handler calls before it changes the resource. A method compares as
 * sent, since methods are case-sensitive (RFC 9110 §9.1).
 *
 * Preconditions: pass the tag and the date of the current version of the
 * resource. The check is not a lock: when two changes may run at once, the
 * write itself compares the version.
 *
 * Thread-safety: immutable.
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
 * $request = new ServerRequest('PUT', '/orders/7', ['If-Match' => '"v4"']);
 * $preconditions = new Preconditions(requireForUnsafe: true);
 *
 * // the client read version 4, the order is now at version 5
 * $outcome = $preconditions->evaluate($request, new EntityTag('v5'));
 *
 * assert($outcome === Outcome::PreconditionFailed);
 * ```
 *
 * References: RFC 9110 §9.1, §13.1, §13.2.2; RFC 6585 §3; ADR-003.
 *
 * @api
 */
final readonly class Preconditions
{
    private const array CHANGING = ['PUT', 'PATCH', 'DELETE'];

    public function __construct(public bool $requireForUnsafe = false) {}

    /**
     * What the preconditions decide for the request.
     *
     * @throws RequestRejectedException 4506 for an If-Match or If-None-Match out of the grammar
     */
    public function evaluate(ServerRequestInterface $request, ?EntityTag $current, ?DateTimeInterface $lastModified = null): Outcome
    {
        $method = $request->getMethod();
        $first = self::firstStep(request: $request, current: $current, lastModified: $lastModified);

        if ($first !== null) {
            return $first;
        }

        $second = self::secondStep(request: $request, current: $current, lastModified: $lastModified);

        if ($second !== null) {
            return in_array(needle: $method, haystack: ['GET', 'HEAD'], strict: true) ? $second : Outcome::PreconditionFailed;
        }

        $conditional = $request->hasHeader('If-Match') || $request->hasHeader('If-None-Match') || HttpDate::read($request->getHeaderLine('If-Unmodified-Since')) !== null;

        return $this->requireForUnsafe && !$conditional && in_array(needle: $method, haystack: self::CHANGING, strict: true) ? Outcome::PreconditionRequired : Outcome::Proceed;
    }

    /**
     * Throws unless the request may proceed: the guard of a handler that
     * changes the resource.
     *
     * @throws PreconditionFailedException 4520 for a precondition that does not hold
     * @throws RequestRejectedException 4504 for a required precondition the request lacks, 4506 for a malformed one
     */
    public function assert(ServerRequestInterface $request, ?EntityTag $current, ?DateTimeInterface $lastModified = null): void
    {
        match ($this->evaluate(request: $request, current: $current, lastModified: $lastModified)) {
            Outcome::Proceed, Outcome::NotModified => null,
            Outcome::PreconditionFailed => throw PreconditionFailedException::failed(),
            Outcome::PreconditionRequired => throw PreconditionRequiredException::ifMatchMissing(),
        };
    }

    /** Steps 1 and 2: If-Match, else If-Unmodified-Since; a failure, or null to go on. */
    private static function firstStep(ServerRequestInterface $request, ?EntityTag $current, ?DateTimeInterface $lastModified): ?Outcome
    {
        if ($request->hasHeader('If-Match')) {
            return EntityTags::read(name: 'If-Match', field: $request->getHeaderLine('If-Match'))->matches(current: $current, weakly: false) ? null : Outcome::PreconditionFailed;
        }

        $since = HttpDate::read($request->getHeaderLine('If-Unmodified-Since'));

        return $since !== null && $lastModified !== null && $lastModified->getTimestamp() > $since->getTimestamp() ? Outcome::PreconditionFailed : null;
    }

    /** Steps 3 and 4: If-None-Match, else If-Modified-Since for GET and HEAD; NotModified, or null to go on. */
    private static function secondStep(ServerRequestInterface $request, ?EntityTag $current, ?DateTimeInterface $lastModified): ?Outcome
    {
        if ($request->hasHeader('If-None-Match')) {
            return EntityTags::read(name: 'If-None-Match', field: $request->getHeaderLine('If-None-Match'))->matches(current: $current, weakly: true) ? Outcome::NotModified : null;
        }

        $safe = in_array(needle: $request->getMethod(), haystack: ['GET', 'HEAD'], strict: true);
        $since = $safe ? HttpDate::read($request->getHeaderLine('If-Modified-Since')) : null;

        return $since !== null && $lastModified !== null && $lastModified->getTimestamp() <= $since->getTimestamp() ? Outcome::NotModified : null;
    }
}
