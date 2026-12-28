<?php

declare(strict_types=1);

namespace KaririCode\RestApi\Core;

use DateTimeInterface;
use KaririCode\Hateoas\Core\Render\HalFormsRenderer;
use KaririCode\Hateoas\Core\Render\HalRenderer;
use KaririCode\Hateoas\Core\Render\JsonApiRenderer;
use KaririCode\Hateoas\Core\Resource\Resource;
use KaririCode\Hateoas\Core\Resource\ResourceCollection;
use KaririCode\Http\Core\Factory\HttpFactory;
use KaririCode\Http\Enum\StatusCode;
use KaririCode\RestApi\Enum\Format;
use KaririCode\RestApi\Enum\Outcome;
use KaririCode\RestApi\Exception\NotAcceptableException;
use KaririCode\RestApi\Exception\PreconditionFailedException;
use KaririCode\RestApi\Exception\RequestRejectedException;
use KaririCode\RestApi\Exception\RestConfigurationException;
use KaririCode\RestApi\ValueObject\CachePolicy;
use KaririCode\RestApi\ValueObject\EntityTag;
use KaririCode\RestApi\ValueObject\MediaType;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamFactoryInterface;

// ── Service: Responder ───────────────────────────────────────────────
// Writes a resource or a collection as the response the client asked for.
// ─────────────────────────────────────────────────────────────────────

/**
 * Negotiates the format from the Accept header, renders the resource with
 * kariricode/hateoas (HAL; HAL-FORMS with the forms of the resource, under
 * the HAL media type when it has none; JSON:API; JSON), and writes the
 * response: `Content-Type`, `Vary:
 * Accept`, a strong `ETag` of the content and, when the handler gives
 * them, `Last-Modified` and the `Cache-Control` of a CachePolicy. For a
 * GET or a HEAD, `ok()` evaluates the preconditions of the request against
 * them first, so a client that holds the representation gets 304 with the
 * ETag, Vary and Cache-Control it would have had, and an If-Match that
 * does not hold gets 412; a handler that changes the resource checks its
 * preconditions before the change, with `Preconditions::assert()`.
 * `created()` answers 201 with the new resource and its Location,
 * `accepted()` 202 with the status of work still running and the URI of
 * its monitor, `noContent()` 204. A format the client does not accept is
 * 406, listing the ones the resource has.
 *
 * Preconditions: at least one format, each once.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none; the response is returned, not sent.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Hateoas\Core\Link\Link;
 * use KaririCode\Hateoas\Core\Resource\Resource;
 * use KaririCode\Http\Core\Message\ServerRequest;
 * use KaririCode\RestApi\Core\Responder;
 * use KaririCode\RestApi\ValueObject\CachePolicy;
 *
 * $request = new ServerRequest('GET', '/orders/7', ['Accept' => 'application/hal+json']);
 * $order = new Resource(['total' => 120.5], [new Link('self', '/orders/7')]);
 *
 * $response = (new Responder())->ok($request, $order, cache: CachePolicy::revalidate());
 *
 * assert($response->getStatusCode() === 200 && $response->hasHeader('ETag'));
 * assert($response->getHeaderLine('Content-Type') === 'application/hal+json');
 * ```
 *
 * References: RFC 9110 §8.7, §8.8.2, §8.8.3, §10.2.3, §12.1, §12.5.5,
 * §13.2.2, §15.3.2, §15.3.3, §15.3.5, §15.4.5; RFC 9111 §5.2; ADR-003;
 * ADR-004; ADR-008; ADR-012.
 *
 * @api
 */
final readonly class Responder
{
    private const int JSON = JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION;

    private Negotiator $negotiator;

    private HalFormsRenderer $halForms;

    /**
     * @param list<Format> $formats in the order the server prefers them
     *
     * @throws RestConfigurationException 4570 for no format, a format given twice, or something else than Format
     */
    public function __construct(
        public array $formats = [Format::Hal, Format::HalForms, Format::JsonApi, Format::Json],
        private HalRenderer $hal = new HalRenderer(),
        private ResponseFactoryInterface $responses = new HttpFactory(),
        private StreamFactoryInterface $streams = new HttpFactory(),
    ) {
        $offered = [];

        foreach (array_keys($formats) as $key) {
            $offered[] = self::mediaType($formats[$key]);
        }

        if ($offered === [] || !array_is_list($formats) || count(array_unique(array_map(static fn(MediaType $type): string => $type->essence, $offered))) !== count($offered)) {
            throw RestConfigurationException::formatsNotFormats();
        }

        $this->negotiator = new Negotiator($offered);
        $this->halForms = new HalFormsRenderer($this->hal);
    }

    /**
     * 200 with the representation, or 304 when the request's preconditions
     * say the client holds it; both carry the cache policy, when given.
     *
     * @throws RequestRejectedException 4500 when no format is acceptable, 4506 for a malformed precondition
     * @throws PreconditionFailedException 4520 for a precondition that does not hold
     */
    public function ok(ServerRequestInterface $request, Resource|ResourceCollection $representation, ?DateTimeInterface $lastModified = null, ?CachePolicy $cache = null): ResponseInterface
    {
        $format = $this->format($request);
        $content = $this->content(format: $format, representation: $representation);
        $tag = EntityTag::ofContent($content);
        $read = in_array(needle: $request->getMethod(), haystack: ['GET', 'HEAD'], strict: true);
        $outcome = $read ? (new Preconditions())->evaluate(request: $request, current: $tag, lastModified: $lastModified) : Outcome::Proceed;

        $response = match ($outcome) {
            Outcome::NotModified => $this->responses->createResponse(StatusCode::NotModified->code())
                ->withHeader('ETag', $tag->field)
                ->withHeader('Vary', 'Accept'),
            Outcome::PreconditionFailed => throw PreconditionFailedException::failed(),
            default => self::dated(response: $this->write(status: StatusCode::Ok, type: $this->type(format: $format, representation: $representation), content: $content), lastModified: $lastModified),
        };

        return self::cached(response: $response, cache: $cache);
    }

    /**
     * 201 with the new resource and the URI that identifies it.
     *
     * @throws RequestRejectedException 4500 when no format is acceptable
     */
    public function created(ServerRequestInterface $request, Resource $resource, string $location, ?CachePolicy $cache = null): ResponseInterface
    {
        $format = $this->format($request);
        $content = $this->content(format: $format, representation: $resource);
        $response = $this->write(status: StatusCode::Created, type: $this->type(format: $format, representation: $resource), content: $content)->withHeader('Location', $location);

        return self::cached(response: $response, cache: $cache);
    }

    /**
     * 202: the request is accepted and its work goes on after the
     * response. The content is the status of that work; the monitor is the
     * URI where the client follows it, written as Location and as the
     * Content-Location of that status, with Retry-After in seconds when
     * the handler knows when to ask again.
     *
     * @throws RequestRejectedException 4500 when no format is acceptable
     * @throws RestConfigurationException 4570 for a negative Retry-After
     */
    public function accepted(ServerRequestInterface $request, Resource $status, string $monitor, ?int $retryAfter = null): ResponseInterface
    {
        if ($retryAfter !== null && $retryAfter < 0) {
            throw RestConfigurationException::retryAfterNegative();
        }

        $format = $this->format($request);
        $response = $this->write(status: StatusCode::Accepted, type: $this->type(format: $format, representation: $status), content: $this->content(format: $format, representation: $status))
            ->withHeader('Location', $monitor)
            ->withHeader('Content-Location', $monitor);

        return $retryAfter === null ? $response : $response->withHeader('Retry-After', (string) $retryAfter);
    }

    /**
     * 204: the request succeeded and there is no content; the ETag of the
     * resource's new representation, when the handler gives it.
     */
    public function noContent(?EntityTag $tag = null): ResponseInterface
    {
        $response = $this->responses->createResponse(StatusCode::NoContent->code());

        return $tag === null ? $response : $response->withHeader('ETag', $tag->field);
    }

    /** @throws RestConfigurationException 4570 for something else than Format */
    private static function mediaType(mixed $format): MediaType
    {
        return $format instanceof Format ? $format->mediaType() : throw RestConfigurationException::formatsNotFormats();
    }

    /** @throws RequestRejectedException 4500 when the Accept header allows none of the formats */
    private function format(ServerRequestInterface $request): Format
    {
        $accept = $request->hasHeader('Accept') ? $request->getHeaderLine('Accept') : null;
        $chosen = $this->negotiator->negotiate($accept);

        return $chosen === null
            ? throw NotAcceptableException::noneAccepted(array_map(static fn(Format $format): string => $format->value, $this->formats))
            : Format::from($chosen->essence);
    }

    private function content(Format $format, Resource|ResourceCollection $representation): string
    {
        $document = match ($format) {
            Format::JsonApi => (new JsonApiRenderer())->render($representation),
            Format::HalForms => $this->halForms->render($representation),
            default => $this->hal->render($representation),
        };

        return json_encode($document, self::JSON);
    }

    /**
     * The Content-Type of the format: HAL for a representation without
     * forms when HAL-FORMS was asked for, since HAL-FORMS requires
     * `_templates` and a client ignores a HAL-FORMS document without it.
     */
    private function type(Format $format, Resource|ResourceCollection $representation): string
    {
        return $format === Format::HalForms ? $this->halForms->mediaType($representation) : $format->value;
    }

    private static function dated(ResponseInterface $response, ?DateTimeInterface $lastModified): ResponseInterface
    {
        return $lastModified === null ? $response : $response->withHeader('Last-Modified', HttpDate::write($lastModified));
    }

    private static function cached(ResponseInterface $response, ?CachePolicy $cache): ResponseInterface
    {
        return $cache === null ? $response : $response->withHeader('Cache-Control', $cache->field);
    }

    private function write(StatusCode $status, string $type, string $content): ResponseInterface
    {
        return $this->responses->createResponse($status->code())
            ->withHeader('Content-Type', $type)
            ->withHeader('Vary', 'Accept')
            ->withHeader('ETag', EntityTag::ofContent($content)->field)
            ->withBody($this->streams->createStream($content));
    }
}
