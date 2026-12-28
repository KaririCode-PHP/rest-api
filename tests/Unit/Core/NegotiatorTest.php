<?php

declare(strict_types=1);

namespace KaririCode\RestApi\Tests\Unit\Core;

use KaririCode\RestApi\Core\AcceptHeader;
use KaririCode\RestApi\Core\Negotiator;
use KaririCode\RestApi\Exception\RestConfigurationException;
use KaririCode\RestApi\ValueObject\MediaRange;
use KaririCode\RestApi\ValueObject\MediaType;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(Negotiator::class)]
#[CoversClass(AcceptHeader::class)]
#[CoversClass(MediaRange::class)]
#[CoversClass(MediaType::class)]
#[CoversClass(RestConfigurationException::class)]
final class NegotiatorTest extends TestCase
{
    private Negotiator $negotiator;

    protected function setUp(): void
    {
        $this->negotiator = new Negotiator([
            new MediaType('application', 'hal+json'),
            new MediaType('application', 'vnd.api+json'),
            new MediaType('application', 'json'),
            new MediaType('text', 'csv', ['header' => 'present']),
        ]);
    }

    /** @return iterable<string, array{?string, ?string}> */
    public static function accepts(): iterable
    {
        yield 'no header: the first offered' => [null, 'application/hal+json'];
        yield 'an empty header: the first offered' => ['  ', 'application/hal+json'];
        yield 'one exact type' => ['application/json', 'application/json'];
        yield 'case does not matter' => ['Application/JSON', 'application/json'];
        yield 'any type: the first offered' => ['*/*', 'application/hal+json'];
        yield 'a subtype wildcard: the first of the type' => ['text/*', 'text/csv'];
        yield 'the highest weight' => ['application/json;q=0.5, application/hal+json;q=0.4', 'application/json'];
        yield 'an exact type beats a wildcard of the same weight' => ['*/*, application/vnd.api+json', 'application/vnd.api+json'];
        yield 'a more specific range overrides a broader one' => ['application/*;q=0.9, application/hal+json;q=0.1, application/json;q=0.5', 'application/vnd.api+json'];
        yield 'q=0 excludes a type' => ['application/hal+json;q=0, application/*', 'application/vnd.api+json'];
        yield 'q=0 on the only match: nothing' => ['application/json;q=0', null];
        yield 'nothing offered matches' => ['text/html, image/png', null];
        yield 'a range parameter must match' => ['text/csv;header=absent', null];
        yield 'a range parameter that matches, without case' => ['text/csv;header=PRESENT', 'text/csv'];
        yield 'a range with a parameter the type lacks' => ['application/json;profile=x', null];
        yield 'q is a weight wherever it sits' => ['text/csv;q=0.5;header=present, application/json;q=0.4', 'text/csv'];
        yield 'empty members are skipped' => [', ,application/json,, ', 'application/json'];
        yield 'a quoted comma stays in its parameter' => ['application/json;x="a, b";q=0.3, application/hal+json;q=0.2', 'application/hal+json'];
        yield 'three decimals' => ['application/json;q=0.001, application/hal+json;q=0', 'application/json'];
        yield 'a weight of 1.000' => ['application/json;q=1.000', 'application/json'];
        yield 'a tie goes to the server\'s order' => ['application/json, application/hal+json', 'application/hal+json'];
        yield 'of equally specific ranges, the highest weight' => ['application/json;q=0.1, application/json;q=0.9, application/hal+json;q=0.5', 'application/json'];
        yield 'the highest weight wherever it sits' => ['application/json;q=0.9, application/json;q=0.1, application/hal+json;q=0.5', 'application/json'];
        yield 'a later, broader range does not override' => ['application/json;q=0.5, application/*;q=0.1', 'application/json'];
        yield 'a malformed member: disregarded' => ['application/json, text', 'application/hal+json'];
        yield 'a wildcard type with a subtype: disregarded' => ['*/json', 'application/hal+json'];
        yield 'a weight above 1: disregarded' => ['application/json;q=1.5', 'application/hal+json'];
        yield 'a weight with four decimals: disregarded' => ['application/json;q=0.1234', 'application/hal+json'];
        yield 'a weight that is no number: disregarded' => ['application/json;q=high', 'application/hal+json'];
        yield 'two ranges without a comma: disregarded' => ['application/json text/csv', 'application/hal+json'];
        yield 'only commas: disregarded' => [', ,', 'application/hal+json'];
        yield 'JSON:API: a profile the server does not apply is ignored' => ['application/vnd.api+json; profile="https://example.com/resource-timestamps"', 'application/vnd.api+json'];
        yield 'JSON:API: an ext without extensions asks for none' => ['application/vnd.api+json; ext=""', 'application/vnd.api+json'];
        yield 'JSON:API: an extension the server does not apply: not acceptable' => ['application/vnd.api+json; ext="https://jsonapi.org/ext/atomic"', null];
        yield 'JSON:API: another parameter: the instance is ignored' => ['application/vnd.api+json; charset=utf-8', null];
        yield 'JSON:API: an ignored instance leaves the others' => ['application/vnd.api+json; ext="https://jsonapi.org/ext/atomic", application/json;q=0.5', 'application/json'];
        yield 'JSON:API: a usable instance next to an ignored one' => ['application/vnd.api+json; charset=utf-8, application/vnd.api+json; profile="https://example.com/p"', 'application/vnd.api+json'];
        yield 'a profile outside JSON:API still has to match' => ['application/hal+json; profile="https://example.com/p"', null];
    }

    #[Test]
    #[DataProvider('accepts')]
    public function theBestOfferedTypeIsChosen(?string $accept, ?string $chosen): void
    {
        self::assertSame($chosen, $this->negotiator->negotiate($accept)?->essence);
    }

    #[Test]
    public function aFieldBeyondTheLimitsIsDisregarded(): void
    {
        $sixtyFour = implode(', ', array_fill(0, 63, 'image/png')) . ', application/json';
        $sixtyFive = 'image/png, ' . $sixtyFour;

        self::assertSame('application/json', $this->negotiator->negotiate($sixtyFour)?->essence);
        self::assertSame('application/hal+json', $this->negotiator->negotiate($sixtyFive)?->essence);
        self::assertSame('application/hal+json', $this->negotiator->negotiate('application/json' . str_repeat(' ', 8177))?->essence);
        self::assertSame('application/json', $this->negotiator->negotiate('application/json' . str_repeat(' ', 8176))?->essence);
    }

    #[Test]
    #[Group('fail-closed')]
    public function anAcceptFieldBeyondTheLimitsIsNotRead(): void
    {
        self::assertNull(AcceptHeader::read(implode(', ', array_fill(0, 65, 'image/png'))), 'more than 64 members');
        self::assertNull(AcceptHeader::read('image/png' . str_repeat(' ', 8_184)), 'more than 8 KiB');
    }

    #[Test]
    public function theReaderKeepsEveryRangeWithItsWeight(): void
    {
        $ranges = AcceptHeader::read('text/*;q=0.25;level=1, */*;q=0');

        self::assertNotNull($ranges);
        self::assertSame(
            [['text', '*', ['level' => '1'], 250], ['*', '*', [], 0]],
            array_map(static fn(MediaRange $range): array => [$range->type, $range->subtype, $range->parameters, $range->weight], $ranges),
        );
    }

    /** @return iterable<string, array{string, int}> */
    public static function qvalues(): iterable
    {
        yield '1' => ['1', 1000];
        yield '1.' => ['1.', 1000];
        yield '1.000' => ['1.000', 1000];
        yield '0' => ['0', 0];
        yield '0.' => ['0.', 0];
        yield '0.5' => ['0.5', 500];
        yield '0.1' => ['0.1', 100];
        yield '0.05' => ['0.05', 50];
        yield '0.125' => ['0.125', 125];
        yield '0.001' => ['0.001', 1];
        yield '0.999' => ['0.999', 999];
    }

    #[Test]
    #[DataProvider('qvalues')]
    public function aWeightIsReadInThousandths(string $qvalue, int $weight): void
    {
        self::assertSame($weight, (AcceptHeader::read('text/plain;q=' . $qvalue) ?? [])[0]->weight);
    }

    #[Test]
    public function aRangeIsMoreSpecificTheMoreItNames(): void
    {
        $type = new MediaType('text', 'csv', ['header' => 'present', 'charset' => 'utf-8']);
        $specificity = static fn(string $field): ?int => (AcceptHeader::read($field) ?? [])[0]->specificity($type);

        self::assertSame(0, $specificity('*/*'));
        self::assertSame(1, $specificity('text/*'));
        self::assertSame(2, $specificity('text/csv'));
        self::assertSame(4, $specificity('text/csv;header=present;charset=UTF-8'));
        self::assertNull($specificity('text/plain'));
        self::assertNull($specificity('image/*'));
        self::assertNull((new MediaRange('*', 'csv', [], 1000))->specificity($type));
    }

    #[Test]
    public function aJsonApiProfileDoesNotMakeTheRangeMoreSpecific(): void
    {
        $type = new MediaType('application', 'vnd.api+json');
        $specificity = static fn(string $field): ?int => (AcceptHeader::read($field) ?? [])[0]->specificity($type);

        self::assertSame(2, $specificity('application/vnd.api+json; profile="https://example.com/p"'));
        self::assertSame(2, $specificity('application/vnd.api+json; ext=" "'));
        self::assertNull($specificity('application/vnd.api+json; ext="https://jsonapi.org/ext/atomic"'));

        $named = new MediaRange('application', 'vnd.api+json', ['a' => '1', 'b' => '2', 'profile' => 'p'], 1000);
        self::assertSame(4, $named->specificity(new MediaType('application', 'vnd.api+json', ['a' => '1', 'b' => '2'])));
        self::assertNull($named->specificity(new MediaType('application', 'vnd.api+json', ['a' => '1', 'b' => '3'])));
    }

    /** @return iterable<string, array{array<array-key, mixed>}> */
    public static function badOffers(): iterable
    {
        yield 'none' => [[]];
        yield 'one twice' => [[new MediaType('application', 'json'), new MediaType('Application', 'JSON')]];
        yield 'a map' => [['json' => new MediaType('application', 'json')]];
    }

    /** @param array<array-key, mixed> $offered */
    #[Test]
    #[DataProvider('badOffers')]
    public function theOfferIsAListOfMediaTypesEachOnce(array $offered): void
    {
        $this->expectExceptionObject(RestConfigurationException::offeredNotMediaTypes());

        // @phpstan-ignore argument.type (the run-time check is the point)
        new Negotiator($offered);
    }

    #[Test]
    public function somethingElseThanAMediaTypeIsRefused(): void
    {
        $this->expectExceptionObject(RestConfigurationException::offeredNotMediaTypes());

        // @phpstan-ignore argument.type (the run-time check is the point)
        new Negotiator(['application/json']);
    }
}
