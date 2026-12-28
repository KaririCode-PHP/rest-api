<?php

declare(strict_types=1);

namespace KaririCode\RestApi\Core;

use DateTimeImmutable;
use KaririCode\RestApi\Enum\CursorEdge;
use KaririCode\RestApi\Exception\InvalidCursorException;
use KaririCode\RestApi\Exception\RestConfigurationException;
use KaririCode\RestApi\ValueObject\Cursor;
use KaririCode\RestApi\ValueObject\CursorScope;
use SensitiveParameter;

// ── Service: Cursors ─────────────────────────────────────────────────
// Page cursors, sealed, bound to a scope, with a lifetime.
// ─────────────────────────────────────────────────────────────────────

/**
 * Issues the cursors of a keyset walk and reads them back. A cursor holds
 * the sort keys of the row it falls on, the moment it expires and a tag
 * of its scope, sealed with HMAC-SHA-256 under the key: a cursor changed
 * by a client, issued for another scope (the collection, the filter, the
 * sort and the caller, as the application writes them) or past its
 * lifetime is refused, and one longer than any this class issues is
 * refused before it is decoded. The keys are readable, not secret: they
 * are those of a row the client was sent. The scope is not readable: the
 * tag is a keyed digest.
 *
 * Preconditions: a key of 32 bytes or more that only the server holds;
 * the scope names everything the walk depends on.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none; the time is passed in.
 *
 * Example:
 *
 * ```php
 * use KaririCode\RestApi\Core\Cursors;
 * use KaririCode\RestApi\Enum\CursorEdge;
 *
 * $key = str_repeat('k', 32);   // 32 random bytes or more in a real application
 * $now = new DateTimeImmutable('2027-01-10 12:00:00 UTC');
 * $cursors = new Cursors(key: $key, lifetime: 900);
 *
 * $next = $cursors->issue(keys: [3, 812], scope: 'orders:tenant-4', now: $now);
 * $read = $cursors->read($next, CursorEdge::After, 'orders:tenant-4', $now);
 *
 * assert($read->keys === [3, 812]);
 * ```
 *
 * References: JSON:API "Cursor Pagination" profile; RFC 2104; ADR-013;
 * kariricode/query-filter ADR-008.
 *
 * @api
 */
final readonly class Cursors
{
    /** The longest cursor read; a longer one is refused before it is decoded. */
    public const int MAX_LENGTH = 512;

    /** The longest lifetime of a cursor, one year in seconds. */
    public const int MAX_LIFETIME = 31_536_000;

    /**
     * @param string $key      the secret that seals the cursors, 32 bytes or more
     * @param int    $lifetime how long a cursor is honoured after it is issued, in seconds
     *
     * @throws RestConfigurationException 4570 for a shorter key or a lifetime out of 1 to 31536000 seconds
     */
    public function __construct(
        #[SensitiveParameter]
        private string $key,
        private int $lifetime = 3600,
    ) {
        if (strlen($key) < 32 || $lifetime < 1 || $lifetime > self::MAX_LIFETIME) {
            throw RestConfigurationException::cursorSettings();
        }
    }

    /**
     * A cursor that falls on the row of the keys, for the scope, honoured
     * until the lifetime from now has passed.
     *
     * @param list<int> $keys the sort keys of the row, in the order of the sort
     *
     * @throws RestConfigurationException 4570 for keys that are not one to eight integers in a list
     */
    public function issue(array $keys, string|CursorScope $scope, DateTimeImmutable $now): string
    {
        if (!Cursor::holds($keys)) {
            throw RestConfigurationException::cursorKeys();
        }

        $payload = json_encode(['k' => $keys, 'x' => $now->getTimestamp() + $this->lifetime, 's' => $this->tag($scope)], JSON_THROW_ON_ERROR);

        return self::encode($payload) . '.' . self::encode($this->seal($payload));
    }

    /**
     * The cursor of the edge, if this API issued it for the scope and its
     * lifetime has not passed.
     *
     * @throws InvalidCursorException 4509 for a cursor this API did not issue, issued for another scope, or expired
     */
    public function read(string $cursor, CursorEdge $edge, string|CursorScope $scope, DateTimeImmutable $now): Cursor
    {
        [$keys, $expiry, $tag] = self::fields($this->open($cursor)) ?? throw InvalidCursorException::notIssued($edge->parameter());

        if (!hash_equals($this->tag($scope), $tag)) {
            throw InvalidCursorException::ofAnotherScope($edge->parameter());
        }

        if ($expiry <= $now->getTimestamp()) {
            throw InvalidCursorException::expired($edge->parameter());
        }

        return new Cursor($edge, $keys);
    }

    /** The payload of a cursor whose seal holds; null for any other text, and for one too long to read. */
    private function open(string $cursor): ?string
    {
        $dot = strlen($cursor) > self::MAX_LENGTH ? false : strpos($cursor, '.');

        if ($dot === false) {
            return null;
        }

        $payload = base64_decode(strtr(substr($cursor, 0, $dot), '-_', '+/'), true);

        return is_string($payload) && hash_equals(self::encode($this->seal($payload)), substr($cursor, $dot + 1)) ? $payload : null;
    }

    /**
     * The keys, the expiry and the scope tag of a payload; null when it is
     * not one this class writes. The seal holds before anything is decoded,
     * so the payload is one this class wrote.
     *
     * @return array{non-empty-list<int>, int, string}|null
     */
    private static function fields(?string $payload): ?array
    {
        return self::shaped(json_decode($payload ?? '', associative: true));
    }

    /** @return array{non-empty-list<int>, int, string}|null */
    private static function shaped(mixed $fields): ?array
    {
        if (!is_array($fields) || !isset($fields['k'], $fields['x'], $fields['s']) || !is_int($fields['x']) || !is_string($fields['s']) || !Cursor::holds($fields['k'])) {
            return null;
        }

        return [$fields['k'], $fields['x'], $fields['s']];
    }

    private function seal(string $payload): string
    {
        return hash_hmac('sha256', "cursor\0" . $payload, $this->key, true);
    }

    /** A keyed digest of the scope: the cursor proves its scope without showing it. */
    private function tag(string|CursorScope $scope): string
    {
        return self::encode(substr(hash_hmac('sha256', "scope\0" . ($scope instanceof CursorScope ? $scope->canonical() : $scope), $this->key, true), 0, 16));
    }

    /** Base64url without padding (RFC 4648 §5): safe in a query parameter. */
    private static function encode(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }
}
