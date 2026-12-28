<?php

declare(strict_types=1);

namespace KaririCode\RestApi\Tests\Unit\Core;

use DateTimeImmutable;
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

/**
 * The cursors of ADR-013: what is issued reads back, for its scope and
 * within its lifetime only, and anything else is refused, before it is
 * decoded when it is longer than any cursor issued.
 */
#[CoversClass(Cursors::class)]
#[CoversClass(Cursor::class)]
#[CoversClass(CursorEdge::class)]
#[UsesClass(InvalidCursorException::class)]
#[UsesClass(RestConfigurationException::class)]
final class CursorsTest extends TestCase
{
    private const string SCOPE = 'GET /orders filter[status]=paid sort=items,id caller=7';

    private const string NOT_ISSUED = '[REST_4509] The "page[before]" parameter holds no cursor this API issued.';

    #[Test]
    public function aCursorReadsBackTheKeysItWasIssuedFor(): void
    {
        $now = self::now();
        $cursor = self::cursors()->issue([3, -812, PHP_INT_MAX], self::SCOPE, $now);

        foreach (CursorEdge::cases() as $edge) {
            $read = self::cursors()->read($cursor, $edge, self::SCOPE, $now);

            self::assertSame($edge, $read->edge);
            self::assertSame([3, -812, PHP_INT_MAX], $read->keys);
        }

        self::assertMatchesRegularExpression('/\A[A-Za-z0-9_-]+\.[A-Za-z0-9_-]{43}\z/', $cursor);
        self::assertLessThanOrEqual(Cursors::MAX_LENGTH, strlen(self::cursors()->issue(array_fill(0, Cursor::MAX_KEYS, PHP_INT_MIN), self::SCOPE, $now)));
        self::assertSame(['page[after]', 'page[before]'], array_map(static fn(CursorEdge $edge): string => $edge->parameter(), CursorEdge::cases()));
    }

    #[Test]
    public function aCursorIsHonouredUntilItsLifetimeHasPassed(): void
    {
        $now = self::now();

        foreach ([60 => new Cursors(self::key(), 60), 3600 => self::cursors()] as $lifetime => $cursors) {
            $cursor = $cursors->issue([1], self::SCOPE, $now);

            self::assertSame([1], $cursors->read($cursor, CursorEdge::After, self::SCOPE, $now->modify('+' . ($lifetime - 1) . ' seconds'))->keys);

            try {
                $cursors->read($cursor, CursorEdge::After, self::SCOPE, $now->modify('+' . $lifetime . ' seconds'));
                self::fail('a cursor read after ' . $lifetime . ' seconds');
            } catch (InvalidCursorException $error) {
                self::assertSame('[REST_4509] The cursor of "page[after]" has expired; the walk starts again from the first page.', $error->getMessage());
                self::assertSame('page[after]', $error->parameter);
            }
        }
    }

    #[Test]
    #[Group('fail-closed')]
    public function aCursorOfAnotherScopeIsRefusedAndDoesNotShowItsScope(): void
    {
        $cursor = self::cursors()->issue([3], self::SCOPE, self::now());

        try {
            self::cursors()->read($cursor, CursorEdge::After, self::SCOPE . ' ', self::now());
            self::fail('a cursor read for another scope');
        } catch (InvalidCursorException $error) {
            self::assertSame('[REST_4509] The cursor of "page[after]" was issued for another collection, filter, sort or caller.', $error->getMessage());
            self::assertSame('page[after]', $error->parameter);
        }

        self::assertStringNotContainsString('orders', (string) base64_decode(strtr(explode('.', $cursor)[0], '-_', '+/'), true));
    }

    #[Test]
    #[Group('fail-closed')]
    public function aCursorTheApiDidNotIssueIsRefused(): void
    {
        $now = self::now();
        $cursor = self::cursors()->issue([3, 812], self::SCOPE, $now);
        [$payload, $seal] = explode('.', $cursor);
        $forged = [
            'a key changed' => self::encode(str_replace('812', '813', (string) base64_decode(strtr($payload, '-_', '+/'), true))) . '.' . $seal,
            'a seal changed' => $payload . '.' . strrev($seal),
            'a seal cut short' => $payload . '.' . substr($seal, 0, -1),
            'no seal' => $payload,
            'a second dot' => $cursor . '.',
            'not base64url' => '!' . $cursor,
            'empty' => '',
            'sealed with another key' => (new Cursors(str_repeat('o', 32)))->issue([3, 812], self::SCOPE, $now),
        ];

        foreach ($forged as $case => $text) {
            self::assertNotIssued($text, $case);
        }
    }

    #[Test]
    #[Group('fail-closed')]
    public function aSealedPayloadOfAnotherShapeIsRefused(): void
    {
        $later = self::now()->getTimestamp() + 60;
        $tag = self::encode(substr(hash_hmac('sha256', "scope\0" . self::SCOPE, self::key(), true), 0, 16));
        $payloads = [
            'not JSON' => 'k',
            'a list, not an object' => [[3], $later, $tag],
            'no keys' => ['x' => $later, 's' => $tag],
            'an empty list of keys' => ['k' => [], 'x' => $later, 's' => $tag],
            'a key in text' => ['k' => ['3'], 'x' => $later, 's' => $tag],
            'no expiry' => ['k' => [3], 's' => $tag],
            'an expiry in text' => ['k' => [3], 'x' => (string) $later, 's' => $tag],
            'no scope' => ['k' => [3], 'x' => $later],
            'a scope that is a number' => ['k' => [3], 'x' => $later, 's' => 7],
            'longer than any cursor issued' => ['k' => [3], 'x' => $later, 's' => $tag, 'p' => str_repeat('p', Cursors::MAX_LENGTH)],
        ];

        foreach ($payloads as $case => $payload) {
            self::assertNotIssued(self::sealed(is_string($payload) ? $payload : json_encode($payload, JSON_THROW_ON_ERROR)), $case);
        }

        self::assertSame([3], self::cursors()->read(self::sealed(json_encode(['k' => [3], 'x' => $later, 's' => $tag], JSON_THROW_ON_ERROR)), CursorEdge::After, self::SCOPE, self::now())->keys);
    }

    #[Test]
    public function aCursorOfTheLongestLengthIsReadAndOneCharacterMoreIsNot(): void
    {
        $fields = ['k' => [3], 'x' => self::now()->getTimestamp() + 60, 's' => self::encode(substr(hash_hmac('sha256', "scope\0" . self::SCOPE, self::key(), true), 0, 16)), 'p' => ''];
        // 351 bytes of payload are 468 base64url characters; with the dot and the 43 of the seal, 512.
        $fields['p'] = str_repeat('p', 351 - strlen(json_encode($fields, JSON_THROW_ON_ERROR)));
        $longest = self::sealed(json_encode($fields, JSON_THROW_ON_ERROR));
        $fields['p'] .= 'p';

        self::assertSame(Cursors::MAX_LENGTH, strlen($longest));
        self::assertSame([3], self::cursors()->read($longest, CursorEdge::After, self::SCOPE, self::now())->keys);
        self::assertNotIssued(self::sealed(json_encode($fields, JSON_THROW_ON_ERROR)), 'one character more');
    }

    #[Test]
    public function settingsOutsideTheirRangeAreRefused(): void
    {
        foreach (['a key of 31 bytes' => [str_repeat('k', 31), 60], 'no lifetime' => [self::key(), 0], 'a lifetime past a year' => [self::key(), Cursors::MAX_LIFETIME + 1]] as $case => [$key, $lifetime]) {
            try {
                new Cursors($key, $lifetime);
                self::fail($case);
            } catch (RestConfigurationException $error) {
                self::assertSame('[REST_4570] Cursors take a key of 32 bytes or more and a lifetime from 1 to 31536000 seconds.', $error->getMessage(), $case);
            }
        }

        $year = new Cursors(self::key(), Cursors::MAX_LIFETIME);
        $second = new Cursors(self::key(), 1);

        self::assertSame([1], $year->read($year->issue([1], self::SCOPE, self::now()), CursorEdge::After, self::SCOPE, self::now()->modify('+31535999 seconds'))->keys);
        self::assertSame([1], $second->read($second->issue([1], self::SCOPE, self::now()), CursorEdge::After, self::SCOPE, self::now())->keys);
    }

    #[Test]
    public function keysOutsideTheRuleAreNeitherIssuedNorHeld(): void
    {
        foreach (['no keys' => [], 'nine keys' => array_fill(0, Cursor::MAX_KEYS + 1, 1), 'keys by name' => ['id' => 1], 'a key in text' => ['1']] as $case => $keys) {
            // @phpstan-ignore argument.type, argument.type (the run-time check is the point)
            foreach ([static fn(): string => self::cursors()->issue(keys: $keys, scope: self::SCOPE, now: self::now()), static fn(): Cursor => new Cursor(CursorEdge::After, $keys)] as $build) {
                try {
                    $build();
                    self::fail($case);
                } catch (RestConfigurationException $error) {
                    self::assertSame('[REST_4570] A cursor holds 1 to 8 integer keys, in a list.', $error->getMessage(), $case);
                }
            }
        }

        self::assertSame(range(1, Cursor::MAX_KEYS), (new Cursor(CursorEdge::Before, range(1, Cursor::MAX_KEYS)))->keys);
    }

    private static function assertNotIssued(string $cursor, string $case): void
    {
        try {
            self::cursors()->read($cursor, CursorEdge::Before, self::SCOPE, self::now());
            self::fail($case);
        } catch (InvalidCursorException $error) {
            self::assertSame(self::NOT_ISSUED, $error->getMessage(), $case);
            self::assertSame('page[before]', $error->parameter, $case);
        }
    }

    /** A cursor sealed as Cursors seals one, around any payload: the format ADR-013 writes down. */
    private static function sealed(string $payload): string
    {
        return self::encode($payload) . '.' . self::encode(hash_hmac('sha256', "cursor\0" . $payload, self::key(), true));
    }

    private static function encode(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }

    private static function cursors(): Cursors
    {
        return new Cursors(self::key());
    }

    private static function key(): string
    {
        return str_repeat('k', 32);
    }

    private static function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('2026-12-18T12:00:00Z');
    }
}
