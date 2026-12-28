<?php

declare(strict_types=1);

namespace KaririCode\RestApi\ValueObject;

use KaririCode\RestApi\Exception\RestConfigurationException;

// ── Value: CursorAudience ────────────────────────────────────────────
// The caller and effective access rights of an authorized walk.
// ─────────────────────────────────────────────────────────────────────

/**
 * Identifies the tenant, principal and effective grants of a cursor walk.
 *
 * Preconditions: supply stable, non-empty identities from the server after
 * authorization. Change the authorization identity when access changes.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\RestApi\Core\Cursors;
 * use KaririCode\RestApi\Enum\CursorEdge;
 * use KaririCode\RestApi\Exception\InvalidCursorException;
 * use KaririCode\RestApi\ValueObject\CursorAudience;
 * use KaririCode\RestApi\ValueObject\CursorScope;
 *
 * $key = str_repeat('k', 32);   // 32 random bytes or more in a real application
 * $now = new DateTimeImmutable('2027-01-10 12:00:00 UTC');
 * $cursors = new Cursors($key);
 * $mine = new CursorAudience(tenant: 'shop', principal: '42', authorization: 'grants-7');
 * $theirs = new CursorAudience(tenant: 'shop', principal: '43', authorization: 'grants-7');
 *
 * $cursor = $cursors->issue([812], new CursorScope('orders', $mine, '', 'id'), $now);
 *
 * try {
 *     $cursors->read($cursor, CursorEdge::After, new CursorScope('orders', $theirs, '', 'id'), $now);
 * } catch (InvalidCursorException $e) {
 *     $refused = $e;
 * }
 *
 * assert(isset($refused));
 * ```
 *
 * References: ADR-014.
 *
 * @api
 */
final readonly class CursorAudience
{
    /** @throws RestConfigurationException 4570 for an empty identity */
    public function __construct(
        public string $tenant,
        public string $principal,
        public string $authorization,
    ) {
        if ($tenant === '' || $principal === '' || $authorization === '') {
            throw RestConfigurationException::cursorAudience();
        }
    }
}
