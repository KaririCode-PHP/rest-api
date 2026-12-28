<?php

declare(strict_types=1);

namespace KaririCode\RestApi\Exception;

use KaririCode\Exception\ConfigurationException;
use KaririCode\Http\Enum\StatusCode;

// ── Exception: RestConfigurationException ────────────────────────────
// A setting of the package out of its rules (code 4570).
// ─────────────────────────────────────────────────────────────────────

/**
 * The application set the package up wrong: an entity tag or a media type
 * out of the grammar, the offered media types, the formats or the patch
 * formats that are not a list of their type, the limits of JsonBody or
 * PatchBody, the media types JsonBody reads, a cache policy or a
 * Retry-After out of range, a sunset before its deprecation, or an API
 * catalog that is not a map of links. The answer is 500, so
 * the problem middleware leaves it to the application's error handling.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-006): a kariricode/contract Configuration failure, code REST_4570
 * (RestCode::InvalidSetting). Its private constructor fixes the code; each
 * named constructor states one rule.
 *
 * Preconditions: built only by its named constructors; a message states
 * the rule and never repeats a value a client supplied (E-047).
 *
 * Thread-safety: an exception, created per failure.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\RestApi\Exception\RestCode;
 * use KaririCode\RestApi\Exception\RestConfigurationException;
 * use KaririCode\RestApi\ValueObject\MediaType;
 *
 * try {
 *     new MediaType('application', '*');
 * } catch (RestConfigurationException $e) {
 *     $refused = $e;
 * }
 *
 * assert(isset($refused));
 * assert($refused->errorCode === RestCode::InvalidSetting && $refused->status->code() === 500);
 * ```
 *
 * References: RFC 9110 §8.3.1, §8.8.3; ADR-001, ADR-004; KaririCode
 * Specification 4.8.1 §8.4; ADR-005, ADR-006.
 *
 * @see https://github.com/KaririCode-PHP/exception/blob/main/CODE-BLOCKS.md
 *
 * @api
 */
final class RestConfigurationException extends ConfigurationException implements RestException
{
    /** The status the answer carries. */
    public private(set) StatusCode $status = StatusCode::InternalServerError;

    /** @var array<string, string> the header fields the answer carries */
    public private(set) array $headers = [];

    private function __construct(string $message)
    {
        parent::__construct(errorCode: RestCode::InvalidSetting, message: $message);
    }

    public static function entityTagOutOfGrammar(): self
    {
        return new self('An entity tag holds only "!", "#" to "~" and bytes beyond ASCII, no space, quote or control character.');
    }

    public static function mediaTypeOutOfGrammar(): self
    {
        return new self('A media type is a type and a subtype that are tokens, not "*".');
    }

    public static function mediaTypeParametersOutOfGrammar(): self
    {
        return new self('A media type has parameters named by tokens, with values without control characters.');
    }

    public static function offeredNotMediaTypes(): self
    {
        return new self('The offered media types are a list of MediaType, at least one, each type once.');
    }

    public static function formatsNotFormats(): self
    {
        return new self('The formats are a list of Format, at least one, each once.');
    }

    public static function jsonBodyLimits(): self
    {
        return new self('JsonBody has a maxBytes of 1 or more and a maxDepth from 1 to 512.');
    }

    public static function mediaTypesNotMediaTypes(): self
    {
        return new self('The media types JsonBody reads are a list of at least one media type, such as "application/json".');
    }

    public static function cacheSecondsOutOfRange(): self
    {
        return new self('A cache policy keeps a response fresh for 0 to 2147483648 seconds (RFC 9111 §1.2.2).');
    }

    public static function retryAfterNegative(): self
    {
        return new self('Retry-After is a number of seconds, 0 or more (RFC 9110 §10.2.3).');
    }

    public static function patchFormatsNotPatchFormats(): self
    {
        return new self('The patch formats are a list of PatchFormat, at least one, each once.');
    }

    public static function patchBodyLimits(): self
    {
        return new self('PatchBody has a maxBytes of 1 or more and a maxDepth from 1 to 512.');
    }

    public static function sunsetBeforeDeprecation(): self
    {
        return new self('A resource is not sunset before it is deprecated (RFC 9745 §3).');
    }

    public static function catalogNotLinks(): self
    {
        return new self('An API catalog maps the URI of each API to a list of hateoas Link that are not templated.');
    }

    public static function cursorSettings(): self
    {
        return new self('Cursors take a key of 32 bytes or more and a lifetime from 1 to 31536000 seconds.');
    }

    public static function cursorAudience(): self
    {
        return new self('A cursor audience requires a tenant, a principal and an authorization identity.');
    }

    public static function cursorScope(): self
    {
        return new self('A cursor scope requires a resource and a sort.');
    }

    public static function cursorKeyRing(): self
    {
        return new self('Retired cursor keys must be a list of at most three Cursors instances.');
    }

    public static function cursorKeys(): self
    {
        return new self('A cursor holds 1 to 8 integer keys, in a list.');
    }
}
