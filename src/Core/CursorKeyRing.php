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
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\RestApi\Core\CursorKeyRing;
 * use KaririCode\RestApi\Core\Cursors;
 * use KaririCode\RestApi\Enum\CursorEdge;
 *
 * $key = str_repeat('k', 32);   // 32 random bytes or more in a real application
 * $now = new DateTimeImmutable('2027-01-10 12:00:00 UTC');
 * $old = new Cursors($key);
 * $ring = new CursorKeyRing(new Cursors(str_repeat('n', 32)), [$old]);
 *
 * // a cursor issued before the key was rotated is still honoured
 * $cursor = $old->issue([812], 'orders', $now);
 *
 * assert($ring->read($cursor, CursorEdge::After, 'orders', $now)->keys === [812]);
 * ```
 *
 * References: ADR-015.
 *
 * @api
 */
final readonly class CursorKeyRing
{
    /** @var list<Cursors> */
    private array $retired;

    /**
     * @param list<Cursors> $retired
     *
     * @throws RestConfigurationException 4570 unless retired keys form a list of up to three verifiers
     */
    public function __construct(private Cursors $active, array $retired = [])
    {
        if (count($retired) > 3 || !array_is_list($retired)) {
            throw RestConfigurationException::cursorKeyRing();
        }

        // Copy each verifier by value, even if a caller supplied references.
        $this->retired = array_map(self::verifier(...), $retired);
    }

    private static function verifier(mixed $key): Cursors
    {
        return $key instanceof Cursors ? $key : throw RestConfigurationException::cursorKeyRing();
    }

    /** @param list<int> $keys */
    public function issue(array $keys, string|CursorScope $scope, DateTimeImmutable $now): string
    {
        return $this->active->issue(keys: $keys, scope: $scope, now: $now);
    }

    /** @throws InvalidCursorException 4509 if no key accepts this cursor in this scope at this time */
    public function read(string $cursor, CursorEdge $edge, string|CursorScope $scope, DateTimeImmutable $now): Cursor
    {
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
