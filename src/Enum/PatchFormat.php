<?php

declare(strict_types=1);

namespace KaririCode\RestApi\Enum;

// ── Enum: PatchFormat ────────────────────────────────────────────────
// The patch documents PATCH takes, by their media types.
// ─────────────────────────────────────────────────────────────────────

/**
 * The two JSON patch formats: JSON Merge Patch (RFC 7396), a partial
 * document merged into the resource, and JSON Patch (RFC 6902), a list of
 * operations at JSON Pointer locations. Backed by the media types, which
 * the Content-Type of a PATCH and the Accept-Patch field read (ARFA 1.3
 * E-003).
 *
 * Preconditions: none.
 *
 * Thread-safety: an enum.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\RestApi\Core\PatchBody;
 * use KaririCode\RestApi\Enum\PatchFormat;
 *
 * $patch = new PatchBody([PatchFormat::Merge]);
 *
 * assert($patch->mediaTypes === ['application/merge-patch+json']);   // for Accept-Patch
 * ```
 *
 * References: RFC 7396 §4; RFC 6902 §6; RFC 5789 §3.1; ADR-010.
 *
 * @api
 */
enum PatchFormat: string
{
    case Merge = 'application/merge-patch+json';
    case Json = 'application/json-patch+json';
}
