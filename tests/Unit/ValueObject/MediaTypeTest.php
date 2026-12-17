<?php

declare(strict_types=1);

namespace KaririCode\RestApi\Tests\Unit\ValueObject;

use KaririCode\RestApi\Exception\RestConfigurationException;
use KaririCode\RestApi\ValueObject\MediaType;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(MediaType::class)]
#[CoversClass(RestConfigurationException::class)]
final class MediaTypeTest extends TestCase
{
    #[Test]
    public function aMediaTypeIsLowerCaseWithItsParametersAndItsField(): void
    {
        $type = new MediaType('Application', 'HAL+JSON', ['Profile' => 'https://p.example/order', 'charset' => 'utf-8']);

        self::assertSame(['application', 'hal+json', 'application/hal+json'], [$type->type, $type->subtype, $type->essence]);
        self::assertSame(['profile' => 'https://p.example/order', 'charset' => 'utf-8'], $type->parameters);
        self::assertSame('application/hal+json; profile="https://p.example/order"; charset=utf-8', $type->field);
        self::assertSame('text/plain; note="say \"hi\""; empty=""', (new MediaType('text', 'plain', ['note' => 'say "hi"', 'empty' => '']))->field);
    }

    /** @return iterable<string, array{string, ?string, array<string, string>}> */
    public static function fields(): iterable
    {
        yield 'a type' => ['application/json', 'application/json', []];
        yield 'with spaces and case' => ["\t Application/JSON ; Charset=UTF-8 ", 'application/json', ['charset' => 'UTF-8']];
        yield 'a quoted value' => ['text/plain; title="a; b, \"c\""', 'text/plain', ['title' => 'a; b, "c"']];
        yield 'a name twice keeps the first' => ['text/plain; a=1; A=2', 'text/plain', ['a' => '1']];
        yield 'several parameters' => ['multipart/form-data;boundary=xyz;charset=utf-8', 'multipart/form-data', ['boundary' => 'xyz', 'charset' => 'utf-8']];
        yield 'empty' => ['', null, []];
        yield 'no subtype' => ['application', null, []];
        yield 'a wildcard type' => ['*/*', null, []];
        yield 'a wildcard subtype' => ['application/*', null, []];
        yield 'a wildcard type with a subtype' => ['*/json', null, []];
        yield 'a space inside' => ['application/ json', null, []];
        yield 'a parameter without value' => ['text/plain; charset', null, []];
        yield 'an unclosed quote' => ['text/plain; a="b', null, []];
        yield 'two types' => ['text/plain, text/html', null, []];
    }

    /** @param array<string, string> $parameters */
    #[Test]
    #[DataProvider('fields')]
    public function aContentTypeFieldParsesOrIsNull(string $field, ?string $essence, array $parameters): void
    {
        $type = MediaType::parse($field);

        self::assertSame($essence, $type?->essence);
        self::assertSame($parameters, $type === null ? [] : $type->parameters);
    }

    /** @return iterable<string, array{string, string, array<array-key, string>, string}> */
    public static function badTypes(): iterable
    {
        $part = 'is a type and a subtype that are tokens, not "*"';
        $parameter = 'has parameters named by tokens, with values without control characters';

        yield 'an empty type' => ['', 'json', [], $part];
        yield 'a type with a space' => ['appli cation', 'json', [], $part];
        yield 'a wildcard type' => ['*', 'json', [], $part];
        yield 'a wildcard subtype' => ['application', '*', [], $part];
        yield 'a slash in the subtype' => ['application', 'a/b', [], $part];
        yield 'a parameter name with a space' => ['text', 'plain', ['a b' => 'c'], $parameter];
        yield 'a parameter value with a new line' => ['text', 'plain', ['a' => "b\nc"], $parameter];
        yield 'a parameter without a name' => ['text', 'plain', ['c'], $parameter];
    }

    /** @param array<array-key, string> $parameters */
    #[Test]
    #[DataProvider('badTypes')]
    public function aMediaTypeOutOfTheGrammarIsRefused(string $type, string $subtype, array $parameters, string $rule): void
    {
        $this->expectExceptionObject(RestConfigurationException::invalidSetting('media type', $rule));

        // @phpstan-ignore argument.type (the run-time check is the point)
        new MediaType($type, $subtype, $parameters);
    }

    #[Test]
    public function aTabIsAllowedInAValue(): void
    {
        self::assertSame("a\tb", (new MediaType('text', 'plain', ['x' => "a\tb"]))->parameters['x']);
    }
}
