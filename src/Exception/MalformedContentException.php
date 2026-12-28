<?php

declare(strict_types=1);

namespace KaririCode\RestApi\Exception;

use KaririCode\Exception\ProtocolException;
use KaririCode\Http\Enum\StatusCode;

// ── Exception: MalformedContentException ─────────────────────────────
// Request content that does not parse (code 4503).
// ─────────────────────────────────────────────────────────────────────

/**
 * The request content is not JSON, nests arrays and objects deeper than
 * the API takes, or is a JSON scalar where the API reads an object or an
 * array; the API answers 400. The parser's own words never reach the
 * message (E-047).
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-006): a kariricode/contract Protocol failure, code REST_4503
 * (RestCode::MalformedContent). Its private constructor fixes the code;
 * each named constructor states one rule. It implements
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
 * use KaririCode\RestApi\Exception\MalformedContentException;
 * use KaririCode\RestApi\Exception\RestCode;
 *
 * $request = new ServerRequest(
 *     'POST',
 *     '/orders',
 *     ['Content-Type' => 'application/json'],
 *     (new HttpFactory())->createStream('{"total":'),
 * );
 *
 * try {
 *     (new JsonBody())->read($request);
 * } catch (MalformedContentException $e) {
 *     $refused = $e;
 * }
 *
 * assert(isset($refused));
 * assert($refused->errorCode === RestCode::MalformedContent && $refused->status->code() === 400);
 * ```
 *
 * References: RFC 8259; RFC 9110 §15.5.1; ADR-003; KaririCode
 * Specification 4.8.1 §8.4; ADR-005, ADR-006.
 *
 * @see https://github.com/KaririCode-PHP/exception/blob/main/CODE-BLOCKS.md
 *
 * @api
 */
final class MalformedContentException extends ProtocolException implements RequestRejectedException
{
    /** The status the answer carries. */
    public private(set) StatusCode $status = StatusCode::BadRequest;

    /** @var array<string, string> the header fields the answer carries */
    public private(set) array $headers = [];

    /** The depth the API takes, for tooDeep(). */
    public private(set) int $limit = 0;

    private function __construct(string $message)
    {
        parent::__construct(errorCode: RestCode::MalformedContent, message: $message);
    }

    public static function incompleteBody(): self
    {
        return new self('The request body ended before the content was complete.');
    }

    public static function notJson(): self
    {
        return new self('The request content is not JSON.');
    }

    public static function tooDeep(int $limit): self
    {
        $failure = new self('The request content nests arrays and objects deeper than ' . $limit . ' levels.');
        $failure->limit = $limit;

        return $failure;
    }

    public static function notObjectOrArray(): self
    {
        return new self('The request content is not a JSON object or array.');
    }
}
