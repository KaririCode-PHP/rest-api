<?php

declare(strict_types=1);

namespace KaririCode\RestApi\Core;

use KaririCode\RestApi\Exception\MalformedContentException;
use KaririCode\RestApi\Exception\RequestRejectedException;
use KaririCode\RestApi\Exception\RestConfigurationException;
use KaririCode\RestApi\Exception\UnsupportedMediaTypeException;
use KaririCode\RestApi\ValueObject\MediaType;
use Psr\Http\Message\ServerRequestInterface;

// ── Service: JsonBody ────────────────────────────────────────────────
// Reads the JSON content of a request, within limits.
// ─────────────────────────────────────────────────────────────────────

/**
 * Reads the content of a request as a JSON object or array, the way an API
 * takes a resource: its media type must be one the reader accepts
 * (`application/json`, and any `application/*+json` with
 * `structuredSuffix`), in UTF-8, without a content coding; it may not
 * pass `maxBytes`, whatever Content-Length says, nor nest arrays and
 * objects deeper than `maxDepth`, the root counted; it must parse. An
 * integer beyond PHP's range is read as a string rather than rounded.
 * JSON:API content (`application/vnd.api+json`) takes no parameter but
 * `ext` and `profile`, and no extension, since the reader applies none.
 * The request is refused with the status that names the mistake: 415, 413
 * or 400.
 *
 * Preconditions: limits of 1 or more, and media types that parse.
 *
 * Thread-safety: immutable; it reads the request's stream from the start.
 *
 * Side effects: reads, and rewinds when it can, the body stream.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Http\Core\Factory\HttpFactory;
 * use KaririCode\Http\Core\Message\ServerRequest;
 * use KaririCode\RestApi\Core\JsonBody;
 *
 * $request = new ServerRequest(
 *     'POST',
 *     '/orders',
 *     ['Content-Type' => 'application/json'],
 *     (new HttpFactory())->createStream('{"customer":3,"total":120.5}'),
 * );
 *
 * $order = (new JsonBody(maxBytes: 65_536))->read($request);
 *
 * assert($order === ['customer' => 3, 'total' => 120.5]);
 * ```
 *
 * References: RFC 8259 §8.1, §9; RFC 6839 §3.1; RFC 9110 §8.3, §8.4,
 * §15.5.14, §15.5.16; JSON:API 1.1, "Content Negotiation"; ADR-003;
 * ADR-009.
 *
 * @api
 */
final readonly class JsonBody
{
    /** The media type of JSON:API, and the only parameters it takes. */
    private const string JSON_API = 'application/vnd.api+json';

    private const array JSON_API_PARAMETERS = ['ext', 'profile'];

    /** @var list<MediaType> */
    private array $accepted;

    private Content $content;

    /**
     * @param list<string> $mediaTypes the media types the reader accepts
     *
     * @throws RestConfigurationException 4570 for a limit below 1, or a media type that does not parse
     */
    public function __construct(
        public int $maxBytes = 1_048_576,
        public int $maxDepth = 64,
        public array $mediaTypes = ['application/json'],
        public bool $structuredSuffix = true,
    ) {
        if ($maxBytes < 1 || $maxDepth < 1 || $maxDepth > 512) {
            throw RestConfigurationException::jsonBodyLimits();
        }

        $this->content = new Content(maxBytes: $maxBytes, maxDepth: $maxDepth);

        $accepted = [];

        foreach (array_keys($mediaTypes) as $key) {
            $accepted[] = self::mediaType($mediaTypes[$key]);
        }

        $this->accepted = $accepted;

        if ($accepted === [] || !array_is_list($mediaTypes)) {
            throw RestConfigurationException::mediaTypesNotMediaTypes();
        }
    }

    /**
     * The content, decoded.
     *
     * @return array<array-key, mixed>
     *
     * @throws RequestRejectedException 4501 for another media type or charset, 4505 for a content coding, 4502 for content beyond maxBytes, 4503 for content that is not a JSON object or array within maxDepth
     */
    public function read(ServerRequestInterface $request): array
    {
        Content::assertIdentity($request);

        $type = MediaType::parse($request->getHeaderLine('Content-Type'));

        if ($type !== null && $type->essence === self::JSON_API && $this->takes($type) && !self::plainJsonApi($type)) {
            throw UnsupportedMediaTypeException::jsonApiParameters();
        }

        if (!$this->accepts($type)) {
            throw UnsupportedMediaTypeException::notAccepted(array_map(static fn(MediaType $type): string => $type->essence, $this->accepted));
        }

        return self::container($this->content->decode($this->content->text($request), objects: false));
    }

    /** @throws RestConfigurationException 4570 for something else than a media type */
    private static function mediaType(mixed $type): MediaType
    {
        return (is_string($type) ? MediaType::parse($type) : null) ?? throw RestConfigurationException::mediaTypesNotMediaTypes();
    }

    /** Whether JSON:API content names no parameter but ext and profile, and no extension. */
    private static function plainJsonApi(MediaType $type): bool
    {
        return array_diff(array_keys($type->parameters), self::JSON_API_PARAMETERS) === [] && trim($type->parameters['ext'] ?? '') === '';
    }

    private function accepts(?MediaType $type): bool
    {
        if ($type === null || strtolower($type->parameters['charset'] ?? 'utf-8') !== 'utf-8') {
            return false;
        }

        return $this->takes($type);
    }

    /** Whether the reader takes the type: one it names or, with the suffix, any `application/*+json`. */
    private function takes(MediaType $type): bool
    {
        $named = array_any($this->accepted, static fn(MediaType $accepted): bool => $accepted->essence === $type->essence);
        $suffixed = $this->structuredSuffix && $type->type === 'application' && str_ends_with($type->subtype, '+json');

        return $named || $suffixed;
    }

    /**
     * @return array<array-key, mixed>
     *
     * @throws RequestRejectedException 4503 for a scalar
     */
    private static function container(mixed $value): array
    {
        return is_array($value) ? $value : throw MalformedContentException::notObjectOrArray();
    }
}
