<?php

declare(strict_types=1);

namespace KaririCode\RestApi\Tests\Unit\Exception;

use KaririCode\Contract\Exception\Configuration;
use KaririCode\Contract\Exception\Conflict;
use KaririCode\Contract\Exception\Protocol;
use KaririCode\Contract\Exception\Validation;
use KaririCode\RestApi\Exception\ContentTooLargeException;
use KaririCode\RestApi\Exception\InvalidCursorException;
use KaririCode\RestApi\Exception\MalformedContentException;
use KaririCode\RestApi\Exception\MalformedPatchException;
use KaririCode\RestApi\Exception\MalformedPreconditionException;
use KaririCode\RestApi\Exception\NotAcceptableException;
use KaririCode\RestApi\Exception\PatchConflictException;
use KaririCode\RestApi\Exception\PreconditionFailedException;
use KaririCode\RestApi\Exception\PreconditionRequiredException;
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
use ReflectionProperty;

/**
 * Each named constructor of each final exception: its code, its family,
 * its message and its typed data (KaririCode Specification 4.8.1 §8.4,
 * ADR-006). A message states the rule and repeats no value it was given
 * (E-047).
 */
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
final class NamedConstructorsTest extends TestCase
{
    /** @return iterable<string, array{\Closure(): RestException, RestCode, class-string, string, array<string, mixed>}> */
    public static function constructors(): iterable
    {
        yield 'NotAcceptableException::noneAccepted' => [static fn(): RestException => NotAcceptableException::noneAccepted(available: ['application/hal+json']), RestCode::NotAcceptable, Protocol::class, '[REST_4500] The resource is available as "application/hal+json"; the Accept header allows none of them.', ['available' => ['application/hal+json']]];
        yield 'UnsupportedMediaTypeException::notAccepted' => [static fn(): RestException => UnsupportedMediaTypeException::notAccepted(accepted: ['application/json']), RestCode::UnsupportedMediaType, Protocol::class, '[REST_4501] The request content must be "application/json", in UTF-8.', ['accepted' => ['application/json'], 'headers' => ['Accept' => 'application/json']]];
        yield 'UnsupportedMediaTypeException::jsonApiParameters' => [static fn(): RestException => UnsupportedMediaTypeException::jsonApiParameters(), RestCode::UnsupportedMediaType, Protocol::class, '[REST_4501] JSON:API content takes no media type parameter but "ext" and "profile", and no extension.', ['accepted' => ['application/vnd.api+json'], 'headers' => ['Accept' => 'application/vnd.api+json']]];
        yield 'UnsupportedMediaTypeException::notAPatch' => [static fn(): RestException => UnsupportedMediaTypeException::notAPatch(accepted: ['application/merge-patch+json', 'application/json-patch+json']), RestCode::UnsupportedMediaType, Protocol::class, '[REST_4501] A PATCH request carries a patch document: "application/merge-patch+json" or "application/json-patch+json", in UTF-8.', ['accepted' => ['application/merge-patch+json', 'application/json-patch+json'], 'headers' => ['Accept-Patch' => 'application/merge-patch+json, application/json-patch+json', 'Accept' => 'application/merge-patch+json, application/json-patch+json']]];
        yield 'ContentTooLargeException::aboveLimit' => [static fn(): RestException => ContentTooLargeException::aboveLimit(limit: 1024), RestCode::ContentTooLarge, Protocol::class, '[REST_4502] The request content is larger than 1024 bytes.', ['limit' => 1024]];
        yield 'MalformedContentException::notJson' => [static fn(): RestException => MalformedContentException::notJson(), RestCode::MalformedContent, Protocol::class, '[REST_4503] The request content is not JSON.', []];
        yield 'MalformedContentException::tooDeep' => [static fn(): RestException => MalformedContentException::tooDeep(limit: 1024), RestCode::MalformedContent, Protocol::class, '[REST_4503] The request content nests arrays and objects deeper than 1024 levels.', ['limit' => 1024]];
        yield 'MalformedContentException::notObjectOrArray' => [static fn(): RestException => MalformedContentException::notObjectOrArray(), RestCode::MalformedContent, Protocol::class, '[REST_4503] The request content is not a JSON object or array.', []];
        yield 'PreconditionRequiredException::ifMatchMissing' => [static fn(): RestException => PreconditionRequiredException::ifMatchMissing(), RestCode::PreconditionRequired, Protocol::class, '[REST_4504] The request must be conditional to change the resource: send If-Match with the entity tag you hold.', []];
        yield 'UnsupportedContentCodingException::encoded' => [static fn(): RestException => UnsupportedContentCodingException::encoded(), RestCode::UnsupportedContentCoding, Protocol::class, '[REST_4505] The request content must not be encoded: send it without Content-Encoding.', []];
        yield 'MalformedPreconditionException::notEntityTags' => [static fn(): RestException => MalformedPreconditionException::notEntityTags(field: 'If-Match'), RestCode::MalformedPrecondition, Protocol::class, '[REST_4506] The "If-Match" header field is not a list of entity tags or "*".', ['field' => 'If-Match']];
        yield 'InvalidCursorException::notIssued' => [static fn(): RestException => InvalidCursorException::notIssued(parameter: 'page[after]'), RestCode::InvalidCursor, Protocol::class, '[REST_4509] The "page[after]" parameter holds no cursor this API issued.', ['parameter' => 'page[after]']];
        yield 'InvalidCursorException::ofAnotherScope' => [static fn(): RestException => InvalidCursorException::ofAnotherScope(parameter: 'page[before]'), RestCode::InvalidCursor, Protocol::class, '[REST_4509] The cursor of "page[before]" was issued for another collection, filter, sort or caller.', ['parameter' => 'page[before]']];
        yield 'InvalidCursorException::expired' => [static fn(): RestException => InvalidCursorException::expired(parameter: 'page[after]'), RestCode::InvalidCursor, Protocol::class, '[REST_4509] The cursor of "page[after]" has expired; the walk starts again from the first page.', ['parameter' => 'page[after]']];
        yield 'InvalidCursorException::rangeNotSupported' => [static fn(): RestException => InvalidCursorException::rangeNotSupported(), RestCode::InvalidCursor, Protocol::class, '[REST_4509] A page is read after a cursor or before one, not between two.', []];
        yield 'MalformedPatchException::notOperations' => [static fn(): RestException => MalformedPatchException::notOperations(), RestCode::MalformedPatch, Protocol::class, '[REST_4507] A JSON Patch document is an array of operations, each a JSON object.', ['operation' => null]];
        yield 'MalformedPatchException::operationOutOfGrammar' => [static fn(): RestException => MalformedPatchException::operationOutOfGrammar(operation: 2), RestCode::MalformedPatch, Protocol::class, '[REST_4507] A JSON Patch operation has an "op" among add, remove, replace, move, copy and test, a "path", a "value" for add, replace and test, and a "from" for move and copy.', ['operation' => 2]];
        yield 'MalformedPatchException::notAPointer' => [static fn(): RestException => MalformedPatchException::notAPointer(operation: 0), RestCode::MalformedPatch, Protocol::class, '[REST_4507] A JSON Patch "path" or "from" is a JSON Pointer: empty, or "/" and the tokens, with "~" only in "~0" and "~1".', ['operation' => 0]];
        yield 'MalformedPatchException::moveIntoItsChildren' => [static fn(): RestException => MalformedPatchException::moveIntoItsChildren(operation: 1), RestCode::MalformedPatch, Protocol::class, '[REST_4507] A JSON Patch "move" cannot take a value into its own children: "from" is not a prefix of "path".', ['operation' => 1]];
        yield 'UnprocessablePatchException::notAContainer' => [static fn(): RestException => UnprocessablePatchException::notAContainer(), RestCode::UnprocessablePatch, Validation::class, '[REST_4508] The patched resource is not a JSON object or array.', []];
        yield 'UnprocessablePatchException::beyondTheLimits' => [static fn(): RestException => UnprocessablePatchException::beyondTheLimits(), RestCode::UnprocessablePatch, Validation::class, '[REST_4508] The JSON Patch asks for more work than one request may: split it, or send a value instead of copying it.', []];
        yield 'PreconditionFailedException::failed' => [static fn(): RestException => PreconditionFailedException::failed(), RestCode::PreconditionFailed, Conflict::class, '[REST_4520] A precondition of the request does not hold for the current resource: read it again before changing it.', []];
        yield 'PatchConflictException::locationMissing' => [static fn(): RestException => PatchConflictException::locationMissing(operation: 3), RestCode::PatchConflict, Conflict::class, '[REST_4521] A JSON Patch operation names a location the resource does not have.', ['operation' => 3]];
        yield 'PatchConflictException::testFailed' => [static fn(): RestException => PatchConflictException::testFailed(operation: 0), RestCode::PatchConflict, Conflict::class, '[REST_4521] A JSON Patch test does not hold for the current resource: read it again before changing it.', ['operation' => 0]];
        yield 'RestConfigurationException::entityTagOutOfGrammar' => [static fn(): RestException => RestConfigurationException::entityTagOutOfGrammar(), RestCode::InvalidSetting, Configuration::class, '[REST_4570] An entity tag holds only "!", "#" to "~" and bytes beyond ASCII, no space, quote or control character.', []];
        yield 'RestConfigurationException::mediaTypeOutOfGrammar' => [static fn(): RestException => RestConfigurationException::mediaTypeOutOfGrammar(), RestCode::InvalidSetting, Configuration::class, '[REST_4570] A media type is a type and a subtype that are tokens, not "*".', []];
        yield 'RestConfigurationException::mediaTypeParametersOutOfGrammar' => [static fn(): RestException => RestConfigurationException::mediaTypeParametersOutOfGrammar(), RestCode::InvalidSetting, Configuration::class, '[REST_4570] A media type has parameters named by tokens, with values without control characters.', []];
        yield 'RestConfigurationException::offeredNotMediaTypes' => [static fn(): RestException => RestConfigurationException::offeredNotMediaTypes(), RestCode::InvalidSetting, Configuration::class, '[REST_4570] The offered media types are a list of MediaType, at least one, each type once.', []];
        yield 'RestConfigurationException::formatsNotFormats' => [static fn(): RestException => RestConfigurationException::formatsNotFormats(), RestCode::InvalidSetting, Configuration::class, '[REST_4570] The formats are a list of Format, at least one, each once.', []];
        yield 'RestConfigurationException::jsonBodyLimits' => [static fn(): RestException => RestConfigurationException::jsonBodyLimits(), RestCode::InvalidSetting, Configuration::class, '[REST_4570] JsonBody has a maxBytes of 1 or more and a maxDepth from 1 to 512.', []];
        yield 'RestConfigurationException::mediaTypesNotMediaTypes' => [static fn(): RestException => RestConfigurationException::mediaTypesNotMediaTypes(), RestCode::InvalidSetting, Configuration::class, '[REST_4570] The media types JsonBody reads are a list of at least one media type, such as "application/json".', []];
        yield 'RestConfigurationException::cacheSecondsOutOfRange' => [static fn(): RestException => RestConfigurationException::cacheSecondsOutOfRange(), RestCode::InvalidSetting, Configuration::class, '[REST_4570] A cache policy keeps a response fresh for 0 to 2147483648 seconds (RFC 9111 §1.2.2).', []];
        yield 'RestConfigurationException::retryAfterNegative' => [static fn(): RestException => RestConfigurationException::retryAfterNegative(), RestCode::InvalidSetting, Configuration::class, '[REST_4570] Retry-After is a number of seconds, 0 or more (RFC 9110 §10.2.3).', []];
        yield 'RestConfigurationException::patchFormatsNotPatchFormats' => [static fn(): RestException => RestConfigurationException::patchFormatsNotPatchFormats(), RestCode::InvalidSetting, Configuration::class, '[REST_4570] The patch formats are a list of PatchFormat, at least one, each once.', []];
        yield 'RestConfigurationException::patchBodyLimits' => [static fn(): RestException => RestConfigurationException::patchBodyLimits(), RestCode::InvalidSetting, Configuration::class, '[REST_4570] PatchBody has a maxBytes of 1 or more and a maxDepth from 1 to 512.', []];
        yield 'RestConfigurationException::sunsetBeforeDeprecation' => [static fn(): RestException => RestConfigurationException::sunsetBeforeDeprecation(), RestCode::InvalidSetting, Configuration::class, '[REST_4570] A resource is not sunset before it is deprecated (RFC 9745 §3).', []];
        yield 'RestConfigurationException::catalogNotLinks' => [static fn(): RestException => RestConfigurationException::catalogNotLinks(), RestCode::InvalidSetting, Configuration::class, '[REST_4570] An API catalog maps the URI of each API to a list of hateoas Link that are not templated.', []];
        yield 'RestConfigurationException::cursorSettings' => [static fn(): RestException => RestConfigurationException::cursorSettings(), RestCode::InvalidSetting, Configuration::class, '[REST_4570] Cursors take a key of 32 bytes or more and a lifetime from 1 to 31536000 seconds.', []];
        yield 'RestConfigurationException::cursorKeys' => [static fn(): RestException => RestConfigurationException::cursorKeys(), RestCode::InvalidSetting, Configuration::class, '[REST_4570] A cursor holds 1 to 8 integer keys, in a list.', []];
    }

    /**
     * @param \Closure(): RestException $build
     * @param class-string $family
     * @param array<string, mixed> $data
     */
    #[Test]
    #[DataProvider('constructors')]
    public function eachNamedConstructorCarriesItsCodeFamilyMessageAndData(\Closure $build, RestCode $code, string $family, string $message, array $data): void
    {
        $exception = $build();

        self::assertInstanceOf($family, $exception);
        self::assertSame($code, $exception->errorCode);
        self::assertSame($code->value, $exception->getCode());
        self::assertSame($message, $exception->getMessage());

        foreach ($data as $property => $value) {
            self::assertSame($value, (new ReflectionProperty($exception, $property))->getValue($exception), $property);
        }
    }
}
