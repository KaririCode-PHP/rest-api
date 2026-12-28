<?php

declare(strict_types=1);

namespace KaririCode\RestApi\Core;

use JsonException;
use KaririCode\RestApi\Exception\ContentTooLargeException;
use KaririCode\RestApi\Exception\MalformedContentException;
use KaririCode\RestApi\Exception\RequestRejectedException;
use KaririCode\RestApi\Exception\UnsupportedContentCodingException;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamInterface;

// ── Service: Content ─────────────────────────────────────────────────
// Reads the content of a request within limits and decodes it as JSON.
// ─────────────────────────────────────────────────────────────────────

/**
 * The reading JsonBody and PatchBody share: no content coding but
 * `identity`, at most `maxBytes` accepted whatever Content-Length says,
 * and JSON nesting arrays and objects at most `maxDepth` levels, the root
 * counted, with integers beyond PHP's range kept as strings. JsonBody
 * decodes objects as arrays; PatchBody keeps them as objects, since a
 * merge patch tells `{}` from `[]`.
 *
 * Preconditions: limits checked by the reader that builds it.
 *
 * Thread-safety: immutable; it reads the request's stream from the start.
 *
 * Side effects: reads, and rewinds when it can, the body stream.
 *
 * Example:
 *
 *     $content = new Content(maxBytes: 65_536, maxDepth: 64);
 *     $document = $content->decode($content->text($request), objects: true);
 *
 * References: RFC 8259 §9; RFC 9110 §8.4, §8.6, §15.5.14; ADR-003; ADR-010.
 *
 * @internal
 */
final readonly class Content
{
    private const int CHUNK = 8192;

    /** @var int<2, 513> the depth json_decode needs for maxDepth levels: one more */
    private int $depth;

    /**
     * @param int<1, max> $maxBytes
     * @param int<1, 512> $maxDepth
     */
    public function __construct(public int $maxBytes, public int $maxDepth)
    {
        $this->depth = $maxDepth + 1;
    }

    /** @throws RequestRejectedException 4505 for a content coding other than identity */
    public static function assertIdentity(ServerRequestInterface $request): void
    {
        $coding = strtolower($request->getHeaderLine('Content-Encoding'));

        if ($coding !== '' && $coding !== 'identity') {
            throw UnsupportedContentCodingException::encoded();
        }
    }

    /** @throws RequestRejectedException 4502 for content beyond maxBytes, 4503 for a stalled stream */
    public function text(ServerRequestInterface $request): string
    {
        $declared = $request->getHeaderLine('Content-Length');

        // A length beyond PHP's integers reads as the largest one, an empty field as 0.
        if (strspn($declared, '0123456789') === strlen($declared) && (int) $declared > $this->maxBytes) {
            throw ContentTooLargeException::aboveLimit($this->maxBytes);
        }

        $stream = $request->getBody();

        if ($stream->isSeekable()) {
            $stream->rewind();
        }

        return $this->readStream($stream);
    }

    private function readStream(StreamInterface $stream): string
    {
        $content = '';

        while (!$stream->eof()) {
            $chunk = $stream->read(self::CHUNK);

            if ($chunk === '') {
                return self::finish($stream, $content);
            }

            $content .= $chunk;

            if (strlen($content) > $this->maxBytes) {
                throw ContentTooLargeException::aboveLimit($this->maxBytes);
            }
        }

        return $content;
    }

    /** A final read may be the first one to signal EOF. An empty read before then made no progress. */
    private static function finish(StreamInterface $stream, string $content): string
    {
        return $stream->eof() ? $content : throw MalformedContentException::incompleteBody();
    }

    /**
     * The JSON value of the text: objects as arrays, or as stdClass with
     * $objects.
     *
     * @throws RequestRejectedException 4503 for text that is not JSON, or nests deeper than maxDepth
     */
    public function decode(string $text, bool $objects): mixed
    {
        try {
            return json_decode($text, associative: !$objects, depth: $this->depth, flags: JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING);
        } catch (JsonException $error) {
            throw ($error->getCode() === JSON_ERROR_DEPTH ? MalformedContentException::tooDeep($this->maxDepth) : MalformedContentException::notJson());
        }
    }
}
