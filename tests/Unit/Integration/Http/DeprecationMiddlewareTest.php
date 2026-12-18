<?php

declare(strict_types=1);

namespace KaririCode\RestApi\Tests\Unit\Integration\Http;

use DateTimeImmutable;
use KaririCode\Http\Core\Message\Response;
use KaririCode\Http\Core\Message\ServerRequest;
use KaririCode\RestApi\Core\HttpDate;
use KaririCode\RestApi\Exception\RestConfigurationException;
use KaririCode\RestApi\Integration\Http\DeprecationMiddleware;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

#[CoversClass(DeprecationMiddleware::class)]
#[UsesClass(HttpDate::class)]
#[UsesClass(RestConfigurationException::class)]
final class DeprecationMiddlewareTest extends TestCase
{
    private static function answering(ResponseInterface $response): RequestHandlerInterface
    {
        return new readonly class ($response) implements RequestHandlerInterface {
            public function __construct(private ResponseInterface $response) {}

            #[\Override]
            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                return $this->response;
            }
        };
    }

    #[Test]
    public function theDeprecationTheSunsetAndThePolicyAreWritten(): void
    {
        $middleware = new DeprecationMiddleware(
            deprecatedAt: new DateTimeImmutable('2023-06-30 23:59:59 UTC'),
            sunsetAt: new DateTimeImmutable('2024-06-30 20:59:59-03:00'),
            policy: 'https://developer.example.com/deprecation',
        );
        $response = $middleware->process(new ServerRequest('GET', '/v1/orders'), self::answering((new Response(200))->withHeader('Link', '</v2/orders>; rel="successor-version"')));

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('@1688169599', $response->getHeaderLine('Deprecation'));
        self::assertSame('Sun, 30 Jun 2024 23:59:59 GMT', $response->getHeaderLine('Sunset'));
        self::assertSame(['</v2/orders>; rel="successor-version"', '<https://developer.example.com/deprecation>; rel="deprecation"'], $response->getHeader('Link'));
    }

    #[Test]
    public function aDeprecationAloneWritesOnlyItsField(): void
    {
        $response = (new DeprecationMiddleware(new DateTimeImmutable('@1798761600')))->process(new ServerRequest('GET', '/v1/orders'), self::answering(new Response(204)));

        self::assertSame(['Deprecation' => ['@1798761600']], $response->getHeaders());
    }

    #[Test]
    public function theSunsetMayBeTheDeprecationItself(): void
    {
        $at = new DateTimeImmutable('2027-01-01 00:00:00 UTC');
        $middleware = new DeprecationMiddleware(deprecatedAt: $at, sunsetAt: $at);

        self::assertSame($at, $middleware->sunsetAt);
        self::assertNull($middleware->policy);
    }

    #[Test]
    public function aSunsetBeforeTheDeprecationIsRefused(): void
    {
        $this->expectExceptionObject(RestConfigurationException::sunsetBeforeDeprecation());

        new DeprecationMiddleware(deprecatedAt: new DateTimeImmutable('2027-01-01 00:00:01 UTC'), sunsetAt: new DateTimeImmutable('2027-01-01 00:00:00 UTC'));
    }
}
