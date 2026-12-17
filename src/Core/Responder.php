<?php

declare(strict_types=1);

namespace KaririCode\RestApi\Core;

use DateTimeInterface;
use KaririCode\Hateoas\Core\Render\HalRenderer;
use KaririCode\Hateoas\Core\Render\JsonApiRenderer;
use KaririCode\Hateoas\Core\Resource\Resource;
use KaririCode\Hateoas\Core\Resource\ResourceCollection;
use KaririCode\Http\Core\Factory\HttpFactory;
use KaririCode\Http\Enum\StatusCode;
use KaririCode\RestApi\Enum\Format;
use KaririCode\RestApi\Enum\Outcome;
use KaririCode\RestApi\Exception\PreconditionFailedException;
use KaririCode\RestApi\Exception\RequestRejectedException;
use KaririCode\RestApi\Exception\RestConfigurationException;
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
 * kariricode/hateoas, and writes the response: `Content-Type`, `Vary:
 * Accept`, a strong `ETag` of the content and, when the handler gives it,
 * `Last-Modified`. For a GET or a HEAD, `ok()` evaluates the
 * preconditions of the request against them first, so a client that holds
 * the representation gets 304 with the ETag and Vary it would have had,
 * and an If-Match that does not hold gets 412; a handler that changes the
 * resource checks its preconditions before the change, with
 * `Preconditions::assert()`. `created()` answers 201 with the new resource and its
 * Location. A format the client does not accept is 406, listing the ones
 * the resource has.
 *
 * Preconditions: at least one format, each once.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none; the response is returned, not sent.
 *
 * Example:
 *
 *     $responder = new Responder();
 *     return $responder->ok($request, $order, lastModified: $row->updatedAt);
 *
 * References: RFC 9110 §8.8.2, §8.8.3, §12.1, §12.5.5, §13.2.2, §15.3.2,
 * §15.4.5; ADR-003; ADR-004.
 *
 * @api
 */
final readonly class Responder
{
    private const int JSON = JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION;

    private Negotiator $negotiator;

    /**
     * @param list<Format> $formats in the order the server prefers them
     *
     * @throws RestConfigurationException 4570 for no format, a format given twice, or something else than Format
     */
    public function __construct(
        public array $formats = [Format::Hal, Format::JsonApi, Format::Json],
        private HalRenderer $hal = new HalRenderer(),
        private ResponseFactoryInterface $responses = new HttpFactory(),
        private StreamFactoryInterface $streams = new HttpFactory(),
    ) {
        $offered = [];

        foreach (array_keys($formats) as $key) {
            $offered[] = self::mediaType($formats[$key]);
        }

        if ($offered === [] || !array_is_list($formats) || count(array_unique(array_map(static fn(MediaType $type): string => $type->essence, $offered))) !== count($offered)) {
            throw RestConfigurationException::invalidSetting('formats', 'is a list of Format, at least one, each once');
        }

        $this->negotiator = new Negotiator($offered);
    }

    /**
     * 200 with the representation, or 304 when the request's preconditions
     * say the client holds it.
     *
     * @throws RequestRejectedException 4500 when no format is acceptable, 4506 for a malformed precondition
     * @throws PreconditionFailedException 4520 for a precondition that does not hold
     */
    public function ok(ServerRequestInterface $request, Resource|ResourceCollection $representation, ?DateTimeInterface $lastModified = null): ResponseInterface
    {
        $format = $this->format($request);
        $content = $this->content(format: $format, representation: $representation);
        $tag = EntityTag::ofContent($content);
        $read = in_array(needle: $request->getMethod(), haystack: ['GET', 'HEAD'], strict: true);
        $outcome = $read ? (new Preconditions())->evaluate(request: $request, current: $tag, lastModified: $lastModified) : Outcome::Proceed;

        return match ($outcome) {
            Outcome::NotModified => $this->responses->createResponse(StatusCode::NotModified->code())
                ->withHeader('ETag', $tag->field)
                ->withHeader('Vary', 'Accept'),
            Outcome::PreconditionFailed => throw PreconditionFailedException::failed(),
            default => $this->write(status: StatusCode::Ok, format: $format, content: $content, lastModified: $lastModified),
        };
    }

    /**
     * 201 with the new resource and the URI that identifies it.
     *
     * @throws RequestRejectedException 4500 when no format is acceptable
     */
    public function created(ServerRequestInterface $request, Resource $resource, string $location): ResponseInterface
    {
        $format = $this->format($request);
        $content = $this->content(format: $format, representation: $resource);

        return $this->write(status: StatusCode::Created, format: $format, content: $content, lastModified: null)->withHeader('Location', $location);
    }

    /** @throws RestConfigurationException 4570 for something else than Format */
    private static function mediaType(mixed $format): MediaType
    {
        return $format instanceof Format ? $format->mediaType() : throw RestConfigurationException::invalidSetting('formats', 'is a list of Format');
    }

    /** @throws RequestRejectedException 4500 when the Accept header allows none of the formats */
    private function format(ServerRequestInterface $request): Format
    {
        $accept = $request->hasHeader('Accept') ? $request->getHeaderLine('Accept') : null;
        $chosen = $this->negotiator->negotiate($accept);

        return $chosen === null
            ? throw RequestRejectedException::notAcceptable(array_map(static fn(Format $format): string => $format->value, $this->formats))
            : Format::from($chosen->essence);
    }

    private function content(Format $format, Resource|ResourceCollection $representation): string
    {
        $document = $format === Format::JsonApi ? (new JsonApiRenderer())->render($representation) : $this->hal->render($representation);

        return json_encode($document, self::JSON);
    }

    private function write(StatusCode $status, Format $format, string $content, ?DateTimeInterface $lastModified): ResponseInterface
    {
        $response = $this->responses->createResponse($status->code())
            ->withHeader('Content-Type', $format->value)
            ->withHeader('Vary', 'Accept')
            ->withHeader('ETag', EntityTag::ofContent($content)->field)
            ->withBody($this->streams->createStream($content));

        return $lastModified === null ? $response : $response->withHeader('Last-Modified', HttpDate::write($lastModified));
    }
}
