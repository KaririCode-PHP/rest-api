<?php

declare(strict_types=1);

namespace KaririCode\RestApi\Integration\Http;

use KaririCode\Hateoas\Core\Link\Link;
use KaririCode\Hateoas\Core\Pagination\Page;
use KaririCode\Hateoas\Core\Pagination\PageLinks;
use Psr\Http\Message\ServerRequestInterface;

// ── Service: RequestPageLinks ────────────────────────────────────────
// The page links of a collection, from the request that asked for it.
// ─────────────────────────────────────────────────────────────────────

/**
 * Writes `self`, `first`, `prev`, `next` and `last` for a page of a
 * collection on the path of the request, keeping its query (the filters
 * and the sort kariricode/query-filter reads, say) and setting the page
 * parameters of kariricode/hateoas's `PageLinks`.
 *
 * Preconditions: none.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Hateoas\Core\Pagination\Page;
 * use KaririCode\Http\Core\Message\ServerRequest;
 * use KaririCode\RestApi\Integration\Http\RequestPageLinks;
 *
 * $request = (new ServerRequest('GET', '/orders'))->withQueryParams(['sort' => '-total']);
 *
 * $links = (new RequestPageLinks())->links($request, new Page(number: 2, size: 20, total: 45));
 *
 * assert(array_column($links, 'rel') === ['self', 'first', 'prev', 'next', 'last']);
 * assert($links[3]->href === '/orders?sort=-total&page%5Bnumber%5D=3&page%5Bsize%5D=20');
 * ```
 *
 * References: kariricode/hateoas SPEC-001 §4; JSON:API 1.1 "Pagination";
 * ADR-004.
 *
 * @api
 */
final readonly class RequestPageLinks
{
    public function __construct(private PageLinks $pageLinks = new PageLinks()) {}

    /** @return list<Link> */
    public function links(ServerRequestInterface $request, Page $page): array
    {
        $path = $request->getUri()->getPath();

        return $this->pageLinks->links(path: $path === '' ? '/' : $path, query: $request->getQueryParams(), page: $page);
    }
}
