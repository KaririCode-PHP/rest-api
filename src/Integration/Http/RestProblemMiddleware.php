<?php

declare(strict_types=1);

namespace KaririCode\RestApi\Integration\Http;

use KaririCode\Exception\Failure;
use KaririCode\Http\Core\Factory\HttpFactory;
use KaririCode\RestApi\Exception\RestException;
use Override;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

// ── Service: RestProblemMiddleware ───────────────────────────────────
// Answers the client errors of the package with their exact status.
// ─────────────────────────────────────────────────────────────────────

/**
 * Catches what the package throws for a request the client must fix and
 * answers it as RFC 9457 problem details with its exact status (400, 406,
 * 409, 412, 413, 415, 422 or 428) and the header fields it needs, such as the
 * Accept of a 415: the shape kariricode/http's `ProblemDetailsMiddleware`
 * writes (`type`, `title`, `status`, and the `detail` and `code` that
 * kariricode/exception's `Failure` gives), where that one would answer by
 * family alone (400 or 409). Everything else, a setting of the package
 * included, goes on to the layers around it. Pipe it inside
 * `ProblemDetailsMiddleware`.
 *
 * Preconditions: none.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Http\Core\Factory\HttpFactory;
 * use KaririCode\Http\Core\Message\ServerRequest;
 * use KaririCode\RestApi\Core\JsonBody;
 * use KaririCode\RestApi\Integration\Http\RestProblemMiddleware;
 * use Psr\Http\Message\ResponseInterface;
 * use Psr\Http\Message\ServerRequestInterface;
 * use Psr\Http\Server\RequestHandlerInterface;
 *
 * $handler = new class implements RequestHandlerInterface {
 *     public function handle(ServerRequestInterface $request): ResponseInterface
 *     {
 *         (new JsonBody())->read($request);
 *
 *         return (new HttpFactory())->createResponse(201);
 *     }
 * };
 * $request = new ServerRequest('POST', '/orders', ['Content-Type' => 'text/plain']);
 *
 * $response = (new RestProblemMiddleware())->process($request, $handler);
 *
 * assert($response->getStatusCode() === 415);
 * assert($response->getHeaderLine('Content-Type') === 'application/problem+json');
 * ```
 *
 * References: RFC 9457 §3; RFC 9110 §15.5; kariricode/http ADR-008;
 * ADR-005.
 *
 * @api
 */
final readonly class RestProblemMiddleware implements MiddlewareInterface
{
    private const int JSON = JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE;

    public function __construct(
        private ResponseFactoryInterface $responses = new HttpFactory(),
        private StreamFactoryInterface $streams = new HttpFactory(),
    ) {}

    #[Override]
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        try {
            return $handler->handle($request);
        } catch (RestException $error) {
            return $error->status->isClientError() ? $this->problem($error) : throw $error;
        }
    }

    private function problem(RestException $error): ResponseInterface
    {
        $failure = Failure::of($error);
        $problem = [
            'type' => 'about:blank',
            'title' => $error->status->reasonPhrase(),
            'status' => $error->status->code(),
            'detail' => $failure->message,
            'code' => $failure->code,
        ];
        $response = $this->responses->createResponse($error->status->code())
            ->withHeader('Content-Type', 'application/problem+json')
            ->withBody($this->streams->createStream(json_encode($problem, self::JSON)));

        foreach ($error->headers as $name => $value) {
            $response = $response->withHeader($name, $value);
        }

        return $response;
    }
}
