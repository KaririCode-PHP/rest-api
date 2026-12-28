<?php

declare(strict_types=1);

namespace KaririCode\RestApi\ValueObject;

use KaririCode\RestApi\Exception\RestConfigurationException;

// ── Value: EntityTag ─────────────────────────────────────────────────
// An entity tag: an opaque validator of a representation, strong or weak.
// ─────────────────────────────────────────────────────────────────────

/**
 * The validator RFC 9110 §8.8.3 defines: an opaque string, compared byte
 * by byte, and whether it is weak. `field` is the text the ETag header
 * carries, `"opaque"` or `W/"opaque"`. `ofContent()` gives a strong tag
 * that changes whenever the content does: SHA-256 of it, base64url.
 * Strong comparison needs both tags strong; weak comparison ignores
 * weakness (§8.8.3.2).
 *
 * Preconditions: the opaque part holds only the characters an entity tag
 * may: `!`, `#` to `~`, and bytes beyond ASCII.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\RestApi\ValueObject\EntityTag;
 *
 * $weak = new EntityTag('v7', weak: true);
 * $strong = new EntityTag('v7');
 *
 * assert($weak->field === 'W/"v7"');
 * assert($weak->matches($strong, weakly: true) && !$weak->matches($strong, weakly: false));
 * assert(EntityTag::ofContent('a')->field !== EntityTag::ofContent('b')->field);
 * ```
 *
 * References: RFC 9110 §8.8.3, §8.8.3.2; ADR-003.
 *
 * @api
 */
final readonly class EntityTag
{
    /** The characters of an opaque tag: etagc = %x21 / %x23-7E / obs-text (RFC 9110 §8.8.3). */
    public const string OPAQUE = '[\x21\x23-\x7E\x80-\xFF]*';

    public string $field;

    /** @throws RestConfigurationException 4570 for a character an entity tag cannot hold */
    public function __construct(
        public string $opaque,
        public bool $weak = false,
    ) {
        if (preg_match('/\A' . self::OPAQUE . '\z/', $opaque) !== 1) {
            throw RestConfigurationException::entityTagOutOfGrammar();
        }

        $this->field = ($weak ? 'W/' : '') . '"' . $opaque . '"';
    }

    /** A strong tag for these bytes: their SHA-256, base64url without padding. */
    public static function ofContent(string $content): self
    {
        return new self(rtrim(strtr(base64_encode(hash(algo: 'sha256', data: $content, binary: true)), '+/', '-_'), '='));
    }

    /** Whether the two tags match: strongly, both strong and equal, or weakly, equal whatever their weakness. */
    public function matches(self $other, bool $weakly): bool
    {
        return $this->opaque === $other->opaque && ($weakly || (!$this->weak && !$other->weak));
    }
}
