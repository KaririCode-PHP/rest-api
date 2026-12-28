<?php

declare(strict_types=1);

namespace KaririCode\RestApi\Integration\Http;

use DateTimeImmutable;
use KaririCode\RestApi\Core\CursorKeyRing;
use KaririCode\RestApi\Core\Cursors;
use KaririCode\RestApi\Enum\CursorEdge;
use KaririCode\RestApi\Exception\InvalidCursorException;
use KaririCode\RestApi\ValueObject\Cursor;
use KaririCode\RestApi\ValueObject\CursorScope;
use Psr\Http\Message\ServerRequestInterface;

// ── Service: RequestCursor ───────────────────────────────────────────
// The cursor of a request, and the links that carry the next ones.
// ─────────────────────────────────────────────────────────────────────

/**
 * Reads `page[after]` or `page[before]` of the JSON:API cursor pagination
 * profile from a request through `Cursors` or `CursorKeyRing`, gives the rest of the query
 * to the reader of the filter, the sort and `page[size]`
 * (kariricode/query-filter's `QueryParser`, say), and writes the hrefs of
 * the `next` and `prev` links with the cursors of the last and the first
 * row. A request with both parameters asks for a range, which is refused.
 *
 * Preconditions: the scope names the collection, the filter, the sort and
 * the caller, the same when a cursor is issued and when it is read.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Http\Core\Message\ServerRequest;
 * use KaririCode\RestApi\Core\Cursors;
 * use KaririCode\RestApi\Integration\Http\RequestCursor;
 *
 * $key = str_repeat('k', 32);   // 32 random bytes or more in a real application
 * $now = new DateTimeImmutable('2027-01-10 12:00:00 UTC');
 * $cursors = new Cursors($key);
 * $pages = new RequestCursor($cursors);
 * $after = $cursors->issue([812], 'orders', $now);
 *
 * $request = (new ServerRequest('GET', '/orders'))
 *     ->withQueryParams(['page' => ['after' => $after, 'size' => '20']]);
 *
 * assert($pages->read($request, 'orders', $now)?->keys === [812]);
 * assert($pages->query($request) === ['page' => ['size' => '20']]);   // for the query parser
 * ```
 *
 * References: JSON:API "Cursor Pagination" profile; ADR-013, ADR-014, ADR-015;
 * kariricode/query-filter ADR-008.
 *
 * @api
 */
final readonly class RequestCursor
{
    public function __construct(private Cursors|CursorKeyRing $cursors) {}

    /**
     * The cursor of `page[after]` or `page[before]`, read for the scope;
     * null for a request with neither, the first page.
     *
     * @throws InvalidCursorException 4509 for both parameters, or a cursor this API did not issue, issued for another scope, or expired
     */
    public function read(ServerRequestInterface $request, string|CursorScope $scope, DateTimeImmutable $now): ?Cursor
    {
        $page = self::page($request->getQueryParams());
        $edges = array_values(array_filter(CursorEdge::cases(), static fn(CursorEdge $edge): bool => array_key_exists($edge->value, $page)));

        if (count($edges) > 1) {
            throw InvalidCursorException::rangeNotSupported();
        }

        if ($edges === []) {
            return null;
        }

        return $this->cursors->read(cursor: self::text($page[$edges[0]->value]), edge: $edges[0], scope: $scope, now: $now);
    }

    /**
     * The query of the request without `page[after]` and `page[before]`:
     * what the reader of the filter, the sort and `page[size]` takes.
     *
     * @return array<array-key, mixed>
     */
    public function query(ServerRequestInterface $request): array
    {
        $query = $request->getQueryParams();

        if (isset($query['page']) && is_array($query['page'])) {
            $query['page'] = array_diff_key($query['page'], array_flip(array_column(CursorEdge::cases(), 'value')));
        }

        if (($query['page'] ?? null) === []) {
            unset($query['page']);
        }

        return $query;
    }

    /**
     * The path and query of the request with the cursor on the edge: the
     * href of a `next` link after the last row, or of a `prev` link before
     * the first one.
     */
    public function href(ServerRequestInterface $request, CursorEdge $edge, string $cursor): string
    {
        $query = $this->query($request);
        $query['page'] = [...self::page($query), $edge->value => $cursor];
        $path = $request->getUri()->getPath();

        return ($path === '' ? '/' : $path) . '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * The members of `page`; none when the query has no `page` group.
     *
     * @param array<array-key, mixed> $query
     *
     * @return array<array-key, mixed>
     */
    private static function page(array $query): array
    {
        return isset($query['page']) && is_array($query['page']) ? $query['page'] : [];
    }

    /** The cursor a parameter holds; a parameter that is not a text holds none. */
    private static function text(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }
}
