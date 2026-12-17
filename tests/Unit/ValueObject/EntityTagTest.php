<?php

declare(strict_types=1);

namespace KaririCode\RestApi\Tests\Unit\ValueObject;

use KaririCode\RestApi\Exception\RestConfigurationException;
use KaririCode\RestApi\ValueObject\EntityTag;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(EntityTag::class)]
#[CoversClass(RestConfigurationException::class)]
final class EntityTagTest extends TestCase
{
    #[Test]
    public function aTagIsItsOpaquePartQuotedAndMarkedWhenWeak(): void
    {
        self::assertSame(['v7', false, '"v7"'], [(new EntityTag('v7'))->opaque, (new EntityTag('v7'))->weak, (new EntityTag('v7'))->field]);
        self::assertSame('W/"v7"', (new EntityTag('v7', weak: true))->field);
        self::assertSame('""', (new EntityTag(''))->field);
        self::assertSame("\"!#~\x80\xFF\"", (new EntityTag("!#~\x80\xFF"))->field);
    }

    #[Test]
    public function theTagOfContentIsItsSha256InBase64Url(): void
    {
        $tag = EntityTag::ofContent('{"id":7}');

        self::assertSame(rtrim(strtr(base64_encode(hash('sha256', '{"id":7}', true)), '+/', '-_'), '='), $tag->opaque);
        self::assertSame(43, strlen($tag->opaque));
        self::assertFalse($tag->weak);
        self::assertNotSame($tag->opaque, EntityTag::ofContent('{"id":8}')->opaque);
        self::assertSame('47DEQpj8HBSa-_TImW-5JCeuQeRkm5NMpJWZG3hSuFU', EntityTag::ofContent('')->opaque);
    }

    /** @return iterable<string, array{EntityTag, EntityTag, bool, bool}> */
    public static function comparisons(): iterable
    {
        yield 'two strong, equal' => [new EntityTag('1'), new EntityTag('1'), true, true];
        yield 'strong and weak, equal' => [new EntityTag('1'), new EntityTag('1', weak: true), false, true];
        yield 'weak and strong, equal' => [new EntityTag('1', weak: true), new EntityTag('1'), false, true];
        yield 'two weak, equal' => [new EntityTag('1', weak: true), new EntityTag('1', weak: true), false, true];
        yield 'two strong, different' => [new EntityTag('1'), new EntityTag('2'), false, false];
        yield 'two weak, different' => [new EntityTag('1', weak: true), new EntityTag('2', weak: true), false, false];
    }

    #[Test]
    #[DataProvider('comparisons')]
    public function comparisonFollowsSection8_8_3_2(EntityTag $one, EntityTag $other, bool $strong, bool $weak): void
    {
        self::assertSame([$strong, $weak], [$one->matches($other, weakly: false), $one->matches($other, weakly: true)]);
    }

    /** @return iterable<string, array{string}> */
    public static function badOpaques(): iterable
    {
        yield 'a quote' => ['a"b'];
        yield 'a space' => ['a b'];
        yield 'a control character' => ["a\x7Fb"];
        yield 'a new line' => ["a\nb"];
    }

    #[Test]
    #[DataProvider('badOpaques')]
    public function aCharacterATagCannotHoldIsRefused(string $opaque): void
    {
        $this->expectExceptionObject(RestConfigurationException::invalidSetting('entity tag', 'holds only "!", "#" to "~" and bytes beyond ASCII, no space, quote or control character'));

        new EntityTag($opaque);
    }
}
