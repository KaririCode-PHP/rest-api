<?php

declare(strict_types=1);

namespace KaririCode\RestApi\Tests\Unit\Core;

use KaririCode\Hateoas\Core\Read\JsonApiReader;
use KaririCode\Hateoas\Core\Resource\Resource;
use KaririCode\Hateoas\Exception\HateoasCode;
use KaririCode\Hateoas\Exception\MalformedDocumentException;
use KaririCode\Http\Core\Message\ServerRequest;
use KaririCode\Http\Core\Message\Stream;
use KaririCode\RestApi\Core\Content;
use KaririCode\RestApi\Core\JsonApiBody;
use KaririCode\RestApi\Exception\ContentTooLargeException;
use KaririCode\RestApi\Exception\MalformedContentException;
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

#[CoversClass(JsonApiBody::class)]
#[UsesClass(Content::class)]
#[UsesClass(MediaType::class)]
#[UsesClass(ContentTooLargeException::class)]
#[UsesClass(MalformedContentException::class)]
#[UsesClass(UnsupportedMediaTypeException::class)]
#[UsesClass(UnsupportedContentCodingException::class)]
#[UsesClass(RestConfigurationException::class)]
final class JsonApiBodyTest extends TestCase
{
    private const string ORDER = '{"data":{"type":"orders","attributes":{"total":120.5},"relationships":{"customer":{"data":{"type":"customers","id":"3"}}}}}';

    /** @param array<string, string> $headers */
    private static function request(string $content, array $headers = ['Content-Type' => 'application/vnd.api+json']): ServerRequestInterface
    {
        return (new ServerRequest('POST', '/orders', $headers))->withBody(Stream::fromString($content));
    }

    #[Test]
    public function theResourceObjectOfAPostIsRead(): void
    {
        $body = new JsonApiBody();
        $order = $body->resource(self::request(self::ORDER));
        $customer = $order->embedded['customer'];

        self::assertSame(['orders', null, ['total' => 120.5]], [$order->type, $order->id, $order->state]);
        self::assertInstanceOf(Resource::class, $customer);
        self::assertSame(['customers', '3'], [$customer->type, $customer->id]);
        self::assertSame([1_048_576, 64], [$body->maxBytes, $body->maxDepth]);
    }

    #[Test]
    public function theResourceObjectsOfACollectionAreRead(): void
    {
        $orders = (new JsonApiBody())->resources(self::request('{"data":[{"type":"orders","id":"7"},{"type":"orders","id":"8"}]}'));

        self::assertSame(['7', '8'], array_map(static fn(Resource $order): ?string => $order->id, $orders));
    }

    /** @return iterable<string, array{array<string, string>}> */
    public static function acceptedTypes(): iterable
    {
        yield 'the media type' => [['Content-Type' => 'application/vnd.api+json']];
        yield 'in capitals' => [['Content-Type' => 'Application/VND.API+JSON']];
        yield 'a profile, which the reader ignores' => [['Content-Type' => 'application/vnd.api+json; profile="https://example.com/profiles/timestamps"']];
        yield 'an empty extension' => [['Content-Type' => 'application/vnd.api+json; ext=""']];
        yield 'an identity coding' => [['Content-Type' => 'application/vnd.api+json', 'Content-Encoding' => 'identity']];
    }

    /** @param array<string, string> $headers */
    #[Test]
    #[DataProvider('acceptedTypes')]
    public function jsonApiContentIsRead(array $headers): void
    {
        self::assertSame('orders', (new JsonApiBody())->resource(self::request(self::ORDER, $headers))->type);
    }

    /** @return iterable<string, array{array<string, string>}> */
    public static function otherTypes(): iterable
    {
        yield 'no Content-Type' => [[]];
        yield 'plain JSON' => [['Content-Type' => 'application/json']];
        yield 'another +json type' => [['Content-Type' => 'application/hal+json']];
        yield 'a Content-Type that does not parse' => [['Content-Type' => 'vnd.api+json']];
    }

    /** @param array<string, string> $headers */
    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('otherTypes')]
    public function anotherMediaTypeIs415NamingJsonApi(array $headers): void
    {
        try {
            (new JsonApiBody())->resource(self::request(self::ORDER, $headers));
            self::fail('another media type is refused');
        } catch (UnsupportedMediaTypeException $error) {
            self::assertSame(UnsupportedMediaTypeException::notAccepted(['application/vnd.api+json'])->getMessage(), $error->getMessage());
            self::assertSame(['Accept' => 'application/vnd.api+json'], $error->headers);
        }
    }

    /** @return iterable<string, array{string}> */
    public static function otherParameters(): iterable
    {
        yield 'a charset' => ['application/vnd.api+json; charset=utf-8'];
        yield 'an extension' => ['application/vnd.api+json; ext="https://jsonapi.org/ext/atomic"'];
        yield 'an extension beside a profile' => ['application/vnd.api+json; profile="https://example.com/p"; ext="https://example.com/e"'];
        yield 'an unknown parameter' => ['application/vnd.api+json; version=1'];
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('otherParameters')]
    public function parametersButExtAndProfileOrAnExtensionAre415(string $type): void
    {
        $this->expectExceptionObject(UnsupportedMediaTypeException::jsonApiParameters());

        (new JsonApiBody())->resource(self::request(self::ORDER, ['Content-Type' => $type]));
    }

    #[Test]
    #[Group('fail-closed')]
    public function aContentCodingIsRefused(): void
    {
        $this->expectExceptionObject(UnsupportedContentCodingException::encoded());

        (new JsonApiBody())->resource(self::request(self::ORDER, ['Content-Type' => 'application/vnd.api+json', 'Content-Encoding' => 'gzip']));
    }

    #[Test]
    #[Group('fail-closed')]
    public function contentBeyondTheLimitIs413(): void
    {
        $this->expectExceptionObject(ContentTooLargeException::aboveLimit(16));

        (new JsonApiBody(maxBytes: 16))->resource(self::request(self::ORDER));
    }

    /** @return iterable<string, array{string, MalformedContentException}> */
    public static function notJson(): iterable
    {
        yield 'not JSON' => ['{"data":', MalformedContentException::notJson()];
        yield 'a scalar' => ['7', MalformedContentException::notObjectOrArray()];
        yield 'deeper than the limit' => ['{"data":{"type":"orders","attributes":{"a":{"b":1}}}}', MalformedContentException::tooDeep(3)];
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('notJson')]
    public function contentThatIsNoJsonObjectWithinTheDepthIs400(string $content, MalformedContentException $expected): void
    {
        $this->expectExceptionObject($expected);

        (new JsonApiBody(maxDepth: 3))->resource(self::request($content));
    }

    #[Test]
    #[Group('fail-closed')]
    public function aDocumentOutOfTheRulesOfJsonApiIsRefusedByTheReader(): void
    {
        try {
            (new JsonApiBody())->resource(self::request('{"data":{"type":"orders","attributes":{"id":"7"}}}'));
            self::fail('an attribute named id is refused');
        } catch (MalformedDocumentException $error) {
            self::assertSame(HateoasCode::MalformedDocument, $error->errorCode);
        }

        $this->expectExceptionObject(MalformedDocumentException::noResourceObjects());
        (new JsonApiBody(reader: new JsonApiReader()))->resources(self::request(self::ORDER));
    }

    /** @return iterable<string, array{int, int}> */
    public static function badLimits(): iterable
    {
        yield 'no byte' => [0, 64];
        yield 'no depth' => [1_024, 0];
        yield 'deeper than 512' => [1_024, 513];
    }

    #[Test]
    #[DataProvider('badLimits')]
    public function limitsOutOfRangeAreRefused(int $bytes, int $depth): void
    {
        $this->expectExceptionObject(RestConfigurationException::jsonBodyLimits());

        new JsonApiBody(maxBytes: $bytes, maxDepth: $depth);
    }

    #[Test]
    public function theLimitsMayReachTheirBounds(): void
    {
        $least = new JsonApiBody(maxBytes: 1, maxDepth: 1);
        $deepest = new JsonApiBody(maxDepth: 512);

        self::assertSame([1, 1, 512], [$least->maxBytes, $least->maxDepth, $deepest->maxDepth]);
    }
}
