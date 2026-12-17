<?php

declare(strict_types=1);

namespace KaririCode\RestApi\Tests\Unit\Exception;

use KaririCode\Exception\ConfigurationException;
use KaririCode\Exception\ConflictException;
use KaririCode\Exception\ProtocolException;
use KaririCode\RestApi\Exception\PreconditionFailedException;
use KaririCode\RestApi\Exception\RequestRejectedException;
use KaririCode\RestApi\Exception\RestCode;
use KaririCode\RestApi\Exception\RestConfigurationException;
use KaririCode\RestApi\Exception\RestException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(RequestRejectedException::class)]
#[CoversClass(PreconditionFailedException::class)]
#[CoversClass(RestConfigurationException::class)]
#[CoversClass(RestCode::class)]
final class ExceptionsTest extends TestCase
{
    /** @return iterable<string, array{callable(): RestException, RestCode, int, string, array<string, string>}> */
    public static function failures(): iterable
    {
        yield 'not acceptable' => [static fn(): RestException => RequestRejectedException::notAcceptable(['application/hal+json', 'application/json']), RestCode::NotAcceptable, 406, 'The resource is available as application/hal+json, application/json; the Accept header allows none of them.', []];
        yield 'unsupported media type' => [static fn(): RestException => RequestRejectedException::unsupportedMediaType(['application/json', 'application/merge-patch+json']), RestCode::UnsupportedMediaType, 415, 'The request content must be application/json or application/merge-patch+json, in UTF-8.', ['Accept' => 'application/json, application/merge-patch+json']];
        yield 'unsupported content coding' => [static fn(): RestException => RequestRejectedException::unsupportedContentCoding(), RestCode::UnsupportedContentCoding, 415, 'The request content must not be encoded: send it without Content-Encoding.', ['Accept-Encoding' => 'identity']];
        yield 'content too large' => [static fn(): RestException => RequestRejectedException::contentTooLarge(1024), RestCode::ContentTooLarge, 413, 'The request content is larger than 1024 bytes.', []];
        yield 'malformed content' => [static fn(): RestException => RequestRejectedException::malformedContent('is not JSON'), RestCode::MalformedContent, 400, 'The request content is not JSON.', []];
        yield 'malformed precondition' => [static fn(): RestException => RequestRejectedException::malformedPrecondition('If-Match'), RestCode::MalformedPrecondition, 400, 'The If-Match header field is not a list of entity tags or "*".', []];
        yield 'precondition required' => [static fn(): RestException => RequestRejectedException::preconditionRequired(), RestCode::PreconditionRequired, 428, 'The request must be conditional to change the resource: send If-Match with the entity tag you hold.', []];
        yield 'precondition failed' => [static fn(): RestException => PreconditionFailedException::failed(), RestCode::PreconditionFailed, 412, 'A precondition of the request does not hold for the current resource: read it again before changing it.', []];
        yield 'invalid setting' => [static fn(): RestException => RestConfigurationException::invalidSetting('formats', 'is a list of Format'), RestCode::InvalidSetting, 500, 'The setting "formats" is a list of Format.', []];
    }

    /**
     * @param callable(): RestException $failure built inside the test, so the line counts as covered here
     * @param array<string, string>     $headers
     */
    #[Test]
    #[DataProvider('failures')]
    public function eachFailureCarriesItsCodeItsStatusAndWhatToFix(callable $failure, RestCode $code, int $status, string $message, array $headers): void
    {
        $error = $failure();

        self::assertSame($code, $error->errorCode);
        self::assertSame($status, $error->status->code());
        self::assertSame($headers, $error->headers);
        self::assertSame(sprintf('[REST_%d] %s', $code->value, $message), $error->getMessage());
    }

    #[Test]
    public function eachFailureBelongsToItsFamily(): void
    {
        self::assertInstanceOf(ProtocolException::class, RequestRejectedException::preconditionRequired());
        self::assertInstanceOf(ConflictException::class, PreconditionFailedException::failed());
        self::assertInstanceOf(ConfigurationException::class, RestConfigurationException::invalidSetting('a', 'b'));
        self::assertSame(['REST', 4500, 4599], [RestCode::prefix(), RestCode::block()->first, RestCode::block()->last]);
    }
}
