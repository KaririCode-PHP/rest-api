<?php

declare(strict_types=1);

namespace KaririCode\RestApi\Tests\Unit\ValueObject;

use KaririCode\RestApi\Exception\RestConfigurationException;
use KaririCode\RestApi\ValueObject\CachePolicy;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(CachePolicy::class)]
#[UsesClass(RestConfigurationException::class)]
final class CachePolicyTest extends TestCase
{
    /** @return iterable<string, array{CachePolicy, string}> */
    public static function policies(): iterable
    {
        yield 'revalidate' => [CachePolicy::revalidate(), 'no-cache'];
        yield 'revalidate, private' => [CachePolicy::revalidate(private: true), 'private, no-cache'];
        yield 'fresh' => [CachePolicy::fresh(300), 'max-age=300'];
        yield 'fresh, private' => [CachePolicy::fresh(300, private: true), 'private, max-age=300'];
        yield 'fresh for no time' => [CachePolicy::fresh(0), 'max-age=0'];
        yield 'the largest delta' => [CachePolicy::fresh(2_147_483_648), 'max-age=2147483648'];
    }

    #[Test]
    public function aNoStorePolicyPreventsCaching(): void
    {
        self::assertSame('no-store', CachePolicy::noStore()->field);
    }

    #[Test]
    #[DataProvider('policies')]
    public function eachPolicyWritesItsDirectives(CachePolicy $policy, string $field): void
    {
        self::assertSame($field, $policy->field);
    }

    #[Test]
    public function aPolicyIsSharedUnlessAskedToBePrivate(): void
    {
        self::assertSame(
            ['max-age=60', 'private, max-age=60', 'no-cache', 'private, no-cache'],
            [CachePolicy::fresh(60)->field, CachePolicy::fresh(60, private: true)->field, CachePolicy::revalidate()->field, CachePolicy::revalidate(private: true)->field],
        );
    }

    /** @return iterable<string, array{int}> */
    public static function outOfRange(): iterable
    {
        yield 'negative' => [-1];
        yield 'beyond 2^31' => [2_147_483_649];
    }

    #[Test]
    #[DataProvider('outOfRange')]
    public function freshnessIsFrom0To2Pow31Seconds(int $seconds): void
    {
        $this->expectExceptionObject(RestConfigurationException::cacheSecondsOutOfRange());

        CachePolicy::fresh($seconds);
    }
}
