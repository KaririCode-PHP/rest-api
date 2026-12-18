<?php

declare(strict_types=1);

namespace KaririCode\RestApi\ValueObject;

use KaririCode\RestApi\Exception\MalformedPreconditionException;
use KaririCode\RestApi\Exception\RequestRejectedException;

// ── Value: EntityTags ────────────────────────────────────────────────
// The value of If-Match or If-None-Match: "*" or a list of entity tags.
// ─────────────────────────────────────────────────────────────────────

/**
 * Reads `*` or a comma-separated list of entity tags, empty members
 * skipped, at most 64 tags in 8 KiB, and says whether the list matches the
 * current tag of the resource. `*` matches any current representation;
 * nothing matches when the resource has none. A field out of the grammar
 * is refused rather than guessed at, since an If-Match read wrong could
 * let an update overwrite another.
 *
 * Preconditions: none.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     EntityTags::read('If-Match', '"a", W/"b"')->matches(new EntityTag('b'), weakly: true); // true
 *
 * References: RFC 9110 §8.8.3, §13.1.1, §13.1.2; ADR-003.
 *
 * @internal
 */
final readonly class EntityTags
{
    private const int MAX_LENGTH = 8192;

    private const int MAX_TAGS = 64;

    /** @param list<EntityTag> $tags */
    private function __construct(
        public bool $any,
        public array $tags,
    ) {}

    /** @throws RequestRejectedException 4506 for a field out of the grammar, or beyond the limits */
    public static function read(string $name, string $field): self
    {
        if (trim($field) === '*') {
            return new self(any: true, tags: []);
        }

        $tag = '(?:W\/)?"' . EntityTag::OPAQUE . '"';
        $list = '/\A[\t ,]*' . $tag . '(?:[\t ]*,[\t ,]*' . $tag . ')*[\t ,]*\z/';
        $count = preg_match_all(pattern: '/(W\/)?"(' . EntityTag::OPAQUE . ')"/', subject: $field, matches: $parts);

        if (strlen($field) > self::MAX_LENGTH || $count > self::MAX_TAGS || preg_match($list, $field) !== 1) {
            throw MalformedPreconditionException::notEntityTags($name);
        }

        $tags = [];

        foreach ($parts[2] as $index => $opaque) {
            $tags[] = new EntityTag(opaque: $opaque, weak: ($parts[1][$index] ?? '') !== '');
        }

        return new self(any: false, tags: $tags);
    }

    /** Whether the list matches the current tag; null for a resource without a current representation. */
    public function matches(?EntityTag $current, bool $weakly): bool
    {
        if ($current === null) {
            return false;
        }

        return $this->any || array_any($this->tags, static fn(EntityTag $tag): bool => $tag->matches(other: $current, weakly: $weakly));
    }
}
