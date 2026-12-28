<?php

declare(strict_types=1);

namespace KaririCode\RestApi\Exception;

use KaririCode\Exception\ProtocolException;
use KaririCode\Http\Enum\StatusCode;

// ── Exception: UnsupportedMediaTypeException ─────────────────────────
// Request content of a media type the API does not read (code 4501).
// ─────────────────────────────────────────────────────────────────────

/**
 * The request content is of a media type the API does not read. The
 * message lists the ones it reads, which are the API's own; the answer
 * carries them in Accept and the status 415 (RFC 9110 §15.5.16). A PATCH
 * whose content is no patch format the API takes is refused the same way,
 * the formats in Accept-Patch too (RFC 5789 §2.2); so is JSON:API content
 * with a parameter other than ext and profile, or with an extension
 * (JSON:API 1.1).
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-006): a kariricode/contract Protocol failure, code REST_4501
 * (RestCode::UnsupportedMediaType). Its private constructor fixes the
 * code; each named constructor states one rule. It implements
 * RequestRejectedException, so a catch of that name takes it with the
 * other failures of its block.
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
 * use KaririCode\Http\Core\Factory\HttpFactory;
 * use KaririCode\Http\Core\Message\ServerRequest;
 * use KaririCode\RestApi\Core\JsonBody;
 * use KaririCode\RestApi\Exception\UnsupportedMediaTypeException;
 *
 * $request = new ServerRequest(
 *     'POST',
 *     '/orders',
 *     ['Content-Type' => 'text/plain'],
 *     (new HttpFactory())->createStream('total=90'),
 * );
 *
 * try {
 *     (new JsonBody())->read($request);
 * } catch (UnsupportedMediaTypeException $e) {
 *     $refused = $e;
 * }
 *
 * assert(isset($refused));
 * assert($refused->accepted === ['application/json'] && $refused->status->code() === 415);
 * ```
 *
 * References: RFC 9110 §15.5.16; RFC 5789 §2.2, §3.1; JSON:API 1.1,
 * "Content Negotiation"; ADR-003; KaririCode Specification 4.8.1 §8.4;
 * ADR-005, ADR-006, ADR-009, ADR-010.
 *
 * @see https://github.com/KaririCode-PHP/exception/blob/main/CODE-BLOCKS.md
 *
 * @api
 */
final class UnsupportedMediaTypeException extends ProtocolException implements RequestRejectedException
{
    /** The status the answer carries. */
    public private(set) StatusCode $status = StatusCode::UnsupportedMediaType;

    /** @var array<string, string> the header fields the answer carries */
    public private(set) array $headers = [];

    /** @var list<string> the media types the API reads */
    public private(set) array $accepted = [];

    private function __construct(string $message)
    {
        parent::__construct(errorCode: RestCode::UnsupportedMediaType, message: $message);
    }

    /** @param list<string> $accepted the media types the API reads */
    public static function notAccepted(array $accepted): self
    {
        $failure = new self('The request content must be ' . implode(' or ', array_map(self::quote(...), $accepted)) . ', in UTF-8.');
        $failure->accepted = $accepted;
        $failure->headers = ['Accept' => implode(', ', $accepted)];

        return $failure;
    }

    /** @param list<string> $accepted the patch formats the API takes */
    public static function notAPatch(array $accepted): self
    {
        $failure = new self('A PATCH request carries a patch document: ' . implode(' or ', array_map(self::quote(...), $accepted)) . ', in UTF-8.');
        $failure->accepted = $accepted;
        $failure->headers = ['Accept-Patch' => implode(', ', $accepted), 'Accept' => implode(', ', $accepted)];

        return $failure;
    }

    public static function jsonApiParameters(): self
    {
        $failure = new self('JSON:API content takes no media type parameter but "ext" and "profile", and no extension.');
        $failure->accepted = ['application/vnd.api+json'];
        $failure->headers = ['Accept' => 'application/vnd.api+json'];

        return $failure;
    }
}
