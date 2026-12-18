<?php

declare(strict_types=1);

namespace KaririCode\RestApi\Tests\Unit\Integration\Http;

use KaririCode\Hateoas\Core\Link\Link;
use KaririCode\Http\Core\Message\ServerRequest;
use KaririCode\RestApi\Core\Preconditions;
use KaririCode\RestApi\Exception\PreconditionFailedException;
use KaririCode\RestApi\Exception\RestConfigurationException;
use KaririCode\RestApi\Integration\Http\ApiCatalog;
use KaririCode\RestApi\ValueObject\EntityTag;
use KaririCode\RestApi\ValueObject\EntityTags;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ApiCatalog::class)]
#[UsesClass(Preconditions::class)]
#[UsesClass(EntityTag::class)]
#[UsesClass(EntityTags::class)]
#[UsesClass(PreconditionFailedException::class)]
#[UsesClass(RestConfigurationException::class)]
final class ApiCatalogTest extends TestCase
{
    private const string CATALOG = 'https://api.example.com/.well-known/api-catalog';

    private static function catalog(): ApiCatalog
    {
        return new ApiCatalog(self::CATALOG, [
            'https://api.example.com/v1' => [
                new Link('service-desc', 'https://api.example.com/v1/openapi.json', type: 'application/vnd.oai.openapi+json'),
                new Link('service-doc', 'https://api.example.com/docs', type: 'text/html', title: 'Orders API', hreflang: 'pt-BR'),
                new Link('service-doc', 'https://api.example.com/docs/en', type: 'text/html', hreflang: 'en'),
                new Link('status', 'https://api.example.com/v1/health'),
            ],
            'https://api.example.com/v2' => [],
        ]);
    }

    #[Test]
    public function theCatalogListsEachApiAndTheLinksThatDescribeIt(): void
    {
        $response = self::catalog()->handle(new ServerRequest('GET', ApiCatalog::PATH));

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('application/linkset+json; profile="https://www.rfc-editor.org/info/rfc9727"', $response->getHeaderLine('Content-Type'));
        self::assertSame('<https://api.example.com/.well-known/api-catalog>; rel="api-catalog"', $response->getHeaderLine('Link'));
        self::assertSame(EntityTag::ofContent((string) $response->getBody())->field, $response->getHeaderLine('ETag'));
        self::assertSame(
            ['linkset' => [
                ['anchor' => self::CATALOG, 'item' => [['href' => 'https://api.example.com/v1'], ['href' => 'https://api.example.com/v2']]],
                [
                    'anchor' => 'https://api.example.com/v1',
                    'service-desc' => [['href' => 'https://api.example.com/v1/openapi.json', 'type' => 'application/vnd.oai.openapi+json']],
                    'service-doc' => [
                        ['href' => 'https://api.example.com/docs', 'type' => 'text/html', 'title' => 'Orders API', 'hreflang' => ['pt-BR']],
                        ['href' => 'https://api.example.com/docs/en', 'type' => 'text/html', 'hreflang' => ['en']],
                    ],
                    'status' => [['href' => 'https://api.example.com/v1/health']],
                ],
                ['anchor' => 'https://api.example.com/v2'],
            ]],
            json_decode((string) $response->getBody(), true),
        );
        self::assertStringNotContainsString('\/', (string) $response->getBody());
    }

    #[Test]
    public function headGetsTheSameFieldsWithoutContent(): void
    {
        $get = self::catalog()->handle(new ServerRequest('GET', ApiCatalog::PATH));
        $head = self::catalog()->handle(new ServerRequest('HEAD', ApiCatalog::PATH));

        self::assertSame(200, $head->getStatusCode());
        self::assertSame($get->getHeaders(), $head->getHeaders());
        self::assertSame('', (string) $head->getBody());
    }

    #[Test]
    public function aClientThatHoldsTheCatalogGets304(): void
    {
        $catalog = self::catalog();
        $tag = $catalog->handle(new ServerRequest('GET', ApiCatalog::PATH))->getHeaderLine('ETag');
        $again = $catalog->handle(new ServerRequest('GET', ApiCatalog::PATH, ['If-None-Match' => $tag]));

        self::assertSame(304, $again->getStatusCode());
        self::assertSame(['ETag' => [$tag], 'Link' => [$catalog->link]], $again->getHeaders());
        self::assertSame('', (string) $again->getBody());
    }

    #[Test]
    public function anIfMatchThatDoesNotHoldIs412(): void
    {
        $this->expectExceptionObject(PreconditionFailedException::failed());

        self::catalog()->handle(new ServerRequest('GET', ApiCatalog::PATH, ['If-Match' => '"stale"']));
    }

    #[Test]
    public function theLinkPointsOtherResponsesToTheCatalog(): void
    {
        $catalog = new ApiCatalog('/.well-known/api-catalog', []);

        self::assertSame('</.well-known/api-catalog>; rel="api-catalog"', $catalog->link);
        self::assertSame('/.well-known/api-catalog', $catalog->catalog);
        self::assertSame([], $catalog->apis);
        self::assertSame('{"linkset":[{"anchor":"/.well-known/api-catalog","item":[]}]}', (string) $catalog->handle(new ServerRequest('GET', ApiCatalog::PATH))->getBody());
    }

    /** @return iterable<string, array{array<array-key, mixed>}> */
    public static function notLinks(): iterable
    {
        yield 'a list of APIs' => [[[new Link('service-desc', '/openapi.json')]]];
        yield 'links that are no list' => [['https://api.example.com/v1' => ['desc' => new Link('service-desc', '/openapi.json')]]];
        yield 'something else than a Link' => [['https://api.example.com/v1' => ['/openapi.json']]];
        yield 'a templated link' => [['https://api.example.com/v1' => [new Link('service-desc', '/openapi{.format}', templated: true)]]];
        yield 'no list at all' => [['https://api.example.com/v1' => new Link('service-desc', '/openapi.json')]];
    }

    /** @param array<array-key, mixed> $apis */
    #[Test]
    #[DataProvider('notLinks')]
    public function theApisAreAMapOfLinks(array $apis): void
    {
        $this->expectExceptionObject(RestConfigurationException::catalogNotLinks());

        // @phpstan-ignore argument.type (the run-time check is the point)
        new ApiCatalog(self::CATALOG, $apis);
    }
}
