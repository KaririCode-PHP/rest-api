<?php

declare(strict_types=1);

namespace KaririCode\RestApi\ValueObject;

use KaririCode\RestApi\Exception\RestConfigurationException;

// ── Value: CachePolicy ───────────────────────────────────────────────
// What caches may do with a response: the Cache-Control field it carries.
// ─────────────────────────────────────────────────────────────────────

/**
 * Labels a response as cacheable or not, the cache constraint of REST: no
 * cache stores it (`no-store`), a cache stores it but asks the server
 * before each use (`no-cache`), or a cache uses it for some seconds
 * (`max-age`). `private` keeps it out of shared caches. Without a label, a
 * cache may compute a freshness of its own from Last-Modified (RFC 9111
 * §4.2.2); a policy says what the API means instead.
 *
 * Preconditions: seconds from 0 to 2^31, the largest delta a cache has to
 * represent (RFC 9111 §1.2.2).
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\RestApi\ValueObject\CachePolicy;
 *
 * $cache = CachePolicy::fresh(60, private: true);
 *
 * assert($cache->field === 'private, max-age=60');
 * assert(CachePolicy::noStore()->field === 'no-store');
 * ```
 *
 * References: RFC 9111 §1.2.2, §4.2.2, §5.2.2; RFC 9110 §15.4.5; Fielding
 * 2000 §5.1.4 (Cache); ADR-008.
 *
 * @api
 */
final readonly class CachePolicy
{
    /** The largest delta-seconds a cache has to represent (RFC 9111 §1.2.2). */
    public const int MAX_SECONDS = 2_147_483_648;

    private function __construct(public string $field) {}

    /** No cache stores the response (RFC 9111 §5.2.2.5). */
    public static function noStore(): self
    {
        return new self('no-store');
    }

    /**
     * A cache stores the response but validates it with the server before
     * each use (RFC 9111 §5.2.2.4); with $private, only the client's own
     * cache stores it (§5.2.2.7).
     */
    public static function revalidate(bool $private = false): self
    {
        return new self($private ? 'private, no-cache' : 'no-cache');
    }

    /**
     * A cache uses the response for $seconds without asking (RFC 9111
     * §5.2.2.1); with $private, only the client's own cache stores it.
     *
     * @throws RestConfigurationException 4570 for seconds below 0 or above 2^31
     */
    public static function fresh(int $seconds, bool $private = false): self
    {
        if ($seconds < 0 || $seconds > self::MAX_SECONDS) {
            throw RestConfigurationException::cacheSecondsOutOfRange();
        }

        return new self(($private ? 'private, ' : '') . 'max-age=' . $seconds);
    }
}
