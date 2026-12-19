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
 *     new CursorAudience(tenant: 'shop', principal: '42', authorization: 'grants-7');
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
