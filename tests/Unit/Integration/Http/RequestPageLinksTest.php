<?php

declare(strict_types=1);

namespace KaririCode\RestApi\Tests\Unit\Integration\Http;

use KaririCode\Hateoas\Core\Link\Link;
use KaririCode\Hateoas\Core\Pagination\Page;
use KaririCode\Hateoas\Core\Pagination\PageLinks;
use KaririCode\Http\Core\Message\ServerRequest;
use KaririCode\RestApi\Integration\Http\RequestPageLinks;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(RequestPageLinks::class)]
final class RequestPageLinksTest extends TestCase
{
    #[Test]
    public function thePageLinksKeepThePathAndTheQueryOfTheRequest(): void
    {
        $request = (new ServerRequest('GET', '/orders?filter[status]=paid&page[number]=2'))
            ->withQueryParams(['filter' => ['status' => 'paid'], 'page' => ['number' => '2']]);
        $links = (new RequestPageLinks())->links($request, new Page(number: 2, size: 20, total: 45));

        self::assertSame(
            [
                ['self', '/orders?filter%5Bstatus%5D=paid&page%5Bnumber%5D=2&page%5Bsize%5D=20'],
                ['first', '/orders?filter%5Bstatus%5D=paid&page%5Bnumber%5D=1&page%5Bsize%5D=20'],
                ['prev', '/orders?filter%5Bstatus%5D=paid&page%5Bnumber%5D=1&page%5Bsize%5D=20'],
                ['next', '/orders?filter%5Bstatus%5D=paid&page%5Bnumber%5D=3&page%5Bsize%5D=20'],
                ['last', '/orders?filter%5Bstatus%5D=paid&page%5Bnumber%5D=3&page%5Bsize%5D=20'],
            ],
            array_map(static fn(Link $link): array => [$link->rel, $link->href], $links),
        );
    }

    #[Test]
    public function anEmptyPathIsTheRootAndTheParametersCanBeOthers(): void
    {
        $request = new ServerRequest('GET', 'https://api.example.com');
        $links = (new RequestPageLinks(new PageLinks('page', 'per_page')))->links($request, new Page(number: 1, size: 5, more: false));

        self::assertSame([['self', '/?page=1&per_page=5'], ['first', '/?page=1&per_page=5']], array_map(static fn(Link $link): array => [$link->rel, $link->href], $links));
    }
}
