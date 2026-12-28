<?php

declare(strict_types=1);

namespace KaririCode\RestApi\Tests\Unit\Core;

use KaririCode\Http\Core\Message\ServerRequest;
use KaririCode\Http\Core\Message\Stream;
use KaririCode\RestApi\Core\Content;
use KaririCode\RestApi\Core\JsonBody;
use KaririCode\RestApi\Exception\ContentTooLargeException;
use KaririCode\RestApi\Exception\MalformedContentException;
use KaririCode\RestApi\Exception\RequestRejectedException;
use KaririCode\RestApi\Exception\RestConfigurationException;
use KaririCode\RestApi\Exception\UnsupportedContentCodingException;
use KaririCode\RestApi\Exception\UnsupportedMediaTypeException;
use KaririCode\RestApi\ValueObject\MediaType;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamInterface;

#[CoversClass(JsonBody::class)]
#[CoversClass(Content::class)]
#[CoversClass(ContentTooLargeException::class)]
#[CoversClass(MalformedContentException::class)]
#[CoversClass(UnsupportedMediaTypeException::class)]
#[CoversClass(UnsupportedContentCodingException::class)]
#[CoversClass(RestConfigurationException::class)]
#[UsesClass(MediaType::class)]
final class JsonBodyTest extends TestCase
{
    /** @param array<string, string> $headers */
    private static function request(string $content, array $headers = ['Content-Type' => 'application/json']): ServerRequestInterface
    {
        return (new ServerRequest('POST', '/orders', $headers))->withBody(Stream::fromString($content));
    }

    #[Test]
    #[Group('fail-closed')]
    public function anEmptyReadBeforeEofRejectsEvenAValidJsonPrefix(): void
    {
        $stream = $this->createMock(StreamInterface::class);
        $stream->method('eof')->willReturn(false);
        $stream->expects(self::exactly(2))->method('read')->willReturn('{}', '');

        $this->expectException(MalformedContentException::class);
        $this->expectExceptionMessage('[REST_4503] The request body ended before the content was complete.');
        (new JsonBody())->read(self::request('')->withBody($stream));
    }

    #[Test]
    public function aFinalEmptyReadMaySignalEof(): void
    {
        $stream = $this->createStub(StreamInterface::class);
        $stream->method('eof')->willReturn(false, false, true, true);
        $stream->method('read')->willReturn('{}', '');

        self::assertSame([], (new JsonBody())->read(self::request('')->withBody($stream)));
    }

    #[Test]
    public function anObjectOrAnArrayIsRead(): void
    {
        $body = new JsonBody();

        self::assertSame(['customer' => 3, 'lines' => [['sku' => 'A1', 'qty' => 2]], 'note' => 'ação'], $body->read(self::request('{"customer":3,"lines":[{"sku":"A1","qty":2}],"note":"a\u00e7\u00e3o"}')));
        self::assertSame([1, 2], $body->read(self::request(' [1, 2] ')));
        self::assertSame([], $body->read(self::request('{}')));
        self::assertSame(['n' => '123456789012345678901234567890'], $body->read(self::request('{"n":123456789012345678901234567890}')));
        self::assertSame([1_048_576, 64, ['application/json'], true], [$body->maxBytes, $body->maxDepth, $body->mediaTypes, $body->structuredSuffix]);
    }

    /** @return iterable<string, array{array<string, string>}> */
    public static function acceptedTypes(): iterable
    {
        yield 'json' => [['Content-Type' => 'application/json']];
        yield 'json in UTF-8, any case' => [['Content-Type' => 'Application/JSON; charset=UTF-8']];
        yield 'a structured suffix' => [['Content-Type' => 'application/merge-patch+json']];
        yield 'an identity coding' => [['Content-Type' => 'application/json', 'Content-Encoding' => 'identity']];
        yield 'an identity coding in capitals' => [['Content-Type' => 'application/json', 'Content-Encoding' => 'IDENTITY']];
    }

    /** @param array<string, string> $headers */
    #[Test]
    #[DataProvider('acceptedTypes')]
    public function theAcceptedMediaTypesAreRead(array $headers): void
    {
        self::assertSame(['a' => 1], (new JsonBody())->read(self::request('{"a":1}', $headers)));
    }

    /** @return iterable<string, array{array<string, string>}> */
    public static function refusedTypes(): iterable
    {
        yield 'no Content-Type' => [[]];
        yield 'text' => [['Content-Type' => 'text/plain']];
        yield 'another charset' => [['Content-Type' => 'application/json; charset=latin1']];
        yield 'a +json type outside application' => [['Content-Type' => 'text/x+json']];
        yield 'a Content-Type that does not parse' => [['Content-Type' => 'json']];
        yield 'json+ is not a suffix' => [['Content-Type' => 'application/json+xml']];
    }

    /** @param array<string, string> $headers */
    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('refusedTypes')]
    public function anotherMediaTypeIs415WithTheAcceptedOnes(array $headers): void
    {
        try {
            (new JsonBody())->read(self::request('{"a":1}', $headers));
            self::fail('a RequestRejectedException was expected');
        } catch (RequestRejectedException $error) {
            self::assertSame(415, $error->status->code());
            self::assertSame(['Accept' => 'application/json'], $error->headers);
            self::assertSame('[REST_4501] The request content must be "application/json", in UTF-8.', $error->getMessage());
        }
    }

    /** @return iterable<string, array{string}> */
    public static function jsonApiTypes(): iterable
    {
        yield 'plain' => ['application/vnd.api+json'];
        yield 'a profile' => ['application/vnd.api+json; profile="https://example.com/resource-timestamps"'];
        yield 'an ext without extensions' => ['application/vnd.api+json; ext=""'];
    }

    #[Test]
    #[DataProvider('jsonApiTypes')]
    public function jsonApiContentIsReadWithExtAndProfileOnly(string $contentType): void
    {
        self::assertSame(['data' => ['type' => 'orders']], (new JsonBody())->read(self::request('{"data":{"type":"orders"}}', ['Content-Type' => $contentType])));
    }

    /** @return iterable<string, array{string}> */
    public static function jsonApiRefused(): iterable
    {
        yield 'a charset' => ['application/vnd.api+json; charset=utf-8'];
        yield 'another parameter' => ['application/vnd.api+json; version=1'];
        yield 'an extension' => ['application/vnd.api+json; ext="https://jsonapi.org/ext/atomic"'];
        yield 'an extension next to a profile' => ['application/vnd.api+json; profile="https://example.com/p"; ext="https://jsonapi.org/ext/atomic"'];
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('jsonApiRefused')]
    public function jsonApiContentWithAnotherParameterOrAnExtensionIs415(string $contentType): void
    {
        try {
            (new JsonBody())->read(self::request('{"data":{"type":"orders"}}', ['Content-Type' => $contentType]));
            self::fail('a RequestRejectedException was expected');
        } catch (RequestRejectedException $error) {
            self::assertSame(415, $error->status->code());
            self::assertSame(['Accept' => 'application/vnd.api+json'], $error->headers);
            self::assertSame('[REST_4501] JSON:API content takes no media type parameter but "ext" and "profile", and no extension.', $error->getMessage());
        }
    }

    #[Test]
    public function aReaderThatDoesNotTakeJsonApiRefusesItAsAnyOtherType(): void
    {
        $this->expectExceptionObject(UnsupportedMediaTypeException::notAccepted(['application/json']));

        (new JsonBody(structuredSuffix: false))->read(self::request('{}', ['Content-Type' => 'application/vnd.api+json; charset=utf-8']));
    }

    #[Test]
    public function withoutTheSuffixOnlyTheNamedTypesAreRead(): void
    {
        $body = new JsonBody(mediaTypes: ['application/json', 'application/vnd.api+json'], structuredSuffix: false);

        self::assertSame(['a' => 1], $body->read(self::request('{"a":1}', ['Content-Type' => 'application/vnd.api+json'])));
        $this->expectExceptionObject(UnsupportedMediaTypeException::notAccepted(['application/json', 'application/vnd.api+json']));

        $body->read(self::request('{"a":1}', ['Content-Type' => 'application/merge-patch+json']));
    }

    #[Test]
    #[Group('fail-closed')]
    public function aContentCodingIs415WithAcceptEncoding(): void
    {
        try {
            (new JsonBody())->read(self::request('{"a":1}', ['Content-Type' => 'application/json', 'Content-Encoding' => 'gzip']));
            self::fail('a RequestRejectedException was expected');
        } catch (RequestRejectedException $error) {
            self::assertSame([415, ['Accept-Encoding' => 'identity'], 4505], [$error->status->code(), $error->headers, $error->errorCode->value]);
        }
    }

    /** @return iterable<string, array{string, array<string, string>}> */
    public static function tooLarge(): iterable
    {
        yield 'the content' => [str_repeat(' ', 31) . '{}', ['Content-Type' => 'application/json']];
        yield 'the declared length' => ['{}', ['Content-Type' => 'application/json', 'Content-Length' => '33']];
        yield 'a declared length of twenty digits' => ['{}', ['Content-Type' => 'application/json', 'Content-Length' => '99999999999999999999']];
    }

    /** @param array<string, string> $headers */
    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('tooLarge')]
    public function contentBeyondTheLimitIs413(string $content, array $headers): void
    {
        $this->expectExceptionObject(ContentTooLargeException::aboveLimit(32));

        (new JsonBody(maxBytes: 32))->read(self::request($content, $headers));
    }

    #[Test]
    public function contentAtTheLimitIsReadAcrossChunks(): void
    {
        $content = '{"a":"' . str_repeat('x', 20_000) . '"}';
        $body = new JsonBody(maxBytes: strlen($content));
        $request = self::request($content, ['Content-Type' => 'application/json', 'Content-Length' => (string) strlen($content), 'Content-Encoding' => '']);
        $request->getBody()->read(5);

        self::assertSame(['a' => str_repeat('x', 20_000)], $body->read($request));
        self::assertSame(['a' => str_repeat('x', 20_000)], $body->read($request), 'the stream is read from the start again');
        self::assertSame([], (new JsonBody(maxBytes: 2))->read(self::request('{}', ['Content-Type' => 'application/json', 'Content-Length' => '0002'])));
    }

    #[Test]
    #[Group('fail-closed')]
    public function contentOneByteBeyondAChunkIs413(): void
    {
        $this->expectExceptionObject(ContentTooLargeException::aboveLimit(8192));

        (new JsonBody(maxBytes: 8192))->read(self::request('[' . str_repeat(' ', 8191) . ']'));
    }

    #[Test]
    public function aDeclaredLengthBeyondTheIntegersCountsAsTheLargestOne(): void
    {
        $request = self::request('{}', ['Content-Type' => 'application/json', 'Content-Length' => '99999999999999999999']);

        self::assertSame([], (new JsonBody(maxBytes: PHP_INT_MAX))->read($request));
    }

    #[Test]
    public function aDeclaredLengthThatIsNoNumberDecidesNothing(): void
    {
        foreach (['', '+99', '99 bytes', '0x99'] as $length) {
            self::assertSame([], (new JsonBody(maxBytes: 32))->read(self::request('{}', ['Content-Type' => 'application/json', 'Content-Length' => $length])));
        }
    }

    #[Test]
    public function theLeastLimitsAreOneByteAndOneLevel(): void
    {
        $body = new JsonBody(maxBytes: 1, maxDepth: 1);

        self::assertSame([1, 1], [$body->maxBytes, $body->maxDepth]);
        self::assertSame([], (new JsonBody(maxBytes: 2, maxDepth: 1))->read(self::request('[]')));
    }

    /** @return iterable<string, array{string, MalformedContentException}> */
    public static function malformed(): iterable
    {
        yield 'empty' => ['', MalformedContentException::notJson()];
        yield 'broken' => ['{"a":', MalformedContentException::notJson()];
        yield 'a scalar' => ['12', MalformedContentException::notObjectOrArray()];
        yield 'a string' => ['"a"', MalformedContentException::notObjectOrArray()];
        yield 'null' => ['null', MalformedContentException::notObjectOrArray()];
        yield 'not UTF-8' => ["{\"a\":\"\xC3(\"}", MalformedContentException::notJson()];
        yield 'too deep' => [str_repeat('[', 4) . str_repeat(']', 4), MalformedContentException::tooDeep(3)];
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('malformed')]
    public function contentThatIsNotAJsonObjectOrArrayIs400(string $content, MalformedContentException $expected): void
    {
        $this->expectExceptionObject($expected);

        (new JsonBody(maxDepth: 3))->read(self::request($content));
    }

    #[Test]
    public function theDepthLimitCountsTheRoot(): void
    {
        self::assertSame([[[1]]], (new JsonBody(maxDepth: 3))->read(self::request('[[[1]]]')));
        self::assertSame([1], (new JsonBody(maxDepth: 1))->read(self::request('[1]')));
        self::assertNotEmpty((new JsonBody(maxDepth: 512))->read(self::request(str_repeat('[', 512) . str_repeat(']', 512))));
    }

    /** @return iterable<string, array{int, int, array<array-key, mixed>, RestConfigurationException}> */
    public static function badSettings(): iterable
    {
        $limits = RestConfigurationException::jsonBodyLimits();
        $mediaTypes = RestConfigurationException::mediaTypesNotMediaTypes();

        yield 'no bytes' => [0, 64, ['application/json'], $limits];
        yield 'no depth' => [1024, 0, ['application/json'], $limits];
        yield 'too deep' => [1024, 513, ['application/json'], $limits];
        yield 'no media type' => [1024, 64, [], $mediaTypes];
        yield 'a map of media types' => [1024, 64, ['json' => 'application/json'], $mediaTypes];
        yield 'a media type that does not parse' => [1024, 64, ['json'], $mediaTypes];
        yield 'something else' => [1024, 64, [7], $mediaTypes];
    }

    /** @param array<array-key, mixed> $mediaTypes */
    #[Test]
    #[DataProvider('badSettings')]
    public function settingsOutOfRangeAreRefused(int $maxBytes, int $maxDepth, array $mediaTypes, RestConfigurationException $expected): void
    {
        $this->expectExceptionObject($expected);

        // @phpstan-ignore argument.type (the run-time check is the point)
        new JsonBody($maxBytes, $maxDepth, $mediaTypes);
    }
}
