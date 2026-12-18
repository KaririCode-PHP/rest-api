<?php

declare(strict_types=1);

namespace KaririCode\RestApi\Tests\Unit\Core;

use DateTimeImmutable;
use KaririCode\Hateoas\Core\Form\Property;
use KaririCode\Hateoas\Core\Form\Template;
use KaririCode\Hateoas\Core\Link\Link;
use KaririCode\Hateoas\Core\Render\Curie;
use KaririCode\Hateoas\Core\Render\HalRenderer;
use KaririCode\Hateoas\Core\Resource\Resource;
use KaririCode\Hateoas\Core\Resource\ResourceCollection;
use KaririCode\Http\Core\Factory\HttpFactory;
use KaririCode\Http\Core\Message\ServerRequest;
use KaririCode\RestApi\Core\AcceptHeader;
use KaririCode\RestApi\Core\HttpDate;
use KaririCode\RestApi\Core\Negotiator;
use KaririCode\RestApi\Core\Preconditions;
use KaririCode\RestApi\Core\Responder;
use KaririCode\RestApi\Enum\Format;
use KaririCode\RestApi\Exception\MalformedPreconditionException;
use KaririCode\RestApi\Exception\NotAcceptableException;
use KaririCode\RestApi\Exception\PreconditionFailedException;
use KaririCode\RestApi\Exception\RestConfigurationException;
use KaririCode\RestApi\ValueObject\CachePolicy;
use KaririCode\RestApi\ValueObject\EntityTag;
use KaririCode\RestApi\ValueObject\EntityTags;
use KaririCode\RestApi\ValueObject\MediaRange;
use KaririCode\RestApi\ValueObject\MediaType;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;

#[CoversClass(Responder::class)]
#[CoversClass(Format::class)]
#[UsesClass(Negotiator::class)]
#[UsesClass(AcceptHeader::class)]
#[UsesClass(MediaRange::class)]
#[UsesClass(MediaType::class)]
#[UsesClass(Preconditions::class)]
#[UsesClass(EntityTag::class)]
#[UsesClass(EntityTags::class)]
#[UsesClass(HttpDate::class)]
#[UsesClass(NotAcceptableException::class)]
#[UsesClass(MalformedPreconditionException::class)]
#[UsesClass(PreconditionFailedException::class)]
#[UsesClass(RestConfigurationException::class)]
#[UsesClass(CachePolicy::class)]
final class ResponderTest extends TestCase
{
    private Resource $order;

    protected function setUp(): void
    {
        $this->order = new Resource(['total' => 10.0, 'status' => 'paga'], [new Link('self', '/orders/7')], type: 'orders', id: '7');
    }

    /** @return iterable<string, array{?string, string, string}> */
    public static function formats(): iterable
    {
        yield 'no Accept: HAL' => [null, 'application/hal+json', '{"total":10.0,"status":"paga","_links":{"self":{"href":"/orders/7"}}}'];
        yield 'HAL' => ['application/hal+json', 'application/hal+json', '{"total":10.0,"status":"paga","_links":{"self":{"href":"/orders/7"}}}'];
        yield 'JSON:API' => ['application/vnd.api+json', 'application/vnd.api+json', '{"jsonapi":{"version":"1.1"},"data":{"type":"orders","id":"7","attributes":{"total":10.0,"status":"paga"},"links":{"self":"/orders/7"}}}'];
        yield 'plain JSON is the HAL object' => ['application/json', 'application/json', '{"total":10.0,"status":"paga","_links":{"self":{"href":"/orders/7"}}}'];
        yield 'HAL-FORMS of a resource without forms is HAL' => ['application/prs.hal-forms+json', 'application/hal+json', '{"total":10.0,"status":"paga","_links":{"self":{"href":"/orders/7"}}}'];
    }

    #[Test]
    #[DataProvider('formats')]
    public function theNegotiatedFormatIsWrittenWithItsHeaders(?string $accept, string $contentType, string $content): void
    {
        $headers = $accept === null ? [] : ['Accept' => $accept];
        $response = (new Responder())->ok(new ServerRequest('GET', '/orders/7', $headers), $this->order);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame($contentType, $response->getHeaderLine('Content-Type'));
        self::assertSame('Accept', $response->getHeaderLine('Vary'));
        self::assertSame($content, (string) $response->getBody());
        self::assertSame(EntityTag::ofContent($content)->field, $response->getHeaderLine('ETag'));
        self::assertFalse($response->hasHeader('Last-Modified'));
    }

    #[Test]
    public function theModificationDateIsWrittenAsAnHttpDate(): void
    {
        $response = (new Responder())->ok(new ServerRequest('GET', '/orders/7'), $this->order, new DateTimeImmutable('2026-12-16 07:00:00-03:00'));

        self::assertSame('Wed, 16 Dec 2026 10:00:00 GMT', $response->getHeaderLine('Last-Modified'));
    }

    #[Test]
    public function aClientThatHoldsTheRepresentationGets304(): void
    {
        $responder = new Responder();
        $first = $responder->ok(new ServerRequest('GET', '/orders/7'), $this->order);
        $again = $responder->ok(new ServerRequest('GET', '/orders/7', ['If-None-Match' => 'W/' . $first->getHeaderLine('ETag')]), $this->order, new DateTimeImmutable('2026-12-16 10:00:00 UTC'));

        self::assertSame(304, $again->getStatusCode());
        self::assertSame(['ETag' => [$first->getHeaderLine('ETag')], 'Vary' => ['Accept']], $again->getHeaders());
        self::assertSame('', (string) $again->getBody());

        $since = $responder->ok(new ServerRequest('HEAD', '/orders/7', ['If-Modified-Since' => 'Wed, 16 Dec 2026 10:00:00 GMT']), $this->order, new DateTimeImmutable('2026-12-16 10:00:00 UTC'));
        self::assertSame(304, $since->getStatusCode());
    }

    #[Test]
    public function theCachePolicyLabelsThe200AndIsRepeatedOnThe304(): void
    {
        $responder = new Responder();
        $first = $responder->ok(new ServerRequest('GET', '/orders/7'), $this->order, cache: CachePolicy::fresh(60, private: true));
        $again = $responder->ok(new ServerRequest('GET', '/orders/7', ['If-None-Match' => $first->getHeaderLine('ETag')]), $this->order, cache: CachePolicy::fresh(60, private: true));

        self::assertSame('private, max-age=60', $first->getHeaderLine('Cache-Control'));
        self::assertSame(304, $again->getStatusCode());
        self::assertSame(['ETag' => [$first->getHeaderLine('ETag')], 'Vary' => ['Accept'], 'Cache-Control' => ['private, max-age=60']], $again->getHeaders());
    }

    #[Test]
    public function withoutAPolicyNoCacheControlIsWritten(): void
    {
        $response = (new Responder())->ok(new ServerRequest('GET', '/orders/7'), $this->order);

        self::assertFalse($response->hasHeader('Cache-Control'));
    }

    #[Test]
    public function aCreatedResourceCarriesItsPolicyToo(): void
    {
        $response = (new Responder())->created(new ServerRequest('POST', '/orders'), $this->order, '/orders/7', CachePolicy::noStore());

        self::assertSame('no-store', $response->getHeaderLine('Cache-Control'));
    }

    #[Test]
    public function acceptedWorkIs202WithItsStatusAndMonitor(): void
    {
        $status = new Resource(['state' => 'running'], [new Link('self', '/jobs/9')]);
        $response = (new Responder())->accepted(new ServerRequest('POST', '/reports', ['Accept' => 'application/hal+json']), $status, '/jobs/9', retryAfter: 5);

        self::assertSame(202, $response->getStatusCode());
        self::assertSame('/jobs/9', $response->getHeaderLine('Location'));
        self::assertSame('/jobs/9', $response->getHeaderLine('Content-Location'));
        self::assertSame('5', $response->getHeaderLine('Retry-After'));
        self::assertSame('application/hal+json', $response->getHeaderLine('Content-Type'));
        self::assertSame('Accept', $response->getHeaderLine('Vary'));
        self::assertSame('{"state":"running","_links":{"self":{"href":"/jobs/9"}}}', (string) $response->getBody());
        self::assertSame(EntityTag::ofContent((string) $response->getBody())->field, $response->getHeaderLine('ETag'));
    }

    #[Test]
    public function acceptedWorkWithoutADelayHasNoRetryAfter(): void
    {
        $response = (new Responder())->accepted(new ServerRequest('POST', '/reports'), new Resource(['state' => 'queued']), '/jobs/9', retryAfter: 0);
        $plain = (new Responder())->accepted(new ServerRequest('POST', '/reports'), new Resource(['state' => 'queued']), '/jobs/9');

        self::assertSame('0', $response->getHeaderLine('Retry-After'));
        self::assertFalse($plain->hasHeader('Retry-After'));
    }

    #[Test]
    public function aNegativeRetryAfterIsASettingOutOfRange(): void
    {
        $this->expectExceptionObject(RestConfigurationException::retryAfterNegative());

        (new Responder())->accepted(new ServerRequest('POST', '/reports'), new Resource(['state' => 'queued']), '/jobs/9', retryAfter: -1);
    }

    #[Test]
    public function noContentIs204WithTheTagWhenGiven(): void
    {
        $tag = EntityTag::ofContent('{"total":12.0}');
        $empty = (new Responder())->noContent();
        $tagged = (new Responder())->noContent($tag);

        self::assertSame(204, $empty->getStatusCode());
        self::assertSame([], $empty->getHeaders());
        self::assertSame('', (string) $empty->getBody());
        self::assertSame(['ETag' => [$tag->field]], $tagged->getHeaders());
    }

    #[Test]
    public function anIfMatchThatDoesNotHoldIs412(): void
    {
        $this->expectExceptionObject(PreconditionFailedException::failed());

        (new Responder())->ok(new ServerRequest('GET', '/orders/7', ['If-Match' => '"stale"']), $this->order);
    }

    #[Test]
    public function preconditionsAreNotEvaluatedForAResponseToAChange(): void
    {
        $response = (new Responder())->ok(new ServerRequest('PUT', '/orders/7', ['If-Match' => '"before-the-change"', 'If-None-Match' => '*']), $this->order);

        self::assertSame(200, $response->getStatusCode());
    }

    #[Test]
    public function aFormatTheClientDoesNotAcceptIs406(): void
    {
        $this->expectExceptionObject(NotAcceptableException::noneAccepted(['application/hal+json', 'application/vnd.api+json']));

        (new Responder([Format::Hal, Format::JsonApi]))->ok(new ServerRequest('GET', '/orders/7', ['Accept' => 'application/json, text/html']), $this->order);
    }

    #[Test]
    public function aCreatedResourceIs201WithItsLocation(): void
    {
        $response = (new Responder())->created(new ServerRequest('POST', '/orders', ['Accept' => 'application/vnd.api+json', 'If-None-Match' => '*']), $this->order, '/orders/7');

        self::assertSame(201, $response->getStatusCode());
        self::assertSame('/orders/7', $response->getHeaderLine('Location'));
        self::assertSame('application/vnd.api+json', $response->getHeaderLine('Content-Type'));
        self::assertSame('Accept', $response->getHeaderLine('Vary'));
        self::assertSame(EntityTag::ofContent((string) $response->getBody())->field, $response->getHeaderLine('ETag'));
    }

    #[Test]
    public function aCollectionAndTheRenderersSettingsAreUsed(): void
    {
        $responder = new Responder([Format::Json], new HalRenderer([new Curie('acme', '/rels/{rel}')]), new HttpFactory(), new HttpFactory());
        $collection = new ResourceCollection('orders', [$this->order], [new Link('next', '/orders?page=2')], ['total' => 21]);
        $response = $responder->ok(new ServerRequest('GET', '/orders', ['Accept' => '*/*']), $collection);

        self::assertSame([Format::Json], $responder->formats);
        self::assertSame('application/json', $response->getHeaderLine('Content-Type'));
        self::assertSame(
            '{"total":21,"_links":{"next":{"href":"/orders?page=2"},"curies":[{"name":"acme","href":"/rels/{rel}","templated":true}]},"_embedded":{"orders":[{"total":10.0,"status":"paga","_links":{"self":{"href":"/orders/7"}}}]}}',
            (string) $response->getBody(),
        );
    }

    #[Test]
    public function aResourceWithFormsIsWrittenAsHalFormsWithTheCuriesOfTheRenderer(): void
    {
        $responder = new Responder([Format::HalForms], new HalRenderer([new Curie('acme', '/rels/{rel}')]), new HttpFactory(), new HttpFactory());
        $order = $this->order->withLink(new Link('acme:refund', '/orders/7/refund'))->withTemplate('default', new Template('PATCH', [new Property('status', required: true)]));
        $request = new ServerRequest('GET', '/orders/7', ['Accept' => 'application/prs.hal-forms+json']);

        foreach ([$responder->ok($request, $order), $responder->created($request, $order, '/orders/7'), $responder->accepted($request, $order, '/jobs/9')] as $response) {
            self::assertSame('application/prs.hal-forms+json', $response->getHeaderLine('Content-Type'));
            self::assertSame(
                '{"total":10.0,"status":"paga","_links":{"self":{"href":"/orders/7"},"acme:refund":{"href":"/orders/7/refund"},"curies":[{"name":"acme","href":"/rels/{rel}","templated":true}]},"_templates":{"default":{"method":"PATCH","properties":[{"name":"status","required":true}]}}}',
                (string) $response->getBody(),
            );
        }
    }

    #[Test]
    public function byDefaultTheResponderOffersHalHalFormsJsonApiAndJson(): void
    {
        self::assertSame([Format::Hal, Format::HalForms, Format::JsonApi, Format::Json], (new Responder())->formats);
    }

    #[Test]
    public function theServersOrderOfFormatsDecidesATie(): void
    {
        $response = (new Responder([Format::JsonApi, Format::Hal]))->ok(new ServerRequest('GET', '/orders/7', ['Accept' => 'application/hal+json, application/vnd.api+json']), $this->order);

        self::assertSame('application/vnd.api+json', $response->getHeaderLine('Content-Type'));
    }

    /** @return iterable<string, array{array<array-key, mixed>}> */
    public static function badFormats(): iterable
    {
        yield 'none' => [[]];
        yield 'one twice' => [[Format::Hal, Format::Hal]];
        yield 'a map' => [['hal' => Format::Hal]];
        yield 'a media type' => [['application/hal+json']];
    }

    /** @param array<array-key, mixed> $formats */
    #[Test]
    #[DataProvider('badFormats')]
    public function theFormatsAreAListOfFormatEachOnce(array $formats): void
    {
        $this->expectExceptionObject(RestConfigurationException::formatsNotFormats());

        // @phpstan-ignore argument.type (the run-time check is the point)
        new Responder($formats);
    }

    #[Test]
    public function eachFormatNamesItsMediaType(): void
    {
        self::assertSame(
            ['application/hal+json', 'application/prs.hal-forms+json', 'application/vnd.api+json', 'application/json'],
            array_map(static fn(Format $format): string => $format->mediaType()->essence, Format::cases()),
        );
    }

    public static function assertNotModified(ResponseInterface $response): void
    {
        self::assertSame(304, $response->getStatusCode());
    }
}
