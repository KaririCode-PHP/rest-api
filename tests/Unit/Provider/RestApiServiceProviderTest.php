<?php

declare(strict_types=1);

namespace KaririCode\RestApi\Tests\Unit\Provider;

use KaririCode\Contract\DI\BindableContainer;
use KaririCode\RestApi\Core\Content;
use KaririCode\RestApi\Core\JsonApiBody;
use KaririCode\RestApi\Core\JsonBody;
use KaririCode\RestApi\Core\Negotiator;
use KaririCode\RestApi\Core\PatchBody;
use KaririCode\RestApi\Core\Preconditions;
use KaririCode\RestApi\Core\Responder;
use KaririCode\RestApi\Enum\Format;
use KaririCode\RestApi\Enum\PatchFormat;
use KaririCode\RestApi\Integration\Http\RequestPageLinks;
use KaririCode\RestApi\Integration\Http\RestProblemMiddleware;
use KaririCode\RestApi\Provider\RestApiServiceProvider;
use KaririCode\RestApi\ValueObject\MediaType;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(RestApiServiceProvider::class)]
#[UsesClass(Responder::class)]
#[UsesClass(JsonApiBody::class)]
#[UsesClass(JsonBody::class)]
#[UsesClass(Preconditions::class)]
#[UsesClass(RestProblemMiddleware::class)]
#[UsesClass(RequestPageLinks::class)]
#[UsesClass(Format::class)]
#[UsesClass(MediaType::class)]
#[UsesClass(Negotiator::class)]
#[UsesClass(PatchBody::class)]
#[UsesClass(Content::class)]
final class RestApiServiceProviderTest extends TestCase
{
    #[Test]
    public function thePartsAreBoundAsTheInstancesGiven(): void
    {
        $container = new class implements BindableContainer {
            /** @var array<string, mixed> */
            public array $instances = [];

            #[\Override]
            public function get(string $id): mixed
            {
                return $this->instances[$id] ?? null;
            }

            #[\Override]
            public function has(string $id): bool
            {
                return isset($this->instances[$id]);
            }

            #[\Override]
            public function bind(string $abstract, callable|string|null $concrete, bool $singleton = false): void {}

            #[\Override]
            public function instance(string $abstract, mixed $value): void
            {
                $this->instances[$abstract] = $value;
            }
        };
        $responder = new Responder([Format::JsonApi]);
        $jsonBody = new JsonBody(maxBytes: 1024);
        $preconditions = new Preconditions(requireForUnsafe: true);
        $problems = new RestProblemMiddleware();
        $patchBody = new PatchBody([PatchFormat::Json]);
        $jsonApiBody = new JsonApiBody(maxBytes: 2048);
        $provider = new RestApiServiceProvider($responder, $jsonBody, $preconditions, $problems, $patchBody, $jsonApiBody);

        $provider->register($container);
        $provider->boot();

        self::assertSame($responder, $container->get(Responder::class));
        self::assertSame($jsonBody, $container->get(JsonBody::class));
        self::assertSame($preconditions, $container->get(Preconditions::class));
        self::assertSame($problems, $container->get(RestProblemMiddleware::class));
        self::assertSame($patchBody, $container->get(PatchBody::class));
        self::assertSame($jsonApiBody, $container->get(JsonApiBody::class));
        self::assertInstanceOf(RequestPageLinks::class, $container->get(RequestPageLinks::class));
        self::assertCount(7, $container->instances);

        $defaults = new class implements BindableContainer {
            /** @var array<string, mixed> */
            public array $instances = [];

            #[\Override]
            public function get(string $id): mixed
            {
                return $this->instances[$id] ?? null;
            }

            #[\Override]
            public function has(string $id): bool
            {
                return isset($this->instances[$id]);
            }

            #[\Override]
            public function bind(string $abstract, callable|string|null $concrete, bool $singleton = false): void {}

            #[\Override]
            public function instance(string $abstract, mixed $value): void
            {
                $this->instances[$abstract] = $value;
            }
        };
        (new RestApiServiceProvider())->register($defaults);
        self::assertInstanceOf(Responder::class, $defaults->get(Responder::class));
        self::assertSame(1_048_576, ($defaults->get(JsonBody::class) instanceof JsonBody ? $defaults->get(JsonBody::class) : null)?->maxBytes);
        self::assertSame([PatchFormat::Merge, PatchFormat::Json], ($defaults->get(PatchBody::class) instanceof PatchBody ? $defaults->get(PatchBody::class) : null)?->formats);
        self::assertSame(1_048_576, ($defaults->get(JsonApiBody::class) instanceof JsonApiBody ? $defaults->get(JsonApiBody::class) : null)?->maxBytes);
    }
}
