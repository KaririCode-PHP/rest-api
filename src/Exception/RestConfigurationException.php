<?php

declare(strict_types=1);

namespace KaririCode\RestApi\Exception;

use KaririCode\Exception\ConfigurationException;
use KaririCode\Http\Enum\StatusCode;

// ── Exception: RestConfigurationException ────────────────────────────
// A part of the package set up wrong.
// ─────────────────────────────────────────────────────────────────────

/**
 * Thrown when the code that sets up a negotiator, a responder, a JSON
 * reader or an entity tag gives it a value out of its rules: no media
 * type to offer, one offered twice, a limit below 1, a media type or an
 * entity tag that does not parse. The application fixes it; an API
 * answers it with 500.
 *
 * Preconditions: built only through the named constructor.
 *
 * Thread-safety: an exception, created per failure.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     new JsonBody(maxBytes: 0); // RestConfigurationException 4570
 *
 * References: ADR-005.
 *
 * @api
 */
final class RestConfigurationException extends ConfigurationException implements RestException
{
    /** @var array<string, string> */
    public readonly array $headers;

    public readonly StatusCode $status;

    private function __construct(RestCode $code, string $message)
    {
        parent::__construct(errorCode: $code, message: $message);
        $this->status = StatusCode::InternalServerError;
        $this->headers = [];
    }

    public static function invalidSetting(string $setting, string $rule): self
    {
        return new self(RestCode::InvalidSetting, "The setting \"{$setting}\" {$rule}.");
    }
}
