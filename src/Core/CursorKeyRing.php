<?php

declare(strict_types=1);

namespace KaririCode\RestApi\Core;

use DateTimeImmutable;
use KaririCode\RestApi\Enum\CursorEdge;
use KaririCode\RestApi\Exception\InvalidCursorException;
use KaririCode\RestApi\Exception\RestConfigurationException;
use KaririCode\RestApi\ValueObject\Cursor;
use KaririCode\RestApi\ValueObject\CursorScope;

// ── Service: CursorKeyRing ───────────────────────────────────────────
// Active signing key and bounded verification keys.
// ─────────────────────────────────────────────────────────────────────

/**
 * Issues with the active key and verifies against a bounded key ring.
 *
 * Preconditions: independent random server-held keys; remove retired keys
 * after the maximum token lifetime or immediately upon compromise.
 * Thread-safety: immutable.
 * Side effects: none.
 * Example: new CursorKeyRing(new Cursors($active), [new Cursors($old)]);
 *
 * References: ADR-015.
 * @api
 */
final readonly class CursorKeyRing
{
    /** @param list<Cursors> $retired */
    public function __construct(private Cursors $active, private array $retired = [])
    {
        if (!array_is_list($retired) || count($retired) > 3 || array_any($retired, static fn(mixed $key): bool => !$key instanceof Cursors)) {
            throw RestConfigurationException::cursorSettings();
        }
    }

    /** @param list<int> $keys */
    public function issue(array $keys, string|CursorScope $scope, DateTimeImmutable $now): string
    {
        return $this->active->issue(keys: $keys, scope: $scope, now: $now);
    }

    public function read(string $cursor, CursorEdge $edge, string|CursorScope $scope, DateTimeImmutable $now): Cursor
    {
        if (strlen($cursor) > Cursors::MAX_LENGTH) {
            throw InvalidCursorException::notIssued($edge->parameter());
        }

        foreach ([$this->active, ...$this->retired] as $key) {
            try {
                return $key->read(cursor: $cursor, edge: $edge, scope: $scope, now: $now);
            } catch (InvalidCursorException) {
                // Do not disclose which verification key matched.
            }
        }

        throw InvalidCursorException::notIssued($edge->parameter());
    }
}
