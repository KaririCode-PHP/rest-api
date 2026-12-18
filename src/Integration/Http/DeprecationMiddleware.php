<?php

declare(strict_types=1);

namespace KaririCode\RestApi\Integration\Http;

use DateTimeInterface;
use KaririCode\Hateoas\Core\Link\Link;
use KaririCode\Hateoas\Core\Render\LinkHeader;
use KaririCode\RestApi\Core\HttpDate;
use KaririCode\RestApi\Exception\RestConfigurationException;
use Override;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

// ── Middleware: DeprecationMiddleware ────────────────────────────────
// Tells clients that the resources it guards are deprecated, and when
// they stop answering.
// ─────────────────────────────────────────────────────────────────────

/**
 * Marks the responses of the routes it guards as deprecated: `Deprecation`
 * with the date, past or to come (RFC 9745), `Sunset` with the date the
 * resources stop answering when there is one (RFC 8594), and a Link with
 * `rel="deprecation"` to the page that explains the change. A client that
 * reads them moves before the sunset instead of after it. Responses the
 * handler writes carry them; a failure thrown past the middleware is
 * answered by the error boundary without them.
 *
 * Preconditions: a sunset, when given, not before the deprecation (RFC
 * 9745 §3); a policy URI that is a valid link target.
 *
 * Thread-safety: immutable; safe to share.
 *
 * Side effects: none beyond the handler's.
 *
 * Example:
 *
 *     $route->middleware(new DeprecationMiddleware(new DateTimeImmutable('2027-01-01'), sunsetAt: new DateTimeImmutable('2027-07-01'), policy: 'https://developer.example.com/deprecation'));
 *     // Deprecation: @1798761600, Sunset: Thu, 01 Jul 2027 00:00:00 GMT, Link: <https://developer.example.com/deprecation>; rel="deprecation"
 *
 * References: RFC 9745 §2, §3, §4; RFC 8594 §3, §6; RFC 9651 §3.3.7;
 * RFC 8288 §3; ADR-011.
 *
 * @api
 */
final readonly class DeprecationMiddleware implements MiddlewareInterface
{
    /** The Link field value of the policy, when there is one. */
    private ?string $link;

    /**
     * @throws RestConfigurationException 4570 for a sunset before the deprecation
     */
    public function __construct(
        public DateTimeInterface $deprecatedAt,
        public ?DateTimeInterface $sunsetAt = null,
        public ?string $policy = null,
    ) {
        if ($sunsetAt !== null && $sunsetAt < $deprecatedAt) {
            throw RestConfigurationException::sunsetBeforeDeprecation();
        }

        $this->link = $policy === null ? null : (new LinkHeader())->render([new Link(rel: 'deprecation', href: $policy)]);
    }

    #[Override]
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $response = $handler->handle($request)->withHeader('Deprecation', '@' . $this->deprecatedAt->getTimestamp());
        $response = $this->sunsetAt === null ? $response : $response->withHeader('Sunset', HttpDate::write($this->sunsetAt));

        return $this->link === null ? $response : $response->withAddedHeader('Link', $this->link);
    }
}
