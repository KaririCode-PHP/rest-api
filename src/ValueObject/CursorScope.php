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
 * Thread-safety: immutable.
 * Side effects: none.
 * Example:
 *     $scope = new CursorScope('orders', 'tenant-1', 'user-1', 'policy-2', 'filter', 'sort');
 *
 * References: ADR-014.
 * @api
 */
final readonly class CursorScope
{
    public function __construct(
        private string $resource,
        private string $tenant,
        private string $principal,
        private string $authorization,
        private string $filter,
        private string $sort,
    ) {
        if ($resource === '' || $tenant === '' || $principal === '' || $authorization === '' || $sort === '') {
            throw RestConfigurationException::cursorSettings();
        }
    }

    public function canonical(): string
    {
        $parts = [$this->resource, $this->tenant, $this->principal, $this->authorization, $this->filter, $this->sort];

        return "kc-scope-v1:" . implode('', array_map(static fn(string $part): string => strlen($part) . ':' . $part, $parts));
    }
}
