<?php

declare(strict_types=1);

namespace KaririCode\RestApi\Tests\Unit\Integration\Http;

use KaririCode\Http\Core\Factory\HttpFactory;
use KaririCode\Http\Core\Message\Response;
use KaririCode\Http\Core\Message\ServerRequest;
use KaririCode\RestApi\Exception\ContentTooLargeException;
use KaririCode\RestApi\Exception\MalformedContentException;
use KaririCode\RestApi\Exception\MalformedPatchException;
use KaririCode\RestApi\Exception\NotAcceptableException;
use KaririCode\RestApi\Exception\PatchConflictException;
use KaririCode\RestApi\Exception\PreconditionFailedException;
use KaririCode\RestApi\Exception\PreconditionRequiredException;
use KaririCode\RestApi\Exception\RestConfigurationException;
use KaririCode\RestApi\Exception\UnprocessablePatchException;
use KaririCode\RestApi\Exception\UnsupportedContentCodingException;
use KaririCode\RestApi\Exception\UnsupportedMediaTypeException;
use KaririCode\RestApi\Integration\Http\RestProblemMiddleware;
use LogicException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Throwable;

#[CoversClass(RestProblemMiddleware::class)]
#[UsesClass(NotAcceptableException::class)]
#[UsesClass(UnsupportedMediaTypeException::class)]
#[UsesClass(UnsupportedContentCodingException::class)]
#[UsesClass(ContentTooLargeException::class)]
#[UsesClass(MalformedContentException::class)]
#[UsesClass(PreconditionRequiredException::class)]
#[UsesClass(PreconditionFailedException::class)]
#[UsesClass(RestConfigurationException::class)]
#[UsesClass(MalformedPatchException::class)]
#[UsesClass(UnprocessablePatchException::class)]
#[UsesClass(PatchConflictException::class)]
final class RestProblemMiddlewareTest extends TestCase
{
    private static function throwing(Throwable $error): RequestHandlerInterface
    {
        return new class ($error) implements RequestHandlerInterface {
            public function __construct(private Throwable $error) {}

            #[\Override]
            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                throw $this->error;
            }
        };
    }

    /** @return iterable<string, array{Throwable, int, string, string, string, array<string, string>}> */
    public static function failures(): iterable
    {
        yield '406' => [NotAcceptableException::noneAccepted(['application/hal+json']), 406, 'Not Acceptable', 'REST_4500', 'The resource is available as "application/hal+json"; the Accept header allows none of them.', []];
        yield '415' => [UnsupportedMediaTypeException::notAccepted(['application/json']), 415, 'Unsupported Media Type', 'REST_4501', 'The request content must be "application/json", in UTF-8.', ['Accept' => 'application/json']];
        yield '415 for a coding' => [UnsupportedContentCodingException::encoded(), 415, 'Unsupported Media Type', 'REST_4505', 'The request content must not be encoded: send it without Content-Encoding.', ['Accept-Encoding' => 'identity']];
        yield '413' => [ContentTooLargeException::aboveLimit(10), 413, 'Content Too Large', 'REST_4502', 'The request content is larger than 10 bytes.', []];
        yield '400' => [MalformedContentException::notJson(), 400, 'Bad Request', 'REST_4503', 'The request content is not JSON.', []];
        yield '428' => [PreconditionRequiredException::ifMatchMissing(), 428, 'Precondition Required', 'REST_4504', 'The request must be conditional to change the resource: send If-Match with the entity tag you hold.', []];
        // A conflict shows the text of its family, never its own (Failure, CWE-209).
        yield '412' => [PreconditionFailedException::failed(), 412, 'Precondition Failed', 'REST_4520', 'The resource changed after it was read; read it again and retry.', []];
        yield '415 for a PATCH' => [UnsupportedMediaTypeException::notAPatch(['application/merge-patch+json']), 415, 'Unsupported Media Type', 'REST_4501', 'A PATCH request carries a patch document: "application/merge-patch+json", in UTF-8.', ['Accept-Patch' => 'application/merge-patch+json', 'Accept' => 'application/merge-patch+json']];
        yield '400 for a patch' => [MalformedPatchException::notOperations(), 400, 'Bad Request', 'REST_4507', 'A JSON Patch document is an array of operations, each a JSON object.', []];
        yield '422' => [UnprocessablePatchException::notAContainer(), 422, 'Unprocessable Content', 'REST_4508', 'The patched resource is not a JSON object or array.', []];
        yield '409' => [PatchConflictException::testFailed(0), 409, 'Conflict', 'REST_4521', 'The resource changed after it was read; read it again and retry.', []];
    }

    /** @param array<string, string> $headers */
    #[Test]
    #[DataProvider('failures')]
    public function aClientErrorIsProblemDetailsWithItsExactStatus(Throwable $error, int $status, string $title, string $code, string $detail, array $headers): void
    {
        $response = (new RestProblemMiddleware())->process(new ServerRequest('POST', '/orders'), self::throwing($error));

        self::assertSame($status, $response->getStatusCode());
        self::assertSame('application/problem+json', $response->getHeaderLine('Content-Type'));
        self::assertSame(['type' => 'about:blank', 'title' => $title, 'status' => $status, 'detail' => $detail, 'code' => $code], json_decode((string) $response->getBody(), true));

        foreach ($headers as $name => $value) {
            self::assertSame($value, $response->getHeaderLine($name));
        }
    }

    /** @return iterable<string, array{\Exception}> */
    public static function others(): iterable
    {
        yield 'a setting of the package' => [RestConfigurationException::formatsNotFormats()];
        yield 'anything else' => [new LogicException('boom')];
    }

    #[Test]
    #[DataProvider('others')]
    public function everythingElseGoesOnToTheLayersAround(\Exception $error): void
    {
        $this->expectExceptionObject($error);

        (new RestProblemMiddleware(new HttpFactory(), new HttpFactory()))->process(new ServerRequest('GET', '/'), self::throwing($error));
    }

    #[Test]
    public function aResponseGoesThroughUntouched(): void
    {
        $response = new Response(204);
        $handler = new class ($response) implements RequestHandlerInterface {
            public function __construct(private ResponseInterface $response) {}

            #[\Override]
            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                return $this->response;
            }
        };

        self::assertSame($response, (new RestProblemMiddleware())->process(new ServerRequest('GET', '/'), $handler));
    }
}
