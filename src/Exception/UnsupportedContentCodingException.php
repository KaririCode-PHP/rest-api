<?php

declare(strict_types=1);

namespace KaririCode\RestApi\Exception;

use KaririCode\Exception\ProtocolException;
use KaririCode\Http\Enum\StatusCode;

// ── Exception: UnsupportedContentCodingException ─────────────────────
// Request content with a content coding (code 4505).
// ─────────────────────────────────────────────────────────────────────

/**
 * The request content is encoded (Content-Encoding), which the API does
 * not read; the answer carries Accept-Encoding: identity and the status
 * 415 (RFC 9110 §15.5.16).
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-006): a kariricode/contract Protocol failure, code REST_4505
 * (RestCode::UnsupportedContentCoding). Its private constructor fixes the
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
 * use KaririCode\RestApi\Exception\RestCode;
 * use KaririCode\RestApi\Exception\UnsupportedContentCodingException;
 *
 * $request = new ServerRequest(
 *     'POST',
 *     '/orders',
 *     ['Content-Type' => 'application/json', 'Content-Encoding' => 'gzip'],
 *     (new HttpFactory())->createStream('...'),
 * );
 *
 * try {
 *     (new JsonBody())->read($request);
 * } catch (UnsupportedContentCodingException $e) {
 *     $refused = $e;
 * }
 *
 * assert(isset($refused));
 * assert($refused->errorCode === RestCode::UnsupportedContentCoding);
 * assert($refused->status->code() === 415);
 * ```
 *
 * References: RFC 9110 §8.4, §12.5.3, §15.5.16; ADR-003; KaririCode
 * Specification 4.8.1 §8.4; ADR-005, ADR-006.
 *
 * @see https://github.com/KaririCode-PHP/exception/blob/main/CODE-BLOCKS.md
 *
 * @api
 */
final class UnsupportedContentCodingException extends ProtocolException implements RequestRejectedException
{
    /** The status the answer carries. */
    public private(set) StatusCode $status = StatusCode::UnsupportedMediaType;

    /** @var array<string, string> the header fields the answer carries */
    public private(set) array $headers = ['Accept-Encoding' => 'identity'];

    private function __construct(string $message)
    {
        parent::__construct(errorCode: RestCode::UnsupportedContentCoding, message: $message);
    }

    public static function encoded(): self
    {
        return new self('The request content must not be encoded: send it without Content-Encoding.');
    }
}
