<?php

declare(strict_types=1);

namespace KaririCode\RestApi\ValueObject;

use KaririCode\RestApi\Exception\RestConfigurationException;

// ── Value: CursorScope ───────────────────────────────────────────────
// A versioned, unambiguous binding to an authorized collection walk.
// ─────────────────────────────────────────────────────────────────────

/**
 * Binds a cursor to trusted authorization and effective query identities.
 *
 * Preconditions: identities come from the server, not request parameters;
 * filter and sort are canonical representations of the effective query.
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
 * use KaririCode\RestApi\ValueObject\CursorAudience;
 * use KaririCode\RestApi\ValueObject\CursorScope;
 *
 * $key = str_repeat('k', 32);   // 32 random bytes or more in a real application
 * $now = new DateTimeImmutable('2027-01-10 12:00:00 UTC');
 * $audience = new CursorAudience(tenant: 'shop', principal: '42', authorization: 'grants-7');
 * $scope = new CursorScope(resource: 'orders', audience: $audience, filter: '', sort: 'id');
 * $cursors = new Cursors($key);
 *
 * $cursor = $cursors->issue([812], $scope, $now);
 *
 * assert($cursors->read($cursor, CursorEdge::After, $scope, $now)->keys === [812]);
 * ```
 *
 * References: ADR-014.
 *
 * @api
 */
final readonly class CursorScope
{
    /** @throws RestConfigurationException 4570 for an empty resource or sort */
    public function __construct(
        private string $resource,
        private CursorAudience $audience,
        private string $filter,
        private string $sort,
    ) {
        if ($resource === '' || $sort === '') {
            throw RestConfigurationException::cursorScope();
        }
    }

    public function canonical(): string
    {
        $parts = [$this->resource, $this->audience->tenant, $this->audience->principal, $this->audience->authorization, $this->filter, $this->sort];

        return 'kc-scope-v1:' . implode('', array_map(static fn(string $part): string => strlen($part) . ':' . $part, $parts));
    }
}
