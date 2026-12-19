<?php

declare(strict_types=1);

namespace KaririCode\RestApi\Tests\Unit\ValueObject;

use DateTimeImmutable;
use KaririCode\RestApi\Core\Cursors;
use KaririCode\RestApi\Enum\CursorEdge;
use KaririCode\RestApi\Exception\InvalidCursorException;
use KaririCode\RestApi\Exception\RestConfigurationException;
use KaririCode\RestApi\ValueObject\CursorAudience;
use KaririCode\RestApi\ValueObject\CursorScope;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(CursorScope::class)]
#[CoversClass(CursorAudience::class)]
#[UsesClass(Cursors::class)]
#[UsesClass(CursorEdge::class)]
#[UsesClass(InvalidCursorException::class)]
#[CoversClass(RestConfigurationException::class)]
final class CursorScopeTest extends TestCase
{
    #[Test]
    public function theVersionAndByteLengthsPreserveEveryBoundary(): void
    {
        $first = new CursorScope('orders', new CursorAudience('ab', 'c', 'é:0'), '', 'id');
        $second = new CursorScope('orders', new CursorAudience('a', 'bc', 'é:0'), '', 'id');

        self::assertSame('kc-scope-v1:6:orders2:ab1:c4:é:00:2:id', $first->canonical());
        self::assertNotSame($first->canonical(), $second->canonical());
        self::assertSame('kc-scope-v1:1:01:01:01:01:01:0', (new CursorScope('0', new CursorAudience('0', '0', '0'), '0', '0'))->canonical());
    }

    #[Test]
    #[Group('fail-closed')]
    public function onlyTheFilterMayBeEmpty(): void
    {
        foreach ([['', 'p', 'a'], ['t', '', 'a'], ['t', 'p', '']] as [$tenant, $principal, $authorization]) {
            try {
                new CursorAudience($tenant, $principal, $authorization);
                self::fail('Accepted an incomplete audience');
            } catch (RestConfigurationException $error) {
                self::assertSame('[REST_4570] A cursor audience requires a tenant, a principal and an authorization identity.', $error->getMessage());
            }
        }

        foreach ([['', 'id'], ['orders', '']] as [$resource, $sort]) {
            try {
                new CursorScope($resource, new CursorAudience('t', 'p', 'a'), '', $sort);
                self::fail('Accepted an incomplete scope');
            } catch (RestConfigurationException $error) {
                self::assertSame('[REST_4570] A cursor scope requires a resource and a sort.', $error->getMessage());
            }
        }
    }

    #[Test]
    #[Group('fail-closed')]
    public function eachIdentityBindsTheWalkIndependently(): void
    {
        $audience = new CursorAudience('shop', 'buyer', 'policy-1');
        $scope = new CursorScope('orders', $audience, 'paid', '-date,id');
        $cursors = new Cursors(random_bytes(32));
        $now = new DateTimeImmutable('@1000');
        $token = $cursors->issue([42], $scope, $now);
        $others = [
            'tenant' => new CursorScope('orders', new CursorAudience('other', 'buyer', 'policy-1'), 'paid', '-date,id'),
            'principal' => new CursorScope('orders', new CursorAudience('shop', 'other', 'policy-1'), 'paid', '-date,id'),
            'authorization' => new CursorScope('orders', new CursorAudience('shop', 'buyer', 'policy-2'), 'paid', '-date,id'),
            'resource' => new CursorScope('invoices', $audience, 'paid', '-date,id'),
            'filter' => new CursorScope('orders', $audience, '', '-date,id'),
            'sort' => new CursorScope('orders', $audience, 'paid', 'id,-date'),
        ];

        self::assertSame($token, $cursors->issue([42], $scope->canonical(), $now));

        foreach ($others as $case => $other) {
            try {
                $cursors->read($token, CursorEdge::After, $other, $now);
                self::fail($case);
            } catch (InvalidCursorException $error) {
                self::assertSame('page[after]', $error->parameter, $case);
            }
        }
    }
}
