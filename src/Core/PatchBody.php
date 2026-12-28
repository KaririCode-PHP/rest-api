<?php

declare(strict_types=1);

namespace KaririCode\RestApi\Core;

use KaririCode\RestApi\Enum\PatchFormat;
use KaririCode\RestApi\Exception\PatchConflictException;
use KaririCode\RestApi\Exception\RequestRejectedException;
use KaririCode\RestApi\Exception\RestConfigurationException;
use KaririCode\RestApi\Exception\UnprocessablePatchException;
use KaririCode\RestApi\Exception\UnsupportedMediaTypeException;
use KaririCode\RestApi\ValueObject\MediaType;
use Psr\Http\Message\ServerRequestInterface;
use stdClass;

// ── Service: PatchBody ───────────────────────────────────────────────
// Reads the patch document of a PATCH and applies it to the resource.
// ─────────────────────────────────────────────────────────────────────

/**
 * Reads the content of a PATCH as one of the patch formats the API takes,
 * by its Content-Type, and applies it to the resource the handler holds:
 * a JSON Merge Patch is merged into it (RFC 7396), a JSON Patch runs its
 * operations on it (RFC 6902). The content is read as JsonBody reads it:
 * in UTF-8, without a content coding, within `maxBytes` and `maxDepth`;
 * its objects stay objects, since a merge patch tells `{}`, which changes
 * nothing, from `[]`, which replaces. The resource is held as json_decode
 * reads it with associative arrays; the result is too. The handler checks
 * the rules of the resource on the result before it stores it.
 *
 * A Content-Type of another format is 415 with Accept-Patch; a document
 * that does not parse is 400; a JSON Patch the resource does not allow is
 * 409; a result that is not an object or array is 422 (RFC 5789 §2.2), and
 * so is a JSON Patch whose operations ask for more than its size allows
 * (JsonPatch). The formats, for Accept-Patch in an OPTIONS answer, are
 * `mediaTypes`.
 *
 * Preconditions: a list of PatchFormat, at least one, each once; limits
 * as JsonBody's.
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
 * use KaririCode\RestApi\Core\PatchBody;
 *
 * $request = new ServerRequest(
 *     'PATCH',
 *     '/orders/7',
 *     ['Content-Type' => 'application/merge-patch+json'],
 *     (new HttpFactory())->createStream('{"status":"paid","note":null}'),
 * );
 *
 * $order = (new PatchBody())->apply($request, ['status' => 'open', 'note' => 'gift', 'total' => 90]);
 *
 * assert($order === ['status' => 'paid', 'total' => 90]);
 * ```
 *
 * References: RFC 5789 §2, §2.2, §3.1; RFC 7396 §2, §3; RFC 6902; RFC
 * 6901; RFC 9110 §15.5.16; ADR-010.
 *
 * @api
 */
final readonly class PatchBody
{
    /** What the copies of a JSON Patch may take at least, in bytes, so that a small maxBytes does not refuse to copy a member of the resource. */
    private const int LEAST_COPIED = 1_048_576;

    /** @var list<string> the media types of the formats, in the order given: the value of Accept-Patch */
    public array $mediaTypes;

    private Content $content;

    /**
     * @param list<PatchFormat> $formats the patch formats the API takes
     *
     * @throws RestConfigurationException 4570 for a limit out of range, or formats that are not a list of PatchFormat each once
     */
    public function __construct(
        public array $formats = [PatchFormat::Merge, PatchFormat::Json],
        public int $maxBytes = 1_048_576,
        public int $maxDepth = 64,
    ) {
        if ($maxBytes < 1 || $maxDepth < 1 || $maxDepth > 512) {
            throw RestConfigurationException::patchBodyLimits();
        }

        $mediaTypes = [];

        foreach (array_keys($formats) as $key) {
            $mediaTypes[] = self::mediaType($formats[$key]);
        }

        if ($mediaTypes === [] || !array_is_list($formats) || count(array_unique($mediaTypes)) !== count($mediaTypes)) {
            throw RestConfigurationException::patchFormatsNotPatchFormats();
        }

        $this->mediaTypes = $mediaTypes;
        $this->content = new Content(maxBytes: $maxBytes, maxDepth: $maxDepth);
    }

    /**
     * The resource after the patch the request carries.
     *
     * @param array<array-key, mixed> $target the resource as it is
     *
     * @return array<array-key, mixed>
     *
     * @throws RequestRejectedException 4505 for a content coding, 4501 for another media type or charset, 4502 for content beyond maxBytes, 4503 for content that is not JSON within maxDepth, 4507 for a JSON Patch out of its grammar, 4508 for a result that is not an object or array, or a JSON Patch beyond the limits of its work
     * @throws PatchConflictException 4521 for a JSON Patch the resource does not allow
     */
    public function apply(ServerRequestInterface $request, array $target): array
    {
        Content::assertIdentity($request);

        $format = $this->format($request);

        return self::container($this->patch(format: $format, target: $target, document: $this->content->decode($this->content->text($request), objects: true)));
    }

    /** @throws RestConfigurationException 4570 for something else than PatchFormat */
    private static function mediaType(mixed $format): string
    {
        return $format instanceof PatchFormat ? $format->value : throw RestConfigurationException::patchFormatsNotPatchFormats();
    }

    /**
     * @param array<array-key, mixed> $target
     *
     * @throws RequestRejectedException 4507 for a JSON Patch out of its grammar, 4508 for one beyond the limits of its work
     * @throws PatchConflictException 4521 for a JSON Patch the resource does not allow
     */
    private function patch(PatchFormat $format, array $target, mixed $document): mixed
    {
        return $format === PatchFormat::Merge
            ? self::merge(target: $target, patch: $document)
            : (new JsonPatch(maxCopied: max($this->maxBytes, self::LEAST_COPIED)))->apply(document: $target, patch: $document);
    }

    /**
     * @return array<array-key, mixed>
     *
     * @throws RequestRejectedException 4508 for a result that is not an object or array
     */
    private static function container(mixed $patched): array
    {
        return is_array($patched) ? $patched : throw UnprocessablePatchException::notAContainer();
    }

    /**
     * RFC 7396 §2: an object merges member by member, null removing one;
     * anything else replaces the target.
     */
    private static function merge(mixed $target, mixed $patch): mixed
    {
        if (!$patch instanceof stdClass) {
            return JsonPatch::model($patch);
        }

        $members = get_object_vars($patch);
        $merged = is_array($target) && !JsonPatch::isArray($target) ? $target : [];
        $kept = array_filter($members, static fn(mixed $member): bool => $member !== null);
        $names = array_keys($kept);
        // The object is built once: a copy of it for every member would take time that grows with their square.
        $changed = array_combine($names, array_map(static fn(int|string $name): mixed => self::merge(target: $merged[$name] ?? null, patch: $members[$name]), $names));

        return array_replace(array_diff_key($merged, array_diff_key($members, $kept)), $changed);
    }

    /** @throws RequestRejectedException 4501 when the Content-Type is none of the formats, in UTF-8 */
    private function format(ServerRequestInterface $request): PatchFormat
    {
        $type = MediaType::parse($request->getHeaderLine('Content-Type'));
        $format = $type !== null && strtolower($type->parameters['charset'] ?? 'utf-8') === 'utf-8' ? PatchFormat::tryFrom($type->essence) : null;

        return $format !== null && in_array(needle: $format, haystack: $this->formats, strict: true) ? $format : throw UnsupportedMediaTypeException::notAPatch($this->mediaTypes);
    }
}
