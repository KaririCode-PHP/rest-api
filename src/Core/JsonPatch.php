<?php

declare(strict_types=1);

namespace KaririCode\RestApi\Core;

use Closure;
use JsonException;
use KaririCode\RestApi\Exception\MalformedPatchException;
use KaririCode\RestApi\Exception\PatchConflictException;
use KaririCode\RestApi\Exception\UnprocessablePatchException;
use stdClass;

// ── Service: JsonPatch ───────────────────────────────────────────────
// Applies the operations of a JSON Patch document to a resource.
// ─────────────────────────────────────────────────────────────────────

/**
 * Applies a JSON Patch document (RFC 6902), decoded with its objects as
 * stdClass, to a resource held as json_decode reads it with associative
 * arrays: an array whose keys are 0 to n-1 in order is a JSON array, any
 * other one, the empty one included, an object. The whole document is
 * read against the grammar first, so a malformed one fails whatever the
 * resource holds; then the operations run in order, each on the result of
 * the one before; members an operation does not define are ignored; the
 * first that fails stops the patch, and since PHP arrays are values, the
 * resource the caller holds stays as it was (§5). A location is a JSON
 * Pointer (RFC 6901): "-" appends to an array in an add. A test compares
 * as JSON: numbers by value, objects without regard to member order,
 * arrays in order, an object of the patch never equal to an array of the
 * resource (§4.6).
 *
 * A short patch can ask for much: a copy repeats what the resource holds,
 * and a change builds every container on its way again. So the operations of
 * one patch have limits together, checked before each one runs: a location,
 * and the value put there, nests at most MAX_DEPTH levels; the
 * copies take at most $maxCopied bytes, as JSON; and the members built again
 * and the bytes copied or moved are at most WORK times as many. A patch
 * beyond them is refused, and the resource stays as it was.
 *
 * Preconditions: built by PatchBody, with the patch as Content decodes it
 * and a $maxCopied of 1 or more.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     (new JsonPatch(maxCopied: 65_536))->apply(['tags' => ['a']], [(object) ['op' => 'add', 'path' => '/tags/-', 'value' => 'b']]);   // ['tags' => ['a', 'b']]
 *
 * References: RFC 6902 §3, §4, §5, Appendix A; RFC 6901 §3, §4; ADR-010.
 *
 * @internal
 */
final readonly class JsonPatch
{
    /** An array index of RFC 6901 §4: 0, or digits without a leading zero. */
    private const string INDEX = '/\A(?:0|[1-9][0-9]*)\z/';

    /** A "~" that does not start "~0" or "~1" (RFC 6901 §3). */
    private const string BAD_ESCAPE = '/~(?![01])/';

    /** The levels of a location and of the value put there: the depth json_encode() writes by default. */
    private const int MAX_DEPTH = 512;

    /** The members built again, and the bytes copied or moved, for each byte that the copies may take. */
    private const int WORK = 100;

    /** Each operation, and the members it needs besides op and path (RFC 6902 §4). */
    private const array MEMBERS = ['add' => ['value'], 'remove' => [], 'replace' => ['value'], 'move' => ['from'], 'copy' => ['from'], 'test' => ['value']];

    public function __construct(private int $maxCopied) {}

    /**
     * The document after every operation of the patch.
     *
     * @throws MalformedPatchException 4507 for a patch out of the grammar of RFC 6902
     * @throws PatchConflictException 4521 for an operation the document does not allow
     * @throws UnprocessablePatchException 4508 for operations beyond the limits
     */
    public function apply(mixed $document, mixed $patch): mixed
    {
        if (!is_array($patch) || !array_is_list($patch)) {
            throw MalformedPatchException::notOperations();
        }

        $operations = [];

        foreach (array_keys($patch) as $index) {
            $operations[$index] = self::operation(operation: $patch[$index], index: $index);
        }

        $copied = 0;
        $work = 0;

        foreach ($operations as $index => $operation) {
            $taken = self::taken(document: $document, operation: $operation, index: $index);
            $copied += $operation['op'] === 'copy' ? $taken : 0;
            $work += $taken + self::rebuilt(document: $document, operation: $operation);

            if ($copied > $this->maxCopied || intdiv($work, self::WORK) > $this->maxCopied) {
                throw UnprocessablePatchException::beyondTheLimits();
            }

            /** @var mixed $document Psalm reports a mixed assignment without it; a JSON document has any type (E-077). */
            $document = self::operate(document: $document, operation: $operation, index: $index);
        }

        return $document;
    }

    /**
     * A JSON value as the resource holds it: objects as arrays, nested
     * ones too.
     */
    public static function model(mixed $value): mixed
    {
        if ($value instanceof stdClass) {
            return array_map(self::model(...), get_object_vars($value));
        }

        return is_array($value) ? array_map(self::model(...), $value) : $value;
    }

    /**
     * Whether the value is a JSON array: a list with at least one element;
     * the empty array is read as an object.
     *
     * @param array<array-key, mixed> $container
     */
    public static function isArray(array $container): bool
    {
        return $container !== [] && array_is_list($container);
    }

    /**
     * The operation, its locations read as reference tokens; the value
     * stays as decoded, objects as stdClass, until it is added or tested.
     *
     * @return array{op: string, path: list<string>, from: list<string>, value: mixed}
     *
     * @throws MalformedPatchException 4507 for an operation out of the grammar, or a move into its own children
     * @throws UnprocessablePatchException 4508 for a location deeper than MAX_DEPTH
     */
    private static function operation(mixed $operation, int $index): array
    {
        $members = $operation instanceof stdClass ? get_object_vars($operation) : throw MalformedPatchException::notOperations();
        $op = self::op(members: $members, index: $index);
        $path = self::pointer(pointer: $members['path'], index: $index);
        $from = $op === 'move' || $op === 'copy' ? self::pointer(pointer: $members['from'], index: $index) : [];

        if ($op === 'move' && count($from) < count($path) && array_slice($path, 0, count($from)) === $from) {
            throw MalformedPatchException::moveIntoItsChildren($index);
        }

        if (max(count($path), count($from)) > self::MAX_DEPTH) {
            throw UnprocessablePatchException::beyondTheLimits();
        }

        return ['op' => $op, 'path' => $path, 'from' => $from, 'value' => $members['value'] ?? null];
    }

    /**
     * The op, when the operation has it and the members it needs.
     *
     * @param array<array-key, mixed> $members
     *
     * @throws MalformedPatchException 4507 otherwise
     */
    private static function op(array $members, int $index): string
    {
        $op = self::text($members['op'] ?? null);
        $needed = self::MEMBERS[$op] ?? null;

        return $needed !== null && array_diff(['path', ...$needed], array_keys($members)) === [] ? $op : throw MalformedPatchException::operationOutOfGrammar($index);
    }

    /** The value when it is a string; the empty string otherwise. */
    private static function text(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }

    /**
     * The reference tokens of a JSON Pointer, "~1" read as "/" and then
     * "~0" as "~" (RFC 6901 §4).
     *
     * @return list<string>
     *
     * @throws MalformedPatchException 4507 for something else than a JSON Pointer
     */
    private static function pointer(mixed $pointer, int $index): array
    {
        $text = is_string($pointer) ? $pointer : throw MalformedPatchException::notAPointer($index);

        if ($text === '') {
            return [];
        }

        if (!str_starts_with($text, '/') || preg_match(self::BAD_ESCAPE, $text) === 1) {
            throw MalformedPatchException::notAPointer($index);
        }

        return array_map(static fn(string $token): string => str_replace(['~1', '~0'], ['/', '~'], $token), explode('/', substr($text, 1)));
    }

    /**
     * The bytes, as JSON, of the value a copy or a move takes; 0 for
     * another operation. The value of an add or a replace came with the
     * patch, so its bytes are limited already, and only its levels count.
     *
     * @param array{op: string, path: list<string>, from: list<string>, value: mixed} $operation
     *
     * @throws PatchConflictException 4521 when the location it takes the value from does not exist
     * @throws UnprocessablePatchException 4508 when the value nests too deep for its new location, or JSON cannot hold it
     */
    private static function taken(mixed $document, array $operation, int $index): int
    {
        /** @var mixed $value Psalm reports a mixed assignment without it; a JSON value has any type (E-077). */
        $value = match ($operation['op']) {
            'copy', 'move' => self::read(document: $document, path: $operation['from'], index: $index),
            'test' => null,
            default => $operation['value'],
        };

        try {
            // In a list, one level and two bytes more, because json_encode() takes a depth of 1 or more
            $bytes = strlen(json_encode([$value], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE, max(1, self::MAX_DEPTH + 1 - count($operation['path'])))) - 2;
        } catch (JsonException) {
            throw UnprocessablePatchException::beyondTheLimits();
        }

        return $operation['op'] === 'copy' || $operation['op'] === 'move' ? $bytes : 0;
    }

    /**
     * The members of the containers that the operation builds again, each
     * one on the way to a location it changes.
     *
     * @param array{op: string, path: list<string>, from: list<string>, value: mixed} $operation
     */
    private static function rebuilt(mixed $document, array $operation): int
    {
        return match ($operation['op']) {
            'test' => 0,
            'move' => self::membersOnTheWay(document: $document, path: $operation['from']) + self::membersOnTheWay(document: $document, path: $operation['path']),
            default => self::membersOnTheWay(document: $document, path: $operation['path']),
        };
    }

    /** @param list<string> $path */
    private static function membersOnTheWay(mixed $document, array $path): int
    {
        $members = 0;

        foreach ($path as $token) {
            if (!is_array($document)) {
                break;
            }

            $members += count($document);
            /** @var mixed $document Psalm reports a mixed assignment without it; a JSON value has any type (E-077). */
            $document = $document[$token] ?? null;
        }

        return $members;
    }

    /**
     * @param array{op: string, path: list<string>, from: list<string>, value: mixed} $operation
     *
     * @throws PatchConflictException 4521 for an operation the document does not allow
     */
    private static function operate(mixed $document, array $operation, int $index): mixed
    {
        return match ($operation['op']) {
            'add' => self::add(document: $document, path: $operation['path'], value: self::model($operation['value']), index: $index),
            'remove' => self::remove(document: $document, path: $operation['path'], index: $index),
            'replace' => self::replace(document: $document, path: $operation['path'], value: self::model($operation['value']), index: $index),
            'move' => self::add(document: self::remove(document: $document, path: $operation['from'], index: $index), path: $operation['path'], value: self::read(document: $document, path: $operation['from'], index: $index), index: $index),
            'copy' => self::add(document: $document, path: $operation['path'], value: self::read(document: $document, path: $operation['from'], index: $index), index: $index),
            default => self::equal(self::read(document: $document, path: $operation['path'], index: $index), $operation['value']) ? $document : throw PatchConflictException::testFailed($index),
        };
    }

    /**
     * @param list<string> $path
     *
     * @throws PatchConflictException 4521 when the container is not there, or the index is out of range
     */
    private static function add(mixed $document, array $path, mixed $value, int $index): mixed
    {
        if ($path === []) {
            return $value;
        }

        return self::change(document: $document, path: $path, change: static fn(array $container, string $token): array => self::insert(container: $container, token: $token, value: $value, index: $index), index: $index);
    }

    /**
     * The whole document removed leaves no resource: null.
     *
     * @param list<string> $path
     *
     * @throws PatchConflictException 4521 when the location does not exist
     */
    private static function remove(mixed $document, array $path, int $index): mixed
    {
        if ($path === []) {
            return null;
        }

        return self::change(document: $document, path: $path, change: static function (array $container, string $token) use ($index): array {
            $key = self::key(container: $container, token: $token, index: $index);

            if (self::isArray($container)) {
                array_splice($container, (int) $key, 1);
            } else {
                unset($container[$key]);
            }

            return $container;
        }, index: $index);
    }

    /**
     * @param list<string> $path
     *
     * @throws PatchConflictException 4521 when the location does not exist
     */
    private static function replace(mixed $document, array $path, mixed $value, int $index): mixed
    {
        if ($path === []) {
            return $value;
        }

        return self::change(document: $document, path: $path, change: static fn(array $container, string $token): array => array_replace($container, [self::key(container: $container, token: $token, index: $index) => $value]), index: $index);
    }

    /**
     * The value at the location.
     *
     * @param list<string> $path
     *
     * @throws PatchConflictException 4521 when the location does not exist
     */
    private static function read(mixed $document, array $path, int $index): mixed
    {
        if ($path === []) {
            return $document;
        }

        $container = is_array($document) ? $document : throw PatchConflictException::locationMissing($index);
        $token = array_shift($path);

        return self::read(document: $container[self::key(container: $container, token: $token, index: $index)], path: $path, index: $index);
    }

    /**
     * The document with $change applied to the container the path ends
     * in, given the last token; every container on the way must exist.
     *
     * @param non-empty-list<string> $path
     * @param Closure(array<array-key, mixed>, string): array<array-key, mixed> $change
     *
     * @throws PatchConflictException 4521 when a container on the way does not exist
     */
    private static function change(mixed $document, array $path, Closure $change, int $index): mixed
    {
        $container = is_array($document) ? $document : throw PatchConflictException::locationMissing($index);
        $token = array_shift($path);

        if ($path === []) {
            return $change($container, $token);
        }

        $key = self::key(container: $container, token: $token, index: $index);

        return array_replace($container, [$key => self::change(document: $container[$key], path: $path, change: $change, index: $index)]);
    }

    /**
     * Adds at the token: appends for "-", inserts at an index of an array,
     * sets a member of an object.
     *
     * @param array<array-key, mixed> $container
     *
     * @return array<array-key, mixed>
     *
     * @throws PatchConflictException 4521 for an index beyond the end of an array
     */
    private static function insert(array $container, string $token, mixed $value, int $index): array
    {
        if ($token === '-' && ($container === [] || array_is_list($container))) {
            return [...$container, $value];
        }

        if (!self::isArray($container)) {
            return array_replace($container, [$token => $value]);
        }

        $position = self::position(token: $token, last: count($container), index: $index);

        return [...array_slice($container, 0, $position), $value, ...array_slice($container, $position)];
    }

    /**
     * The key of an element of an array, or of a member of an object, that
     * exists.
     *
     * @param array<array-key, mixed> $container
     *
     * @throws PatchConflictException 4521 when there is none
     */
    private static function key(array $container, string $token, int $index): int|string
    {
        if (!self::isArray($container)) {
            return array_key_exists($token, $container) ? $token : throw PatchConflictException::locationMissing($index);
        }

        return self::position(token: $token, last: count($container) - 1, index: $index);
    }

    /**
     * The array index the token names, from 0 to $last.
     *
     * @throws PatchConflictException 4521 for a token that is no index, or one beyond $last
     */
    private static function position(string $token, int $last, int $index): int
    {
        $position = preg_match(self::INDEX, $token) === 1 ? (int) $token : PHP_INT_MAX;

        return $position <= $last ? $position : throw PatchConflictException::locationMissing($index);
    }

    /**
     * Whether a value of the resource equals a value of the patch as JSON
     * (RFC 6902 §4.6). The patch keeps its objects as stdClass, so an
     * object there never equals an array of the resource; the resource's
     * empty array equals both `{}` and `[]`.
     */
    private static function equal(mixed $current, mixed $expected): bool
    {
        return match (true) {
            $expected instanceof stdClass => is_array($current) && !self::isArray($current) && self::sameMembers(current: $current, expected: get_object_vars($expected)),
            is_array($expected) => is_array($current) && ($current === [] || self::isArray($current)) && self::sameMembers(current: $current, expected: $expected),
            is_float($current) || is_float($expected) => self::sameNumber(current: $current, expected: $expected),
            default => $current === $expected,
        };
    }

    /**
     * @param array<array-key, mixed> $current
     * @param array<array-key, mixed> $expected
     */
    private static function sameMembers(array $current, array $expected): bool
    {
        return count($current) === count($expected)
            && array_all($expected, static fn(mixed $value, int|string $key): bool => array_key_exists($key, $current) && self::equal($current[$key], $value));
    }

    /** Numbers compare by value: 1 equals 1.0 (RFC 6902 §4.6). */
    private static function sameNumber(mixed $current, mixed $expected): bool
    {
        return (is_int($current) || is_float($current)) && (is_int($expected) || is_float($expected)) && (float) $current === (float) $expected;
    }
}
