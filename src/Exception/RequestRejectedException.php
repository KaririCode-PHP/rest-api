<?php

declare(strict_types=1);

namespace KaririCode\RestApi\Exception;

use KaririCode\Exception\ProtocolException;
use KaririCode\Http\Enum\StatusCode;

// ── Exception: RequestRejectedException ──────────────────────────────
// A request the API cannot serve as it was sent.
// ─────────────────────────────────────────────────────────────────────

/**
 * Thrown when the client asks for a representation the resource does not
 * have (406), sends content of another media type or coding (415), sends
 * more content than the API takes (413), sends content or a precondition
 * that does not parse (400), or changes a resource without the
 * precondition the API requires (428). The client fixes the request. A
 * message names the rule and the server's own values, never what the
 * client sent.
 *
 * Preconditions: built only through the named constructors.
 *
 * Thread-safety: an exception, created per failure.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     throw RequestRejectedException::contentTooLarge(1_048_576); // REST_4502, 413
 *
 * References: RFC 9110 §15.5.1, §15.5.7, §15.5.14, §15.5.16; RFC 6585 §3;
 * ADR-005.
 *
 * @api
 */
final class RequestRejectedException extends ProtocolException implements RestException
{
    /** @param array<string, string> $headers */
    private function __construct(
        RestCode $code,
        string $message,
        public readonly StatusCode $status,
        public readonly array $headers = [],
    ) {
        parent::__construct(errorCode: $code, message: $message);
    }

    /** @param list<string> $available the media types the resource has */
    public static function notAcceptable(array $available): self
    {
        return new self(
            code: RestCode::NotAcceptable,
            message: 'The resource is available as ' . implode(', ', $available) . '; the Accept header allows none of them.',
            status: StatusCode::NotAcceptable,
        );
    }

    /** @param list<string> $accepted the media types the API reads */
    public static function unsupportedMediaType(array $accepted): self
    {
        return new self(
            code: RestCode::UnsupportedMediaType,
            message: 'The request content must be ' . implode(' or ', $accepted) . ', in UTF-8.',
            status: StatusCode::UnsupportedMediaType,
            headers: ['Accept' => implode(', ', $accepted)],
        );
    }

    public static function unsupportedContentCoding(): self
    {
        return new self(
            code: RestCode::UnsupportedContentCoding,
            message: 'The request content must not be encoded: send it without Content-Encoding.',
            status: StatusCode::UnsupportedMediaType,
            headers: ['Accept-Encoding' => 'identity'],
        );
    }

    public static function contentTooLarge(int $limit): self
    {
        return new self(
            code: RestCode::ContentTooLarge,
            message: "The request content is larger than {$limit} bytes.",
            status: StatusCode::ContentTooLarge,
        );
    }

    public static function malformedContent(string $rule): self
    {
        return new self(
            code: RestCode::MalformedContent,
            message: "The request content {$rule}.",
            status: StatusCode::BadRequest,
        );
    }

    public static function malformedPrecondition(string $field): self
    {
        return new self(
            code: RestCode::MalformedPrecondition,
            message: "The {$field} header field is not a list of entity tags or \"*\".",
            status: StatusCode::BadRequest,
        );
    }

    public static function preconditionRequired(): self
    {
        return new self(
            code: RestCode::PreconditionRequired,
            message: 'The request must be conditional to change the resource: send If-Match with the entity tag you hold.',
            status: StatusCode::PreconditionRequired,
        );
    }
}
