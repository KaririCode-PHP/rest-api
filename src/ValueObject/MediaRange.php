<?php

declare(strict_types=1);

namespace KaririCode\RestApi\ValueObject;

// ── Value: MediaRange ────────────────────────────────────────────────
// One member of an Accept header: a range and its weight.
// ─────────────────────────────────────────────────────────────────────

/**
 * A media range of the Accept header (RFC 9110 §12.5.1): `*` for any type
 * or subtype, the parameters it names, and its weight in thousandths. A
 * range matches a media type when its type and subtype match, or are
 * `*`, and every parameter it names has the same value in the type; the
 * more it names, the more specific it is.
 *
 * Preconditions: built by AcceptHeader from a parsed member.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     $range->specificity($mediaType); // null, or 0 for * / *, 1 for type/*, 2 and up for type/subtype
 *
 * References: RFC 9110 §12.4.2, §12.5.1; ADR-002.
 *
 * @internal
 */
final readonly class MediaRange
{
    /** @param array<string, string> $parameters */
    public function __construct(
        public string $type,
        public string $subtype,
        public array $parameters,
        public int $weight,
    ) {}

    /** How specific the range is for the media type; null when it does not match it. */
    public function specificity(MediaType $mediaType): ?int
    {
        if (!$this->covers($mediaType) || !$this->parametersMatch($mediaType)) {
            return null;
        }

        return match (true) {
            $this->type === '*' => 0,
            $this->subtype === '*' => 1,
            default => 2 + count($this->parameters),
        };
    }

    /** Whether the type and subtype match, `*` matching any. */
    private function covers(MediaType $mediaType): bool
    {
        $type = $this->type === '*' || $this->type === $mediaType->type;
        $subtype = $this->subtype === '*' || $this->subtype === $mediaType->subtype;

        return $type && $subtype && ($this->type !== '*' || $this->subtype === '*');
    }

    /** Whether every parameter the range names has its value in the media type, compared without case. */
    private function parametersMatch(MediaType $mediaType): bool
    {
        return array_all($this->parameters, static fn(string $value, string $name): bool => strcasecmp($mediaType->parameters[$name] ?? '', $value) === 0);
    }
}
