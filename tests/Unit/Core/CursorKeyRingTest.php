<?php

declare(strict_types=1);

namespace KaririCode\RestApi\Tests\Unit\Core;

use DateTimeImmutable;
use KaririCode\RestApi\Core\CursorKeyRing;
use KaririCode\RestApi\Core\Cursors;
use KaririCode\RestApi\Enum\CursorEdge;
use KaririCode\RestApi\Exception\InvalidCursorException;
use KaririCode\RestApi\Exception\RestConfigurationException;
use KaririCode\RestApi\ValueObject\Cursor;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

#[CoversClass(CursorKeyRing::class)]
#[UsesClass(Cursors::class)]
#[UsesClass(Cursor::class)]
#[UsesClass(CursorEdge::class)]
#[UsesClass(InvalidCursorException::class)]
#[CoversClass(RestConfigurationException::class)]
final class CursorKeyRingTest extends TestCase
{
    #[Test]
    public function onlyTheActiveKeyIssuesAndAllFourKeysCanVerify(): void
    {
        $active = new Cursors(random_bytes(32), 300);
        $retired = [new Cursors(random_bytes(32)), new Cursors(random_bytes(32)), new Cursors(random_bytes(32))];
        $ring = new CursorKeyRing($active, $retired);
        $now = new DateTimeImmutable('@1000');

        self::assertSame($active->issue([42], 'orders', $now), $ring->issue([42], 'orders', $now));

        foreach ([$active, ...$retired] as $key) {
            $token = $key->issue([1, 2], 'orders', $now);
            $read = $ring->read($token, CursorEdge::Before, 'orders', $now);
            self::assertSame([1, 2], $read->keys);
            self::assertSame(CursorEdge::Before, $read->edge);
        }
    }

    #[Test]
    #[Group('fail-closed')]
    public function removingAKeyRevokesItsCursorsAndRotationNeverExtendsTheirLifetime(): void
    {
        $now = new DateTimeImmutable('@1000');
        $active = new Cursors(random_bytes(32));
        $old = new Cursors(random_bytes(32), 2);
        $token = $old->issue([42], 'orders', $now);
        $ring = new CursorKeyRing($active, [&$old]);
        $old = $active;
        $afterRemoval = new CursorKeyRing($active);

        self::assertSame([42], $ring->read($token, CursorEdge::After, 'orders', new DateTimeImmutable('@1001'))->keys);
        self::assertSame([42], $afterRemoval->read($ring->issue([42], 'orders', $now), CursorEdge::After, 'orders', $now)->keys);
        self::refused($afterRemoval, $token, $now);
        self::refused($ring, $token, new DateTimeImmutable('@1002'));
        self::refused($ring, str_repeat('x', Cursors::MAX_LENGTH + 1), $now);
        self::refused($ring, '', $now);
    }

    #[Test]
    #[Group('fail-closed')]
    public function theRetiredKeysFormABoundedListOfVerifiers(): void
    {
        $active = new Cursors(random_bytes(32));

        foreach ([['name' => $active], [$active, null], array_fill(0, 4, $active)] as $keys) {
            try {
                (new ReflectionClass(CursorKeyRing::class))->newInstance($active, $keys);
                self::fail('Accepted invalid retired keys');
            } catch (RestConfigurationException $error) {
                self::assertSame('[REST_4570] Retired cursor keys must be a list of at most three Cursors instances.', $error->getMessage());
            }
        }
    }

    private static function refused(CursorKeyRing $ring, string $token, DateTimeImmutable $now): void
    {
        try {
            $ring->read($token, CursorEdge::After, 'orders', $now);
            self::fail('Accepted an invalid cursor');
        } catch (InvalidCursorException $error) {
            self::assertSame('[REST_4509] The "page[after]" parameter holds no cursor this API issued.', $error->getMessage());
            self::assertSame('page[after]', $error->parameter);
        }
    }
}
