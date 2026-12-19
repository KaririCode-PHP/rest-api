<?php

declare(strict_types=1);

namespace KaririCode\RestApi\Tests\Unit\Integration\Http;

use DateTimeImmutable;
use KaririCode\Http\Core\Message\Response;
use KaririCode\Http\Core\Message\ServerRequest;
use KaririCode\RestApi\Core\CursorKeyRing;
use KaririCode\RestApi\Core\Cursors;
use KaririCode\RestApi\Enum\CursorEdge;
use KaririCode\RestApi\Exception\InvalidCursorException;
use KaririCode\RestApi\Integration\Http\RequestCursor;
use KaririCode\RestApi\Integration\Http\RestProblemMiddleware;
use KaririCode\RestApi\ValueObject\Cursor;
use KaririCode\RestApi\ValueObject\CursorAudience;
use KaririCode\RestApi\ValueObject\CursorScope;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * `page[after]` and `page[before]` over HTTP (ADR-013; kariricode/query-filter
 * ADR-008): the cursor of a request is read for its scope, a range is
 * refused, a tampered, expired or foreign cursor answers 400 with
 * REST_4509 through RestProblemMiddleware, and the rest of the query
 * reaches the reader of the filter, the sort and the page size.
 */
#[CoversClass(RequestCursor::class)]
#[UsesClass(Cursors::class)]
#[UsesClass(Cursor::class)]
#[UsesClass(CursorKeyRing::class)]
#[UsesClass(CursorAudience::class)]
#[UsesClass(CursorScope::class)]
#[UsesClass(CursorEdge::class)]
#[UsesClass(InvalidCursorException::class)]
#[UsesClass(RestProblemMiddleware::class)]
final class RequestCursorTest extends TestCase
{
    private const string SCOPE = 'GET /orders filter[status]=paid sort=-created_at,id caller=7';

    #[Test]
    public function aRequestWithoutACursorAsksForTheFirstPage(): void
    {
        foreach ([[], ['page' => ['size' => '20']], ['page' => 'first']] as $query) {
            self::assertNull(self::reader()->read(self::request($query), self::SCOPE, self::now()));
        }
    }

    #[Test]
    public function theCursorOfEachEdgeIsRead(): void
    {
        $cursor = self::cursors()->issue([1734000000, 42], self::SCOPE, self::now());

        foreach (CursorEdge::cases() as $edge) {
            $read = self::reader()->read(self::request(['page' => [$edge->value => $cursor, 'size' => '2']]), self::SCOPE, self::now());

            self::assertNotNull($read);
            self::assertSame($edge, $read->edge);
            self::assertSame([1734000000, 42], $read->keys);
        }
    }

    #[Test]
    #[Group('fail-closed')]
    public function bothEdgesHonorRotationAndRejectAnotherTenantWithTheSamePublicProblem(): void
    {
        $now = self::now();
        $active = self::cursors();
        $old = new Cursors(random_bytes(32), 60);
        $ring = new CursorKeyRing($active, [$old]);
        $reader = new RequestCursor($ring);
        $scope = new CursorScope('orders', new CursorAudience('north', '7', 'buyer'), 'paid', 'id');
        $other = new CursorScope('orders', new CursorAudience('south', '7', 'buyer'), 'paid', 'id');

        foreach (CursorEdge::cases() as $edge) {
            $token = $old->issue([42], $scope, $now);
            $request = self::request(['page' => [$edge->value => $token]]);
            $next = self::request(['page' => [$edge->value => $ring->issue([43], $scope, $now)]]);
            $previous = $reader->read($request, $scope, $now);
            self::assertNotNull($previous);
            self::assertSame($edge, $previous->edge);
            self::assertSame([42], $previous->keys);
            self::assertSame([43], $reader->read($next, $scope, $now)?->keys);

            $cases = [
                'tenant' => self::handler($other, $now, $reader),
                'expiry' => self::handler($scope, $now->modify('+60 seconds'), $reader),
                'removal' => self::handler($scope, $now, new RequestCursor(new CursorKeyRing($active))),
            ];

            foreach ($cases as $case => $handler) {
                $response = (new RestProblemMiddleware())->process($request, $handler);
                $detail = 'The "' . $edge->parameter() . '" parameter holds no cursor this API issued.';
                self::assertSame(400, $response->getStatusCode(), $case);
                self::assertSame(['type' => 'about:blank', 'title' => 'Bad Request', 'status' => 400, 'detail' => $detail, 'code' => 'REST_4509'], json_decode((string) $response->getBody(), true), $case);
            }
        }
    }

    #[Test]
    #[Group('fail-closed')]
    public function aRangeBetweenTwoCursorsIsRefused(): void
    {
        $cursor = self::cursors()->issue([42], self::SCOPE, self::now());

        try {
            self::reader()->read(self::request(['page' => ['after' => $cursor, 'before' => $cursor]]), self::SCOPE, self::now());
            self::fail('a range was read');
        } catch (InvalidCursorException $error) {
            self::assertSame('[REST_4509] A page is read after a cursor or before one, not between two.', $error->getMessage());
            self::assertSame('', $error->parameter);
        }
    }

    #[Test]
    #[Group('fail-closed')]
    public function aTamperedExpiredOrForeignCursorAnswersBadRequest(): void
    {
        $cursor = self::cursors()->issue([42], self::SCOPE, self::now());
        $cases = [
            'tampered' => [['page' => ['after' => strrev($cursor)]], self::now(), self::SCOPE, 'The "page[after]" parameter holds no cursor this API issued.'],
            'not a text' => [['page' => ['before' => [$cursor]]], self::now(), self::SCOPE, 'The "page[before]" parameter holds no cursor this API issued.'],
            'expired' => [['page' => ['after' => $cursor]], self::now()->modify('+1 hour'), self::SCOPE, 'The cursor of "page[after]" has expired; the walk starts again from the first page.'],
            'of another caller' => [['page' => ['before' => $cursor]], self::now(), str_replace('caller=7', 'caller=8', self::SCOPE), 'The cursor of "page[before]" was issued for another collection, filter, sort or caller.'],
        ];

        foreach ($cases as $case => [$query, $now, $scope, $detail]) {
            $response = (new RestProblemMiddleware())->process(self::request($query), self::handler($scope, $now));

            self::assertSame(400, $response->getStatusCode(), $case);
            self::assertSame('application/problem+json', $response->getHeaderLine('Content-Type'), $case);
            self::assertSame(['type' => 'about:blank', 'title' => 'Bad Request', 'status' => 400, 'detail' => $detail, 'code' => 'REST_4509'], json_decode((string) $response->getBody(), true), $case);
        }
    }

    #[Test]
    public function theQueryReaderGetsEverythingButTheCursor(): void
    {
        $cases = [
            'size and filter stay' => [['filter' => ['status' => 'paid'], 'page' => ['after' => 'c', 'size' => '2']], ['filter' => ['status' => 'paid'], 'page' => ['size' => '2']]],
            'a cursor alone leaves no page' => [['sort' => 'id', 'page' => ['before' => 'c']], ['sort' => 'id']],
            'a page that is not a group stays' => [['page' => 'c'], ['page' => 'c']],
            'no page' => [['sort' => 'id'], ['sort' => 'id']],
        ];

        foreach ($cases as $case => [$query, $expected]) {
            self::assertSame($expected, self::reader()->query(self::request($query)), $case);
        }
    }

    #[Test]
    public function aLinkCarriesTheCursorOnItsEdgeAndKeepsTheQuery(): void
    {
        $request = self::request(['filter' => ['status' => 'paid'], 'page' => ['before' => 'old', 'size' => '2']]);

        self::assertSame('/orders?filter[status]=paid&page[size]=2&page[after]=next', rawurldecode(self::reader()->href($request, CursorEdge::After, 'next')));
        self::assertSame('/orders?filter[status]=paid&page[size]=2&page[before]=prev', rawurldecode(self::reader()->href($request, CursorEdge::Before, 'prev')));
        self::assertSame('/?page[after]=c', rawurldecode(self::reader()->href(new ServerRequest('GET', ''), CursorEdge::After, 'c')));
    }

    private static function handler(string|CursorScope $scope, DateTimeImmutable $now, ?RequestCursor $reader = null): RequestHandlerInterface
    {
        return new class ($reader ?? self::reader(), $scope, $now) implements RequestHandlerInterface {
            public function __construct(
                private RequestCursor $cursor,
                private string|CursorScope $scope,
                private DateTimeImmutable $now,
            ) {}

            #[\Override]
            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                $this->cursor->read($request, $this->scope, $this->now);

                return new Response(200);
            }
        };
    }

    /** @param array<string, mixed> $query */
    private static function request(array $query): ServerRequestInterface
    {
        return (new ServerRequest('GET', '/orders'))->withQueryParams($query);
    }

    private static function reader(): RequestCursor
    {
        return new RequestCursor(self::cursors());
    }

    private static function cursors(): Cursors
    {
        return new Cursors(str_repeat('k', 32));
    }

    private static function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('2026-12-18T12:00:00Z');
    }
}
