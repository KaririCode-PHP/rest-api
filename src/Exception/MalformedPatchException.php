<?php

declare(strict_types=1);

namespace KaririCode\RestApi\Exception;

use KaririCode\Exception\ProtocolException;
use KaririCode\Http\Enum\StatusCode;

// ── Exception: MalformedPatchException ───────────────────────────────
// A JSON Patch document out of the grammar of RFC 6902 (code 4507).
// ─────────────────────────────────────────────────────────────────────

/**
 * The request carries a JSON Patch document that RFC 6902 does not allow:
 * not an array of operations, an operation without the members its kind
 * needs, a path or from that is not a JSON Pointer, or a move into the
 * children of what it moves. The document is wrong whatever the resource
 * holds, so the API answers 400 (RFC 5789 §2.2, "Malformed patch
 * document"). The position of the operation, from 0, is typed data.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-006): a kariricode/contract Protocol failure, code REST_4507
 * (RestCode::MalformedPatch). Its private constructor fixes the code;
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
 * use KaririCode\RestApi\Core\PatchBody;
 * use KaririCode\RestApi\Exception\MalformedPatchException;
 *
 * $request = new ServerRequest(
 *     'PATCH',
 *     '/orders/7',
 *     ['Content-Type' => 'application/json-patch+json'],
 *     (new HttpFactory())->createStream('[{"op":"add"}]'),
 * );
 *
 * try {
 *     (new PatchBody())->apply($request, ['status' => 'open']);
 * } catch (MalformedPatchException $e) {
 *     $refused = $e;
 * }
 *
 * assert(isset($refused));
 * assert($refused->operation === 0 && $refused->status->code() === 400);
 * ```
 *
 * References: RFC 6902 §3, §4, §5; RFC 6901 §3; RFC 5789 §2.2; ADR-010;
 * KaririCode Specification 4.8.1 §8.4; ADR-005, ADR-006.
 *
 * @see https://github.com/KaririCode-PHP/exception/blob/main/CODE-BLOCKS.md
 *
 * @api
 */
final class MalformedPatchException extends ProtocolException implements RequestRejectedException
{
    /** The status the answer carries. */
    public private(set) StatusCode $status = StatusCode::BadRequest;

    /** @var array<string, string> the header fields the answer carries */
    public private(set) array $headers = [];

    /** The position of the operation, from 0; null when the document is not a list of operations. */
    public private(set) ?int $operation = null;

    private function __construct(string $message)
    {
        parent::__construct(errorCode: RestCode::MalformedPatch, message: $message);
    }

    public static function notOperations(): self
    {
        return new self('A JSON Patch document is an array of operations, each a JSON object.');
    }

    public static function operationOutOfGrammar(int $operation): self
    {
        $failure = new self('A JSON Patch operation has an "op" among add, remove, replace, move, copy and test, a "path", a "value" for add, replace and test, and a "from" for move and copy.');
        $failure->operation = $operation;

        return $failure;
    }

    public static function notAPointer(int $operation): self
    {
        $failure = new self('A JSON Patch "path" or "from" is a JSON Pointer: empty, or "/" and the tokens, with "~" only in "~0" and "~1".');
        $failure->operation = $operation;

        return $failure;
    }

    public static function moveIntoItsChildren(int $operation): self
    {
        $failure = new self('A JSON Patch "move" cannot take a value into its own children: "from" is not a prefix of "path".');
        $failure->operation = $operation;

        return $failure;
    }
}
