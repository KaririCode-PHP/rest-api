<?php

declare(strict_types=1);

namespace KaririCode\RestApi\Core;

use KaririCode\Hateoas\Core\Read\JsonApiReader;
use KaririCode\Hateoas\Core\Resource\Resource;
use KaririCode\Hateoas\Exception\HateoasException;
use KaririCode\RestApi\Exception\MalformedContentException;
use KaririCode\RestApi\Exception\RequestRejectedException;
use KaririCode\RestApi\Exception\RestConfigurationException;
use KaririCode\RestApi\Exception\UnsupportedMediaTypeException;
use KaririCode\RestApi\ValueObject\MediaType;
use Psr\Http\Message\ServerRequestInterface;

// ── Service: JsonApiBody ─────────────────────────────────────────────
// Reads the JSON:API document a request carries, as resources.
// ─────────────────────────────────────────────────────────────────────

/**
 * Reads the content of a request as a JSON:API 1.1 document and gives the
 * resources it holds, as kariricode/hateoas's `JsonApiReader` reads them:
 * `resource()` the one resource object a POST or a PATCH sends, with its
 * attributes as state and its relationships as embedded resources;
 * `resources()` an array of them. The media type must be
 * `application/vnd.api+json` with no parameter but `ext` and `profile`,
 * and no extension, since the reader applies none (JSON:API 1.1 asks a
 * server for 415 then); no content coding; no more than `maxBytes`,
 * whatever Content-Length says; arrays and objects no deeper than
 * `maxDepth`, the root counted; and it must parse. A document whose members
 * break the rules of JSON:API is refused by the reader with HA_4445, a
 * Protocol failure answered with 400.
 *
 * Preconditions: limits of 1 or more, `maxDepth` at most 512.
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
 * use KaririCode\RestApi\Core\JsonApiBody;
 *
 * $request = new ServerRequest(
 *     'POST',
 *     '/orders',
 *     ['Content-Type' => 'application/vnd.api+json'],
 *     (new HttpFactory())->createStream('{"data":{"type":"orders","attributes":{"total":120.5}}}'),
 * );
 *
 * $order = (new JsonApiBody())->resource($request);
 *
 * assert($order->type === 'orders' && $order->state['total'] === 120.5);
 * ```
 *
 * References: JSON:API 1.1, "Content Negotiation", "Document Structure",
 * "Creating Resources", "Updating Resources"; RFC 9110 §15.5.16; ADR-009;
 * ADR-012.
 *
 * @api
 */
final readonly class JsonApiBody
{
    /** The media type of a JSON:API document. */
    public const string MEDIA_TYPE = 'application/vnd.api+json';

    /** The parameters JSON:API's media type takes. */
    private const array PARAMETERS = ['ext', 'profile'];

    private Content $content;

    /**
     * @throws RestConfigurationException 4570 for a limit below 1, or a depth above 512
     */
    public function __construct(
        public int $maxBytes = 1_048_576,
        public int $maxDepth = 64,
        private JsonApiReader $reader = new JsonApiReader(),
    ) {
        if ($maxBytes < 1 || $maxDepth < 1 || $maxDepth > 512) {
            throw RestConfigurationException::jsonBodyLimits();
        }

        $this->content = new Content(maxBytes: $maxBytes, maxDepth: $maxDepth);
    }

    /**
     * The resource object of the document's primary data.
     *
     * @throws RequestRejectedException 4501 for another media type, parameters or an extension, 4505 for a content coding, 4502 for content beyond maxBytes, 4503 for content that is not JSON within maxDepth
     * @throws HateoasException 4445 for a document without one resource object, or with one out of the rules of JSON:API
     */
    public function resource(ServerRequestInterface $request): Resource
    {
        return $this->reader->resource($this->document($request));
    }

    /**
     * The resource objects of the document's primary data, in order.
     *
     * @return list<Resource>
     *
     * @throws RequestRejectedException 4501 for another media type, parameters or an extension, 4505 for a content coding, 4502 for content beyond maxBytes, 4503 for content that is not JSON within maxDepth
     * @throws HateoasException 4445 for a document without an array of resource objects, or with one out of the rules of JSON:API
     */
    public function resources(ServerRequestInterface $request): array
    {
        return $this->reader->resources($this->document($request));
    }

    /**
     * @return array<array-key, mixed>
     *
     * @throws RequestRejectedException 4501, 4505, 4502 or 4503
     */
    private function document(ServerRequestInterface $request): array
    {
        Content::assertIdentity($request);

        $type = MediaType::parse($request->getHeaderLine('Content-Type'));

        if ($type === null || $type->essence !== self::MEDIA_TYPE) {
            throw UnsupportedMediaTypeException::notAccepted([self::MEDIA_TYPE]);
        }

        if (array_diff(array_keys($type->parameters), self::PARAMETERS) !== [] || trim($type->parameters['ext'] ?? '') !== '') {
            throw UnsupportedMediaTypeException::jsonApiParameters();
        }

        return self::container($this->content->decode($this->content->text($request), objects: false));
    }

    /**
     * @return array<array-key, mixed>
     *
     * @throws MalformedContentException 4503 for a value that is not an object or an array
     */
    private static function container(mixed $value): array
    {
        return is_array($value) ? $value : throw MalformedContentException::notObjectOrArray();
    }
}
