<?php

declare(strict_types=1);

namespace KaririCode\RestApi\Integration\Http;

use KaririCode\Hateoas\Core\Link\Link;
use KaririCode\Hateoas\Core\Render\LinkHeader;
use KaririCode\Http\Core\Factory\HttpFactory;
use KaririCode\Http\Enum\StatusCode;
use KaririCode\RestApi\Core\Preconditions;
use KaririCode\RestApi\Enum\Outcome;
use KaririCode\RestApi\Exception\PreconditionFailedException;
use KaririCode\RestApi\Exception\RequestRejectedException;
use KaririCode\RestApi\Exception\RestConfigurationException;
use KaririCode\RestApi\ValueObject\EntityTag;
use Override;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Server\RequestHandlerInterface;

// ── Handler: ApiCatalog ──────────────────────────────────────────────
// The API catalog of a host, at /.well-known/api-catalog.
// ─────────────────────────────────────────────────────────────────────

/**
 * Answers `/.well-known/api-catalog` (RFC 9727): a linkset (RFC 9264)
 * whose first entry lists the APIs the host publishes with `item`, and
 * one entry per API with the links that describe it: `service-desc` for
 * the machine-readable description, such as an OpenAPI document,
 * `service-doc` for the documentation people read, `service-meta` and
 * `status` (RFC 8631). A client that knows only the host finds every API
 * and how to call it. The answer is `application/linkset+json` with the
 * RFC 9727 profile, a Link with `rel="api-catalog"` to itself, and a
 * strong ETag; a client that holds it gets 304. HEAD gets the same answer
 * without content. `$link` is that Link value, for other responses that
 * point to the catalog.
 *
 * Preconditions: the catalog URI and the URI of each API are valid link
 * targets; each API maps to a list of Link that are not templated. Route
 * it for GET and HEAD at PATH.
 *
 * Thread-safety: immutable; the document is built once.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Hateoas\Core\Link\Link;
 * use KaririCode\Http\Core\Message\ServerRequest;
 * use KaririCode\RestApi\Integration\Http\ApiCatalog;
 *
 * $catalog = new ApiCatalog('https://api.example.com/.well-known/api-catalog', [
 *     'https://api.example.com/v1' => [
 *         new Link('service-desc', 'https://api.example.com/v1/openapi.json'),
 *     ],
 * ]);
 *
 * $response = $catalog->handle(new ServerRequest('GET', ApiCatalog::PATH));
 *
 * assert($response->getHeaderLine('Content-Type') === ApiCatalog::MEDIA_TYPE);
 * assert(str_contains((string) $response->getBody(), 'service-desc'));
 * ```
 *
 * References: RFC 9727 §2, §3, §4; RFC 9264 §4.2; RFC 8631 §4; RFC 6573
 * §2.1; RFC 8288 §3; RFC 9110 §9.3.2; ADR-011.
 *
 * @api
 */
final readonly class ApiCatalog implements RequestHandlerInterface
{
    /** Where the catalog lives (RFC 9727 §2). */
    public const string PATH = '/.well-known/api-catalog';

    /** The media type of the catalog, with the profile RFC 9727 §4.2 names. */
    public const string MEDIA_TYPE = 'application/linkset+json; profile="https://www.rfc-editor.org/info/rfc9727"';

    private const int JSON = JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE;

    /** The Link field value that points to the catalog. */
    public string $link;

    private string $document;

    /**
     * @param string                    $catalog the URI of the catalog itself
     * @param array<string, list<Link>> $apis    the URI of each API, and the links that describe it
     *
     * @throws RestConfigurationException 4570 for APIs that are not a map of lists of Link, or a templated one
     */
    public function __construct(
        public string $catalog,
        public array $apis,
        private ResponseFactoryInterface $responses = new HttpFactory(),
        private StreamFactoryInterface $streams = new HttpFactory(),
    ) {
        $items = [];
        $entries = [];

        foreach (array_keys($apis) as $api) {
            $items[] = self::target(new Link(rel: 'item', href: self::uri($api)));
            $entries[] = self::entry(api: self::uri($api), links: $apis[$api]);
        }

        $this->link = (new LinkHeader())->render([new Link(rel: 'api-catalog', href: $catalog)]);
        $this->document = json_encode(['linkset' => [['anchor' => $catalog, 'item' => $items], ...$entries]], self::JSON);
    }

    /**
     * @throws RequestRejectedException 4506 for a malformed precondition
     * @throws PreconditionFailedException 4520 for an If-Match that does not hold
     */
    #[Override]
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $tag = EntityTag::ofContent($this->document);
        $outcome = (new Preconditions())->evaluate(request: $request, current: $tag);

        if ($outcome === Outcome::PreconditionFailed) {
            throw PreconditionFailedException::failed();
        }

        $response = $this->responses->createResponse(($outcome === Outcome::NotModified ? StatusCode::NotModified : StatusCode::Ok)->code())
            ->withHeader('ETag', $tag->field)
            ->withHeader('Link', $this->link);

        if ($outcome === Outcome::NotModified) {
            return $response;
        }

        $response = $response->withHeader('Content-Type', self::MEDIA_TYPE);

        return $request->getMethod() === 'HEAD' ? $response : $response->withBody($this->streams->createStream($this->document));
    }

    /** @throws RestConfigurationException 4570 for a key that is no URI */
    private static function uri(mixed $api): string
    {
        return is_string($api) ? $api : throw RestConfigurationException::catalogNotLinks();
    }

    /**
     * The linkset entry of one API: its anchor and its links, grouped by
     * relation.
     *
     * @return array<string, string|list<array<string, string|list<string>>>>
     *
     * @throws RestConfigurationException 4570 for something else than a list of Link, or a templated one
     */
    private static function entry(string $api, mixed $links): array
    {
        if (!is_array($links) || !array_is_list($links)) {
            throw RestConfigurationException::catalogNotLinks();
        }

        $relations = [];

        foreach (array_keys($links) as $key) {
            $link = self::link($links[$key]);
            $relations[$link->rel][] = self::target($link);
        }

        return ['anchor' => $api, ...$relations];
    }

    /** @throws RestConfigurationException 4570 for something else than a Link that is not templated */
    private static function link(mixed $link): Link
    {
        return $link instanceof Link && !$link->templated ? $link : throw RestConfigurationException::catalogNotLinks();
    }

    /**
     * The target object of a link in a linkset (RFC 9264 §4.2.4).
     *
     * @return array<string, string|list<string>>
     */
    private static function target(Link $link): array
    {
        $attributes = ['type' => $link->type, 'title' => $link->title, 'hreflang' => $link->hreflang === null ? null : [$link->hreflang]];

        return ['href' => $link->href, ...array_filter($attributes, static fn(string|array|null $value): bool => $value !== null)];
    }
}
