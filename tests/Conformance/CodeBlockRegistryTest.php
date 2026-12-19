<?php

declare(strict_types=1);

namespace KaririCode\RestApi\Tests\Conformance;

use KaririCode\Exception\ErrorCodeTable;
use KaririCode\RestApi\Exception\RestCode;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * RestCode against the ecosystem registry of record, CODE-BLOCKS.md of
 * kariricode/exception, read from the installed package (ADR-005).
 */
#[CoversNothing]
final class CodeBlockRegistryTest extends TestCase
{
    private const string REGISTRY = __DIR__ . '/../../vendor/kariricode/exception/CODE-BLOCKS.md';

    #[Test]
    public function restCodeIsAValidCodeTable(): void
    {
        $table = new ErrorCodeTable(RestCode::class);

        self::assertSame('REST', $table->prefix);
        self::assertSame([4500, 4599], [$table->block->first, $table->block->last]);
    }

    #[Test]
    public function theRegistryGivesThisPackageItsBlockAndPrefix(): void
    {
        $rows = array_values(array_filter(
            file(self::REGISTRY, FILE_IGNORE_NEW_LINES) ?: [],
            static fn(string $line): bool => str_contains($line, '| kariricode/rest-api |'),
        ));

        self::assertCount(1, $rows, 'one block for kariricode/rest-api');
        self::assertMatchesRegularExpression('/\A\| 4500–4599 \| REST \| kariricode\/rest-api \| (released|claimed) \|/u', $rows[0]);
    }

    #[Test]
    public function codesFollowTheDocumentedLayout(): void
    {
        $ranges = [
            'a request the API cannot serve as it was sent' => [4500, 4519],
            'a precondition that does not hold' => [4520, 4539],
            'a setting of the package' => [4570, 4599],
        ];

        foreach (RestCode::cases() as $case) {
            $inRange = array_filter($ranges, static fn(array $range): bool => $case->value >= $range[0] && $case->value <= $range[1]);
            self::assertCount(1, $inRange, $case->name . ' sits in a documented range');
        }

        self::assertCount(13, RestCode::cases());
    }
}
