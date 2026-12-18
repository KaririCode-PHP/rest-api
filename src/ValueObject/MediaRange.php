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
 * more it names, the more specific it is. A JSON:API range does not name
 * its `profile`, which a server that does not recognize the profile
 * ignores, nor an `ext` without extensions; an `ext` with one names an
 * extension the server does not apply (JSON:API 1.1, content
 * negotiation).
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
 * References: RFC 9110 §12.4.2, §12.5.1; JSON:API 1.1, "Content
 * Negotiation"; ADR-002; ADR-009.
 *
 * @internal
 */
final readonly class MediaRange
{
    /** The media type of JSON:API, whose `ext` and `profile` parameters a server reads. */
    private const string JSON_API = 'application/vnd.api+json';

    /** @var array<string, string> the parameters the range asks of a type */
    private array $named;

    /** @param array<string, string> $parameters */
    public function __construct(
        public string $type,
        public string $subtype,
        public array $parameters,
        public int $weight,
    ) {
        $this->named = $type . '/' . $subtype === self::JSON_API ? self::jsonApi($parameters) : $parameters;
    }

    /** How specific the range is for the media type; null when it does not match it. */
    public function specificity(MediaType $mediaType): ?int
    {
        if (!$this->covers($mediaType) || !$this->parametersMatch($mediaType)) {
            return null;
        }

        return match (true) {
            $this->type === '*' => 0,
            $this->subtype === '*' => 1,
            default => 2 + count($this->named),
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
        foreach ($this->named as $name => $value) {
            if (strcasecmp($mediaType->parameters[$name] ?? '', $value) !== 0) {
                return false;
            }
        }

        return true;
    }

    /**
     * The parameters a JSON:API range asks of a type: all of them but the
     * profile, and an ext that names no extension.
     *
     * @param array<string, string> $parameters
     *
     * @return array<string, string>
     */
    private static function jsonApi(array $parameters): array
    {
        unset($parameters['profile']);

        if (trim($parameters['ext'] ?? '') === '') {
            unset($parameters['ext']);
        }

        return $parameters;
    }
}
