<?php

declare(strict_types=1);

namespace KaririCode\RestApi\Tests\Unit\ValueObject;

use DateTimeImmutable;
use KaririCode\RestApi\Core\Cursors;
use KaririCode\RestApi\Enum\CursorEdge;
use KaririCode\RestApi\Exception\InvalidCursorException;
use KaririCode\RestApi\ValueObject\CursorScope;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class CursorScopeTest extends TestCase
{
    #[Test]
    public function scopeEncodingSeparatesAmbiguousIdentities(): void
    {
        $first = new CursorScope('orders', 'ab', 'c', 'policy', '', 'id');
        $second = new CursorScope('orders', 'a', 'bc', 'policy', '', 'id');

        self::assertNotSame($first->canonical(), $second->canonical());
        self::assertSame($first->canonical(), (new CursorScope('orders', 'ab', 'c', 'policy', '', 'id'))->canonical());
    }

    #[Test]
    public function aCursorCannotCrossTenants(): void
    {
        $first = new CursorScope('orders', 'tenant-a', 'user', 'policy', '', 'id');
        $second = new CursorScope('orders', 'tenant-b', 'user', 'policy', '', 'id');
        $cursors = new Cursors(key: random_bytes(32));
        $now = new DateTimeImmutable('2026-12-18T00:00:00Z');
        $token = $cursors->issue(keys: [42], scope: $first->canonical(), now: $now);

        $this->expectException(InvalidCursorException::class);
        $cursors->read(cursor: $token, edge: CursorEdge::After, scope: $second->canonical(), now: $now);
    }
}
