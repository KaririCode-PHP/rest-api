<?php

declare(strict_types=1);

namespace KaririCode\RestApi\Tests\Unit\Core;

use KaririCode\Http\Core\Message\ServerRequest;
use KaririCode\Http\Core\Message\Stream;
use KaririCode\RestApi\Core\Content;
use KaririCode\RestApi\Core\JsonPatch;
use KaririCode\RestApi\Core\PatchBody;
use KaririCode\RestApi\Enum\PatchFormat;
use KaririCode\RestApi\Exception\ContentTooLargeException;
use KaririCode\RestApi\Exception\MalformedContentException;
use KaririCode\RestApi\Exception\MalformedPatchException;
use KaririCode\RestApi\Exception\PatchConflictException;
use KaririCode\RestApi\Exception\RestConfigurationException;
use KaririCode\RestApi\Exception\UnprocessablePatchException;
use KaririCode\RestApi\Exception\UnsupportedContentCodingException;
use KaririCode\RestApi\Exception\UnsupportedMediaTypeException;
use KaririCode\RestApi\ValueObject\MediaType;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;

#[CoversClass(PatchBody::class)]
#[CoversClass(JsonPatch::class)]
#[CoversClass(Content::class)]
#[CoversClass(PatchFormat::class)]
#[UsesClass(MediaType::class)]
#[UsesClass(MalformedPatchException::class)]
#[UsesClass(PatchConflictException::class)]
#[UsesClass(UnprocessablePatchException::class)]
#[UsesClass(UnsupportedMediaTypeException::class)]
#[UsesClass(UnsupportedContentCodingException::class)]
#[UsesClass(ContentTooLargeException::class)]
#[UsesClass(MalformedContentException::class)]
#[UsesClass(RestConfigurationException::class)]
final class PatchBodyTest extends TestCase
{
    private static function merge(string $patch, string $contentType = 'application/merge-patch+json'): ServerRequestInterface
    {
        return (new ServerRequest('PATCH', '/orders/7', ['Content-Type' => $contentType]))->withBody(Stream::fromString($patch));
    }

    private static function jsonPatch(string $patch): ServerRequestInterface
    {
        return self::merge($patch, 'application/json-patch+json');
    }

    /** @return array<array-key, mixed> */
    private static function decoded(string $json): array
    {
        $value = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($value);

        return $value;
    }

    // ── JSON Merge Patch (RFC 7396) ──────────────────────────────────────

    /** @return iterable<string, array{string, string, string}> RFC 7396 Appendix A, the cases whose result is an object or array */
    public static function mergeExamples(): iterable
    {
        yield 'a member replaced' => ['{"a":"b"}', '{"a":"c"}', '{"a":"c"}'];
        yield 'a member added' => ['{"a":"b"}', '{"b":"c"}', '{"a":"b","b":"c"}'];
        yield 'a member removed' => ['{"a":"b"}', '{"a":null}', '{}'];
        yield 'one of two members removed' => ['{"a":"b","b":"c"}', '{"a":null}', '{"b":"c"}'];
        yield 'an array replaced by a string' => ['{"a":["b"]}', '{"a":"c"}', '{"a":"c"}'];
        yield 'a string replaced by an array' => ['{"a":"c"}', '{"a":["b"]}', '{"a":["b"]}'];
        yield 'a nested object merged' => ['{"a":{"b":"c"}}', '{"a":{"b":"d","c":null}}', '{"a":{"b":"d"}}'];
        yield 'an array is not merged' => ['{"a":[{"b":"c"}]}', '{"a":[1]}', '{"a":[1]}'];
        yield 'an array replaces an array' => ['["a","b"]', '["c","d"]', '["c","d"]'];
        yield 'an array replaces an object' => ['{"a":"b"}', '["c"]', '["c"]'];
        yield 'a null member of the target stays' => ['{"e":null}', '{"a":1}', '{"e":null,"a":1}'];
        yield 'an object replaces an array' => ['[1,2]', '{"a":"b","c":null}', '{"a":"b"}'];
        yield 'nested objects are created' => ['{}', '{"a":{"bb":{"ccc":null}}}', '{"a":{"bb":{}}}'];
    }

    #[Test]
    #[DataProvider('mergeExamples')]
    public function aMergePatchMergesAsRfc7396Says(string $target, string $patch, string $result): void
    {
        self::assertSame(self::decoded($result), (new PatchBody())->apply(self::merge($patch), self::decoded($target)));
    }

    #[Test]
    public function anEmptyObjectChangesNothingAndAnEmptyArrayReplaces(): void
    {
        $order = ['status' => 'open', 'lines' => [['sku' => 'A1']], 'meta' => ['seen' => true]];

        self::assertSame($order, (new PatchBody())->apply(self::merge('{}'), $order));
        self::assertSame($order, (new PatchBody())->apply(self::merge('{"meta":{}}'), $order));
        self::assertSame([], (new PatchBody())->apply(self::merge('[]'), $order));
        self::assertSame(['status' => 'open', 'lines' => [['sku' => 'A1']], 'meta' => []], (new PatchBody())->apply(self::merge('{"meta":[]}'), $order));
    }

    /** @return iterable<string, array{string}> RFC 7396 Appendix A, the cases whose result is no resource */
    public static function scalarMerges(): iterable
    {
        yield 'null' => ['null'];
        yield 'a string' => ['"bar"'];
        yield 'a number' => ['1'];
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('scalarMerges')]
    public function aMergePatchThatLeavesNoObjectOrArrayIs422(string $patch): void
    {
        $this->expectExceptionObject(UnprocessablePatchException::notAContainer());

        (new PatchBody())->apply(self::merge($patch), ['a' => 'foo']);
    }

    // ── JSON Patch (RFC 6902) ────────────────────────────────────────────

    /** @return iterable<string, array{string, string, string}> RFC 6902 Appendix A, the cases that apply */
    public static function jsonPatchExamples(): iterable
    {
        yield 'A.1 add an object member' => ['{"foo":"bar"}', '[{"op":"add","path":"/baz","value":"qux"}]', '{"foo":"bar","baz":"qux"}'];
        yield 'A.2 add an array element' => ['{"foo":["bar","baz"]}', '[{"op":"add","path":"/foo/1","value":"qux"}]', '{"foo":["bar","qux","baz"]}'];
        yield 'A.3 remove an object member' => ['{"baz":"qux","foo":"bar"}', '[{"op":"remove","path":"/baz"}]', '{"foo":"bar"}'];
        yield 'A.4 remove an array element' => ['{"foo":["bar","qux","baz"]}', '[{"op":"remove","path":"/foo/1"}]', '{"foo":["bar","baz"]}'];
        yield 'A.5 replace a value' => ['{"baz":"qux","foo":"bar"}', '[{"op":"replace","path":"/baz","value":"boo"}]', '{"baz":"boo","foo":"bar"}'];
        yield 'A.6 move a value' => ['{"foo":{"bar":"baz","waldo":"fred"},"qux":{"corge":"grault"}}', '[{"op":"move","from":"/foo/waldo","path":"/qux/thud"}]', '{"foo":{"bar":"baz"},"qux":{"corge":"grault","thud":"fred"}}'];
        yield 'A.7 move an array element' => ['{"foo":["all","grass","cows","eat"]}', '[{"op":"move","from":"/foo/1","path":"/foo/3"}]', '{"foo":["all","cows","eat","grass"]}'];
        yield 'A.8 testing a value' => ['{"baz":"qux","foo":["a",2,"c"]}', '[{"op":"test","path":"/baz","value":"qux"},{"op":"test","path":"/foo/1","value":2}]', '{"baz":"qux","foo":["a",2,"c"]}'];
        yield 'A.10 add a nested member object' => ['{"foo":"bar"}', '[{"op":"add","path":"/child","value":{"grandchild":{}}}]', '{"foo":"bar","child":{"grandchild":{}}}'];
        yield 'A.11 unrecognized members are ignored' => ['{"foo":"bar"}', '[{"op":"add","path":"/baz","value":"qux","xyz":123}]', '{"foo":"bar","baz":"qux"}'];
        yield 'A.14 "~" escape ordering' => ['{"/":9,"~1":10}', '[{"op":"test","path":"/~01","value":10}]', '{"/":9,"~1":10}'];
        yield 'objects inside an added array become arrays' => ['{"a":[]}', '[{"op":"add","path":"/a/-","value":[{"b":1},[{"c":{}}]]}]', '{"a":[[{"b":1},[{"c":{}}]]]}'];
        yield 'A.16 add an array value' => ['{"foo":["bar"]}', '[{"op":"add","path":"/foo/-","value":["abc","def"]}]', '{"foo":["bar",["abc","def"]]}'];
        yield 'copy' => ['{"a":{"b":1},"c":[]}', '[{"op":"copy","from":"/a","path":"/c/0"}]', '{"a":{"b":1},"c":[{"b":1}]}'];
        yield 'the whole document replaced' => ['{"a":1}', '[{"op":"replace","path":"","value":{"b":2}}]', '{"b":2}'];
        yield 'the whole document added' => ['{"a":1}', '[{"op":"add","path":"","value":[1]}]', '[1]'];
        yield 'the last element is reached by its index' => ['{"a":[1,2]}', '[{"op":"test","path":"/a/1","value":2},{"op":"replace","path":"/a/1","value":3}]', '{"a":[1,3]}'];
        yield 'add at the end of an array by index' => ['{"a":[1]}', '[{"op":"add","path":"/a/1","value":2}]', '{"a":[1,2]}'];
        yield 'add replaces an existing member' => ['{"a":1}', '[{"op":"add","path":"/a","value":2}]', '{"a":2}'];
        yield 'a member named "-" of an object' => ['{"a":{"x":1}}', '[{"op":"add","path":"/a/-","value":2}]', '{"a":{"x":1,"-":2}}'];
        yield 'move to the same place' => ['{"a":[1,2]}', '[{"op":"move","from":"/a/0","path":"/a/0"}]', '{"a":[1,2]}'];
        yield 'operations run on the result of the one before' => ['{"a":[]}', '[{"op":"add","path":"/a/-","value":1},{"op":"add","path":"/a/-","value":2},{"op":"remove","path":"/a/0"}]', '{"a":[2]}'];
        yield 'numbers compare by value' => ['{"a":1}', '[{"op":"test","path":"/a","value":1.0}]', '{"a":1}'];
        yield 'a float equals an integer of its value' => ['{"a":2.0}', '[{"op":"test","path":"/a","value":2}]', '{"a":2.0}'];
        yield 'an empty array of the resource equals an empty object' => ['{"a":[]}', '[{"op":"test","path":"/a","value":{}}]', '{"a":[]}'];
        yield 'null equals null' => ['{"a":null}', '[{"op":"test","path":"/a","value":null}]', '{"a":null}'];
        yield 'objects compare without order' => ['{"a":{"x":1,"y":[1,{"z":null}]}}', '[{"op":"test","path":"/a","value":{"y":[1,{"z":null}],"x":1}}]', '{"a":{"x":1,"y":[1,{"z":null}]}}'];
        yield 'a test of the whole document' => ['{"a":[]}', '[{"op":"test","path":"","value":{"a":[]}}]', '{"a":[]}'];
        yield 'an empty patch' => ['{"a":1}', '[]', '{"a":1}'];
    }

    #[Test]
    #[DataProvider('jsonPatchExamples')]
    public function aJsonPatchAppliesAsRfc6902Says(string $target, string $patch, string $result): void
    {
        self::assertSame(self::decoded($result), (new PatchBody())->apply(self::jsonPatch($patch), self::decoded($target)));
    }

    /** @return iterable<string, array{string, string, PatchConflictException}> */
    public static function conflicts(): iterable
    {
        yield 'A.9 a test that does not hold' => ['{"baz":"qux"}', '[{"op":"test","path":"/baz","value":"bar"}]', PatchConflictException::testFailed(0)];
        yield 'A.12 add to a container that does not exist' => ['{"foo":"bar"}', '[{"op":"add","path":"/baz/bat","value":"qux"}]', PatchConflictException::locationMissing(0)];
        yield 'A.15 a string is not a number' => ['{"/":9,"~1":10}', '[{"op":"test","path":"/~01","value":"10"}]', PatchConflictException::testFailed(0)];
        yield 'remove a member that does not exist' => ['{"a":1}', '[{"op":"remove","path":"/b"}]', PatchConflictException::locationMissing(0)];
        yield 'replace a member that does not exist' => ['{"a":1}', '[{"op":"replace","path":"/b","value":2}]', PatchConflictException::locationMissing(0)];
        yield 'an index beyond the end' => ['{"a":[1]}', '[{"op":"add","path":"/a/2","value":2}]', PatchConflictException::locationMissing(0)];
        yield 'replace one past the last element' => ['{"a":[1]}', '[{"op":"replace","path":"/a/1","value":2}]', PatchConflictException::locationMissing(0)];
        yield 'remove one past the last element' => ['{"a":[1,2]}', '[{"op":"remove","path":"/a/2"}]', PatchConflictException::locationMissing(0)];
        yield 'test one past the last element' => ['{"a":[1]}', '[{"op":"test","path":"/a/1","value":null}]', PatchConflictException::locationMissing(0)];
        yield 'an index beyond the integers' => ['{"a":[1]}', '[{"op":"remove","path":"/a/99999999999999999999"}]', PatchConflictException::locationMissing(0)];
        yield 'an index with a leading zero' => ['{"a":[1,2]}', '[{"op":"replace","path":"/a/01","value":2}]', PatchConflictException::locationMissing(0)];
        yield 'a member name on an array' => ['{"a":[1]}', '[{"op":"add","path":"/a/x","value":2}]', PatchConflictException::locationMissing(0)];
        yield '"-" outside an add' => ['{"a":[1]}', '[{"op":"remove","path":"/a/-"}]', PatchConflictException::locationMissing(0)];
        yield 'a path through a scalar' => ['{"a":1}', '[{"op":"add","path":"/a/b","value":2}]', PatchConflictException::locationMissing(0)];
        yield 'a read through a scalar' => ['{"a":1}', '[{"op":"test","path":"/a/b","value":2}]', PatchConflictException::locationMissing(0)];
        yield 'copy from nowhere' => ['{"a":1}', '[{"op":"copy","from":"/b","path":"/c"}]', PatchConflictException::locationMissing(0)];
        yield 'move from nowhere' => ['{"a":1}', '[{"op":"move","from":"/b","path":"/c"}]', PatchConflictException::locationMissing(0)];
        yield 'an array and an object are not equal' => ['{"a":[1]}', '[{"op":"test","path":"/a","value":{"0":1}}]', PatchConflictException::testFailed(0)];
        yield 'an object and an array are not equal' => ['{"a":{"x":1}}', '[{"op":"test","path":"/a","value":[1]}]', PatchConflictException::testFailed(0)];
        yield 'a scalar is not an array' => ['{"a":1}', '[{"op":"test","path":"/a","value":[1]}]', PatchConflictException::testFailed(0)];
        yield 'a scalar is not an object' => ['{"a":1}', '[{"op":"test","path":"/a","value":{"x":1}}]', PatchConflictException::testFailed(0)];
        yield 'a member the resource lacks' => ['{"a":{"x":1}}', '[{"op":"test","path":"/a","value":{"y":1}}]', PatchConflictException::testFailed(0)];
        yield 'a member of another value' => ['{"a":{"x":1}}', '[{"op":"test","path":"/a","value":{"x":2}}]', PatchConflictException::testFailed(0)];
        yield 'an integer and a float of other values' => ['{"a":1}', '[{"op":"test","path":"/a","value":1.5}]', PatchConflictException::testFailed(0)];
        yield 'an object whose names are indexes is not an array' => ['{"a":{"1":"b","0":"a"}}', '[{"op":"test","path":"/a","value":["a","b"]}]', PatchConflictException::testFailed(0)];
        yield 'a numeric string is not a float' => ['{"a":"1"}', '[{"op":"test","path":"/a","value":1.0}]', PatchConflictException::testFailed(0)];
        yield 'a float is not a numeric string' => ['{"a":1.0}', '[{"op":"test","path":"/a","value":"1"}]', PatchConflictException::testFailed(0)];
        yield 'a float and an integer of other values' => ['{"a":1.5}', '[{"op":"test","path":"/a","value":1}]', PatchConflictException::testFailed(0)];
        yield 'a test that fails after a change' => ['{"a":1}', '[{"op":"replace","path":"/a","value":2},{"op":"test","path":"/a","value":1}]', PatchConflictException::testFailed(1)];
        yield 'arrays compare in order' => ['{"a":[1,2]}', '[{"op":"test","path":"/a","value":[2,1]}]', PatchConflictException::testFailed(0)];
        yield 'objects of other sizes' => ['{"a":{"x":1}}', '[{"op":"test","path":"/a","value":{"x":1,"y":2}}]', PatchConflictException::testFailed(0)];
        yield 'the second operation fails' => ['{"a":1}', '[{"op":"remove","path":"/a"},{"op":"remove","path":"/a"}]', PatchConflictException::locationMissing(1)];
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('conflicts')]
    public function aJsonPatchTheResourceDoesNotAllowIs409(string $target, string $patch, PatchConflictException $expected): void
    {
        $original = self::decoded($target);

        try {
            (new PatchBody())->apply(self::jsonPatch($patch), $original);
            self::fail('a PatchConflictException was expected');
        } catch (PatchConflictException $error) {
            self::assertSame($expected->getMessage(), $error->getMessage());
            self::assertSame($expected->operation, $error->operation);
            self::assertSame(409, $error->status->code());
        }

        self::assertSame(self::decoded($target), $original, 'none of the operations applies');
    }

    /** @return iterable<string, array{string, MalformedPatchException}> */
    public static function malformed(): iterable
    {
        yield 'an object, not a list' => ['{"op":"add","path":"/a","value":1}', MalformedPatchException::notOperations()];
        yield 'a scalar' => ['1', MalformedPatchException::notOperations()];
        yield 'an operation that is not an object' => ['["add"]', MalformedPatchException::notOperations()];
        yield 'no op' => ['[{"path":"/a","value":1}]', MalformedPatchException::operationOutOfGrammar(0)];
        yield 'an unknown op' => ['[{"op":"append","path":"/a","value":1}]', MalformedPatchException::operationOutOfGrammar(0)];
        yield 'an op in capitals' => ['[{"op":"ADD","path":"/a","value":1}]', MalformedPatchException::operationOutOfGrammar(0)];
        yield 'an op that is no string' => ['[{"op":1,"path":"/a","value":1}]', MalformedPatchException::operationOutOfGrammar(0)];
        yield 'no path' => ['[{"op":"remove"}]', MalformedPatchException::operationOutOfGrammar(0)];
        yield 'add without a value' => ['[{"op":"add","path":"/a"}]', MalformedPatchException::operationOutOfGrammar(0)];
        yield 'test without a value' => ['[{"op":"test","path":"/a"}]', MalformedPatchException::operationOutOfGrammar(0)];
        yield 'move without from' => ['[{"op":"move","path":"/a"}]', MalformedPatchException::operationOutOfGrammar(0)];
        yield 'the second operation is malformed' => ['[{"op":"test","path":"","value":{}},{"op":"copy","path":"/a"}]', MalformedPatchException::operationOutOfGrammar(1)];
        yield 'a path without the leading slash' => ['[{"op":"add","path":"a","value":1}]', MalformedPatchException::notAPointer(0)];
        yield 'a path that is no string' => ['[{"op":"add","path":1,"value":1}]', MalformedPatchException::notAPointer(0)];
        yield 'a "~" without 0 or 1' => ['[{"op":"add","path":"/a~2","value":1}]', MalformedPatchException::notAPointer(0)];
        yield 'a "~" at the end' => ['[{"op":"add","path":"/a~","value":1}]', MalformedPatchException::notAPointer(0)];
        yield 'a from that is no pointer' => ['[{"op":"copy","from":"a","path":"/b"}]', MalformedPatchException::notAPointer(0)];
        yield 'a move into its own children' => ['[{"op":"move","from":"/a","path":"/a/b"}]', MalformedPatchException::moveIntoItsChildren(0)];
        yield 'a move of the whole document into it' => ['[{"op":"move","from":"","path":"/a"}]', MalformedPatchException::moveIntoItsChildren(0)];
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('malformed')]
    public function aJsonPatchOutOfItsGrammarIs400(string $patch, MalformedPatchException $expected): void
    {
        try {
            (new PatchBody())->apply(self::jsonPatch($patch), ['a' => ['b' => 1]]);
            self::fail('a MalformedPatchException was expected');
        } catch (MalformedPatchException $error) {
            self::assertSame($expected->getMessage(), $error->getMessage());
            self::assertSame($expected->operation, $error->operation);
            self::assertSame(400, $error->status->code());
        }
    }

    #[Test]
    public function aFromOutsideMoveAndCopyIsIgnored(): void
    {
        self::assertSame(['a' => 1, 'b' => 2], (new PatchBody())->apply(self::jsonPatch('[{"op":"add","path":"/b","value":2,"from":"not a pointer"}]'), ['a' => 1]));
    }

    #[Test]
    #[Group('fail-closed')]
    public function aJsonPatchThatRemovesTheWholeDocumentIs422(): void
    {
        $this->expectExceptionObject(UnprocessablePatchException::notAContainer());

        (new PatchBody())->apply(self::jsonPatch('[{"op":"remove","path":""}]'), ['a' => 1]);
    }

    #[Test]
    #[Group('fail-closed')]
    public function aJsonPatchThatReplacesTheDocumentWithAScalarIs422(): void
    {
        $this->expectExceptionObject(UnprocessablePatchException::notAContainer());

        (new PatchBody())->apply(self::jsonPatch('[{"op":"replace","path":"","value":"x"}]'), ['a' => 1]);
    }

    // ── Reading ──────────────────────────────────────────────────────────

    /** @return iterable<string, array{array<string, string>}> */
    public static function notAPatch(): iterable
    {
        yield 'no Content-Type' => [[]];
        yield 'plain JSON' => [['Content-Type' => 'application/json']];
        yield 'another charset' => [['Content-Type' => 'application/merge-patch+json; charset=latin1']];
        yield 'a Content-Type that does not parse' => [['Content-Type' => 'merge-patch']];
    }

    /** @param array<string, string> $headers */
    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('notAPatch')]
    public function anotherMediaTypeIs415WithAcceptPatch(array $headers): void
    {
        try {
            (new PatchBody())->apply((new ServerRequest('PATCH', '/orders/7', $headers))->withBody(Stream::fromString('{}')), []);
            self::fail('an UnsupportedMediaTypeException was expected');
        } catch (UnsupportedMediaTypeException $error) {
            self::assertSame(415, $error->status->code());
            self::assertSame(['Accept-Patch' => 'application/merge-patch+json, application/json-patch+json', 'Accept' => 'application/merge-patch+json, application/json-patch+json'], $error->headers);
            self::assertSame('[REST_4501] A PATCH request carries a patch document: "application/merge-patch+json" or "application/json-patch+json", in UTF-8.', $error->getMessage());
        }
    }

    #[Test]
    #[Group('fail-closed')]
    public function aFormatTheApiDoesNotTakeIs415(): void
    {
        $this->expectExceptionObject(UnsupportedMediaTypeException::notAPatch(['application/merge-patch+json']));

        (new PatchBody([PatchFormat::Merge]))->apply(self::jsonPatch('[]'), []);
    }

    #[Test]
    public function theCharsetMayBeUtf8InAnyCase(): void
    {
        self::assertSame(['a' => 2], (new PatchBody())->apply(self::merge('{"a":2}', 'Application/Merge-Patch+JSON; charset=UTF-8'), ['a' => 1]));
    }

    #[Test]
    #[Group('fail-closed')]
    public function theContentIsReadWithinTheLimits(): void
    {
        $encoded = self::merge('{"a":1}')->withHeader('Content-Encoding', 'gzip');
        $large = self::merge('{"a":"' . str_repeat('x', 20) . '"}');
        $deep = self::merge('{"a":{"b":{"c":1}}}');

        foreach ([[$encoded, UnsupportedContentCodingException::encoded()], [$large, ContentTooLargeException::aboveLimit(16)], [$deep, MalformedContentException::tooDeep(2)]] as [$request, $expected]) {
            try {
                (new PatchBody(maxBytes: $request === $large ? 16 : 64, maxDepth: 2))->apply($request, []);
                self::fail('the request was read');
            } catch (\Throwable $error) {
                self::assertSame($expected->getMessage(), $error->getMessage());
            }
        }

        $this->expectExceptionObject(MalformedContentException::notJson());
        (new PatchBody())->apply(self::merge('{"a":'), []);
    }

    #[Test]
    public function theFormatsAndTheirMediaTypesAreKept(): void
    {
        $patch = new PatchBody([PatchFormat::Json, PatchFormat::Merge], maxBytes: 10, maxDepth: 3);

        self::assertSame([PatchFormat::Json, PatchFormat::Merge], $patch->formats);
        self::assertSame(['application/json-patch+json', 'application/merge-patch+json'], $patch->mediaTypes);
        self::assertSame([10, 3], [$patch->maxBytes, $patch->maxDepth]);
        self::assertSame(['application/merge-patch+json', 'application/json-patch+json'], (new PatchBody())->mediaTypes);
        self::assertSame([1_048_576, 64], [(new PatchBody())->maxBytes, (new PatchBody())->maxDepth]);
    }

    /** @return iterable<string, array{array<array-key, mixed>, int, int, RestConfigurationException}> */
    public static function badSettings(): iterable
    {
        yield 'no format' => [[], 1, 1, RestConfigurationException::patchFormatsNotPatchFormats()];
        yield 'a format twice' => [[PatchFormat::Merge, PatchFormat::Merge], 1, 1, RestConfigurationException::patchFormatsNotPatchFormats()];
        yield 'a map' => [['merge' => PatchFormat::Merge], 1, 1, RestConfigurationException::patchFormatsNotPatchFormats()];
        yield 'a media type' => [['application/merge-patch+json'], 1, 1, RestConfigurationException::patchFormatsNotPatchFormats()];
        yield 'no bytes' => [[PatchFormat::Merge], 0, 1, RestConfigurationException::patchBodyLimits()];
        yield 'no depth' => [[PatchFormat::Merge], 1, 0, RestConfigurationException::patchBodyLimits()];
        yield 'too deep' => [[PatchFormat::Merge], 1, 513, RestConfigurationException::patchBodyLimits()];
    }

    /** @param array<array-key, mixed> $formats */
    #[Test]
    #[DataProvider('badSettings')]
    public function settingsOutOfRangeAreRefused(array $formats, int $maxBytes, int $maxDepth, RestConfigurationException $expected): void
    {
        $this->expectExceptionObject($expected);

        // @phpstan-ignore argument.type (the run-time check is the point)
        new PatchBody($formats, $maxBytes, $maxDepth);
    }

    #[Test]
    public function theLeastAndLargestLimitsAreTaken(): void
    {
        self::assertSame([1, 512], [(new PatchBody(maxBytes: 1, maxDepth: 1))->maxBytes, (new PatchBody(maxDepth: 512))->maxDepth]);
    }
}
