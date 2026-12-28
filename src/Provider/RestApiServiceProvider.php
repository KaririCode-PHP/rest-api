<?php

declare(strict_types=1);

namespace KaririCode\RestApi\Provider;

use KaririCode\Contract\DI\BindableContainer;
use KaririCode\Contract\DI\ServiceProvider;
use KaririCode\RestApi\Core\JsonApiBody;
use KaririCode\RestApi\Core\JsonBody;
use KaririCode\RestApi\Core\PatchBody;
use KaririCode\RestApi\Core\Preconditions;
use KaririCode\RestApi\Core\Responder;
use KaririCode\RestApi\Integration\Http\RequestPageLinks;
use KaririCode\RestApi\Integration\Http\RestProblemMiddleware;
use Override;

// ── Provider: RestApiServiceProvider ─────────────────────────────────
// Registers the parts of the package in a KaririCode container.
// ─────────────────────────────────────────────────────────────────────

/**
 * Binds the responder, the JSON reader, the JSON:API reader, the patch
 * reader, the preconditions, the page links and the problem middleware as
 * the instances it is given, so a handler asks the container for them and
 * every handler shares one setup: the formats an API offers, the size of
 * content and the patch formats it takes, whether a change must be
 * conditional.
 *
 * Preconditions: none.
 *
 * Thread-safety: immutable; it binds the same instances on every call.
 *
 * Side effects: `register()` writes the bindings into the container.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Contract\DI\BindableContainer;
 * use KaririCode\RestApi\Core\JsonBody;
 * use KaririCode\RestApi\Provider\RestApiServiceProvider;
 *
 * $container = new class implements BindableContainer {
 *     private array $bound = [];
 *
 *     public function get(string $id): mixed
 *     {
 *         return $this->bound[$id] ?? null;
 *     }
 *
 *     public function has(string $id): bool
 *     {
 *         return isset($this->bound[$id]);
 *     }
 *
 *     public function bind(
 *         string $abstract,
 *         callable|string|null $concrete,
 *         bool $singleton = false,
 *     ): void {
 *     }
 *
 *     public function instance(string $abstract, mixed $value): void
 *     {
 *         $this->bound[$abstract] = $value;
 *     }
 * };
 * $jsonBody = new JsonBody(maxBytes: 65_536);
 *
 * (new RestApiServiceProvider(jsonBody: $jsonBody))->register($container);
 *
 * assert($container->get(JsonBody::class) === $jsonBody);
 * ```
 *
 * References: kariricode/contract `DI\ServiceProvider`; Specification
 * §31; ADR-004; ADR-010; ADR-012.
 *
 * @api
 */
final readonly class RestApiServiceProvider implements ServiceProvider
{
    public function __construct(
        private Responder $responder = new Responder(),
        private JsonBody $jsonBody = new JsonBody(),
        private Preconditions $preconditions = new Preconditions(),
        private RestProblemMiddleware $problems = new RestProblemMiddleware(),
        private PatchBody $patchBody = new PatchBody(),
        private JsonApiBody $jsonApiBody = new JsonApiBody(),
    ) {}

    #[Override]
    public function register(BindableContainer $container): void
    {
        $container->instance(Responder::class, $this->responder);
        $container->instance(JsonBody::class, $this->jsonBody);
        $container->instance(Preconditions::class, $this->preconditions);
        $container->instance(RestProblemMiddleware::class, $this->problems);
        $container->instance(PatchBody::class, $this->patchBody);
        $container->instance(JsonApiBody::class, $this->jsonApiBody);
        $container->instance(RequestPageLinks::class, new RequestPageLinks());
    }

    #[Override]
    public function boot(): void {}
}
