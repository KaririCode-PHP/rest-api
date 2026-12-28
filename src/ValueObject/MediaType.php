<?php

declare(strict_types=1);

namespace KaririCode\RestApi\ValueObject;

use KaririCode\RestApi\Exception\RestConfigurationException;

// ── Value: MediaType ─────────────────────────────────────────────────
// A media type: type, subtype and parameters (RFC 9110 §8.3.1).
// ─────────────────────────────────────────────────────────────────────

/**
 * The type and subtype, in lower case since they compare without regard
 * to case, and the parameters, with their names in lower case and their
 * values as sent, unquoted. `essence` is `type/subtype`; `field` is the
 * text a header carries, with a value quoted when it is not a token. A
 * media type names one type: `*` is a media range, which only the Accept
 * header holds.
 *
 * Preconditions: none; the constructor checks every part.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\RestApi\ValueObject\MediaType;
 *
 * $type = MediaType::parse('Application/JSON; charset=UTF-8');
 *
 * assert($type?->essence === 'application/json');
 * assert($type->parameters === ['charset' => 'UTF-8']);
 * assert(MediaType::parse('text/*') === null);   // a range, not a media type
 * ```
 *
 * References: RFC 9110 §8.3.1, §5.6.2, §5.6.4, §5.6.6; ADR-002.
 *
 * @api
 */
final readonly class MediaType
{
    /** A token of RFC 9110 §5.6.2. */
    public const string TOKEN = '[!#$%&\'*+.^_`|~0-9A-Za-z-]+';

    /** The value of a parameter: a token or a quoted string (RFC 9110 §5.6.4, §5.6.6). */
    public const string VALUE = '(?:' . self::TOKEN . '|"(?:[\t\x20\x21\x23-\x5B\x5D-\x7E\x80-\xFF]|\\\\[\t\x20-\x7E\x80-\xFF])*")';

    /** The parameters after the type and subtype, each `; name=value`. */
    public const string PARAMETERS = '(?:[\t ]*;[\t ]*' . self::TOKEN . '=' . self::VALUE . ')*';

    public string $type;

    public string $subtype;

    /** @var array<string, string> */
    public array $parameters;

    public string $essence;

    public string $field;

    /**
     * @param array<string, string> $parameters names to values, unquoted
     *
     * @throws RestConfigurationException 4570 for a part out of the grammar, or a wildcard
     */
    public function __construct(string $type, string $subtype, array $parameters = [])
    {
        if (!self::token($type) || !self::token($subtype) || $type === '*' || $subtype === '*') {
            throw RestConfigurationException::mediaTypeOutOfGrammar();
        }

        $this->type = strtolower($type);
        $this->subtype = strtolower($subtype);
        $this->parameters = self::parameters($parameters);
        $this->essence = $this->type . '/' . $this->subtype;
        $this->field = $this->essence . self::field($this->parameters);
    }

    /**
     * The media type a Content-Type field names; null when the field is
     * not one.
     */
    public static function parse(string $field): ?self
    {
        $pattern = '/\A[\t ]*(' . self::TOKEN . ')\/(' . self::TOKEN . ')(' . self::PARAMETERS . ')[\t ]*\z/';

        if (preg_match(pattern: $pattern, subject: $field, matches: $parts) !== 1 || $parts[1] === '*' || $parts[2] === '*') {
            return null;
        }

        return new self(type: $parts[1], subtype: $parts[2], parameters: self::read($parts[3]));
    }

    /**
     * The parameters of a `; name=value` list, names in lower case and
     * values unquoted; a name given twice keeps its first value.
     *
     * @return array<string, string>
     */
    public static function read(string $parameters): array
    {
        preg_match_all(
            pattern: '/;[\t ]*(' . self::TOKEN . ')=(' . self::VALUE . ')/',
            subject: $parameters,
            matches: $pairs,
            flags: PREG_SET_ORDER,
        );
        $read = [];

        foreach ($pairs as [, $name, $value]) {
            $read[strtolower($name)] ??= str_starts_with($value, '"') ? (preg_replace('/\\\\(.)/s', '$1', substr($value, 1, -1)) ?? '') : $value;
        }

        return $read;
    }

    private static function token(string $text): bool
    {
        return preg_match('/\A' . self::TOKEN . '\z/', $text) === 1;
    }

    /**
     * @param array<array-key, string> $parameters
     *
     * @return array<string, string>
     *
     * @throws RestConfigurationException 4570 for a name that is no token, or a value with a control character
     */
    private static function parameters(array $parameters): array
    {
        $checked = [];

        foreach ($parameters as $name => $value) {
            if (!is_string($name) || !self::token($name) || preg_match('/[\x00-\x08\x0A-\x1F\x7F]/', $value) === 1) {
                throw RestConfigurationException::mediaTypeParametersOutOfGrammar();
            }

            $checked[strtolower($name)] = $value;
        }

        return $checked;
    }

    /** @param array<string, string> $parameters */
    private static function field(array $parameters): string
    {
        $field = '';

        foreach ($parameters as $name => $value) {
            $field .= '; ' . $name . '=' . (self::token($value) ? $value : '"' . addcslashes($value, '"\\') . '"');
        }

        return $field;
    }
}
