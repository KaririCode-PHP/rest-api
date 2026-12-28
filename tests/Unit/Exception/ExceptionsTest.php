<?php

declare(strict_types=1);

namespace KaririCode\RestApi\Tests\Unit\Exception;

use KaririCode\Exception\ConfigurationException;
use KaririCode\Exception\ConflictException;
use KaririCode\Exception\ProtocolException;
use KaririCode\Exception\ValidationException;
use KaririCode\RestApi\Exception\ContentTooLargeException;
use KaririCode\RestApi\Exception\InvalidCursorException;
use KaririCode\RestApi\Exception\MalformedContentException;
use KaririCode\RestApi\Exception\MalformedPatchException;
use KaririCode\RestApi\Exception\MalformedPreconditionException;
use KaririCode\RestApi\Exception\NotAcceptableException;
use KaririCode\RestApi\Exception\PatchConflictException;
use KaririCode\RestApi\Exception\PreconditionFailedException;
use KaririCode\RestApi\Exception\PreconditionRequiredException;
use KaririCode\RestApi\Exception\RequestRejectedException;
use KaririCode\RestApi\Exception\RestCode;
use KaririCode\RestApi\Exception\RestConfigurationException;
use KaririCode\RestApi\Exception\RestException;
use KaririCode\RestApi\Exception\UnprocessablePatchException;
use KaririCode\RestApi\Exception\UnsupportedContentCodingException;
use KaririCode\RestApi\Exception\UnsupportedMediaTypeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(NotAcceptableException::class)]
#[CoversClass(UnsupportedMediaTypeException::class)]
#[CoversClass(ContentTooLargeException::class)]
#[CoversClass(MalformedContentException::class)]
#[CoversClass(PreconditionRequiredException::class)]
#[CoversClass(UnsupportedContentCodingException::class)]
#[CoversClass(MalformedPreconditionException::class)]
#[CoversClass(InvalidCursorException::class)]
#[CoversClass(PreconditionFailedException::class)]
#[CoversClass(RestConfigurationException::class)]
#[CoversClass(MalformedPatchException::class)]
#[CoversClass(UnprocessablePatchException::class)]
#[CoversClass(PatchConflictException::class)]
#[CoversClass(RestCode::class)]
final class ExceptionsTest extends TestCase
{
    /** @return iterable<string, array{callable(): RestException, RestCode, int, string, array<string, string>}> */
    public static function failures(): iterable
    {
        yield 'not acceptable' => [static fn(): RestException => NotAcceptableException::noneAccepted(['application/hal+json', 'application/json']), RestCode::NotAcceptable, 406, 'The resource is available as "application/hal+json", "application/json"; the Accept header allows none of them.', []];
        yield 'unsupported media type' => [static fn(): RestException => UnsupportedMediaTypeException::notAccepted(['application/json', 'application/merge-patch+json']), RestCode::UnsupportedMediaType, 415, 'The request content must be "application/json" or "application/merge-patch+json", in UTF-8.', ['Accept' => 'application/json, application/merge-patch+json']];
        yield 'unsupported content coding' => [static fn(): RestException => UnsupportedContentCodingException::encoded(), RestCode::UnsupportedContentCoding, 415, 'The request content must not be encoded: send it without Content-Encoding.', ['Accept-Encoding' => 'identity']];
        yield 'content too large' => [static fn(): RestException => ContentTooLargeException::aboveLimit(1024), RestCode::ContentTooLarge, 413, 'The request content is larger than 1024 bytes.', []];
        yield 'not JSON' => [static fn(): RestException => MalformedContentException::notJson(), RestCode::MalformedContent, 400, 'The request content is not JSON.', []];
        yield 'too deep' => [static fn(): RestException => MalformedContentException::tooDeep(64), RestCode::MalformedContent, 400, 'The request content nests arrays and objects deeper than 64 levels.', []];
        yield 'not an object or array' => [static fn(): RestException => MalformedContentException::notObjectOrArray(), RestCode::MalformedContent, 400, 'The request content is not a JSON object or array.', []];
        yield 'malformed precondition' => [static fn(): RestException => MalformedPreconditionException::notEntityTags('If-Match'), RestCode::MalformedPrecondition, 400, 'The "If-Match" header field is not a list of entity tags or "*".', []];
        yield 'precondition required' => [static fn(): RestException => PreconditionRequiredException::ifMatchMissing(), RestCode::PreconditionRequired, 428, 'The request must be conditional to change the resource: send If-Match with the entity tag you hold.', []];
        yield 'precondition failed' => [static fn(): RestException => PreconditionFailedException::failed(), RestCode::PreconditionFailed, 412, 'A precondition of the request does not hold for the current resource: read it again before changing it.', []];
        yield 'not a patch' => [static fn(): RestException => UnsupportedMediaTypeException::notAPatch(['application/merge-patch+json']), RestCode::UnsupportedMediaType, 415, 'A PATCH request carries a patch document: "application/merge-patch+json", in UTF-8.', ['Accept-Patch' => 'application/merge-patch+json', 'Accept' => 'application/merge-patch+json']];
        yield 'malformed patch' => [static fn(): RestException => MalformedPatchException::notOperations(), RestCode::MalformedPatch, 400, 'A JSON Patch document is an array of operations, each a JSON object.', []];
        yield 'unprocessable patch' => [static fn(): RestException => UnprocessablePatchException::notAContainer(), RestCode::UnprocessablePatch, 422, 'The patched resource is not a JSON object or array.', []];
        yield 'a patch beyond the limits' => [static fn(): RestException => UnprocessablePatchException::beyondTheLimits(), RestCode::UnprocessablePatch, 422, 'The JSON Patch asks for more work than one request may: split it, or send a value instead of copying it.', []];
        yield 'patch conflict' => [static fn(): RestException => PatchConflictException::testFailed(2), RestCode::PatchConflict, 409, 'A JSON Patch test does not hold for the current resource: read it again before changing it.', []];
        yield 'cursor not issued' => [static fn(): RestException => InvalidCursorException::notIssued('page[after]'), RestCode::InvalidCursor, 400, 'The "page[after]" parameter holds no cursor this API issued.', []];
        yield 'cursor of another scope' => [static fn(): RestException => InvalidCursorException::ofAnotherScope('page[before]'), RestCode::InvalidCursor, 400, 'The cursor of "page[before]" was issued for another collection, filter, sort or caller.', []];
        yield 'cursor expired' => [static fn(): RestException => InvalidCursorException::expired('page[after]'), RestCode::InvalidCursor, 400, 'The cursor of "page[after]" has expired; the walk starts again from the first page.', []];
        yield 'cursor range' => [static fn(): RestException => InvalidCursorException::rangeNotSupported(), RestCode::InvalidCursor, 400, 'A page is read after a cursor or before one, not between two.', []];
        yield 'cursor settings' => [static fn(): RestException => RestConfigurationException::cursorSettings(), RestCode::InvalidSetting, 500, 'Cursors take a key of 32 bytes or more and a lifetime from 1 to 31536000 seconds.', []];
        yield 'formats' => [static fn(): RestException => RestConfigurationException::formatsNotFormats(), RestCode::InvalidSetting, 500, 'The formats are a list of Format, at least one, each once.', []];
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
    public function eachFailureBelongsToItsFamilyAndKeepsItsCatch(): void
    {
        self::assertInstanceOf(ProtocolException::class, PreconditionRequiredException::ifMatchMissing());
        self::assertInstanceOf(RequestRejectedException::class, ContentTooLargeException::aboveLimit(1));
        self::assertInstanceOf(ConflictException::class, PreconditionFailedException::failed());
        self::assertInstanceOf(ConfigurationException::class, RestConfigurationException::jsonBodyLimits());
        self::assertInstanceOf(RequestRejectedException::class, MalformedPatchException::notOperations());
        self::assertInstanceOf(ValidationException::class, UnprocessablePatchException::notAContainer());
        self::assertInstanceOf(RequestRejectedException::class, UnprocessablePatchException::notAContainer());
        self::assertInstanceOf(ConflictException::class, PatchConflictException::locationMissing(0));
        self::assertInstanceOf(ProtocolException::class, InvalidCursorException::expired('page[after]'));
        self::assertInstanceOf(RequestRejectedException::class, InvalidCursorException::rangeNotSupported());
        self::assertSame(['REST', 4500, 4599], [RestCode::prefix(), RestCode::block()->first, RestCode::block()->last]);
    }

    #[Test]
    public function theLimitsAndTheMediaTypesAreTypedData(): void
    {
        self::assertSame(['application/json'], NotAcceptableException::noneAccepted(['application/json'])->available);
        self::assertSame(['application/json'], UnsupportedMediaTypeException::notAccepted(['application/json'])->accepted);
        self::assertSame(1024, ContentTooLargeException::aboveLimit(1024)->limit);
        self::assertSame(64, MalformedContentException::tooDeep(64)->limit);
        self::assertSame('If-None-Match', MalformedPreconditionException::notEntityTags('If-None-Match')->field);
        self::assertSame(3, MalformedPatchException::notAPointer(3)->operation);
        self::assertNull(MalformedPatchException::notOperations()->operation);
        self::assertSame(4, PatchConflictException::locationMissing(4)->operation);
        self::assertSame('page[before]', InvalidCursorException::notIssued('page[before]')->parameter);
    }
}
