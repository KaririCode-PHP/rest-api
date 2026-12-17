<?php

declare(strict_types=1);

namespace KaririCode\RestApi\Enum;

use KaririCode\RestApi\ValueObject\MediaType;

// ── Enum: Format ─────────────────────────────────────────────────────
// A representation a response can take, by its media type.
// ─────────────────────────────────────────────────────────────────────

/**
 * The formats a `Responder` writes: HAL, a JSON:API 1.1 document, or plain
 * JSON, which is the HAL object under `application/json` for a client that
 * asks for JSON. The enum is backed (ARFA 1.3 E-003): its values are the
 * media types HTTP names the formats by, in Accept and Content-Type.
 *
 * Preconditions: none.
 *
 * Thread-safety: an enum.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     Format::JsonApi->value;              // "application/vnd.api+json"
 *     Format::Hal->mediaType()->essence;   // "application/hal+json"
 *
 * References: draft-kelly-json-hal-11; JSON:API 1.1; RFC 8259 §11; ADR-004.
 *
 * @api
 */
enum Format: string
{
    case Hal = 'application/hal+json';
    case JsonApi = 'application/vnd.api+json';
    case Json = 'application/json';

    public function mediaType(): MediaType
    {
        [$type, $subtype] = explode('/', $this->value);

        return new MediaType(type: $type, subtype: $subtype);
    }
}
