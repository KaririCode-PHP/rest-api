<?php

declare(strict_types=1);

namespace KaririCode\RestApi\Exception;

use KaririCode\Exception\CodeBlock;
use KaririCode\Exception\ErrorCode;
use Override;

// ── Exception: RestCode ──────────────────────────────────────────────
// The codes of block REST 4500–4599 in kariricode/exception's registry.
// ─────────────────────────────────────────────────────────────────────

/**
 * Every code the package throws. 4500–4519 are a request the API cannot
 * serve as it was sent, a patch document that does not parse or whose
 * result is no resource and a page cursor the API does not honour
 * included; 4520–4539 a precondition that does not
 * hold, the state a patch assumes included; 4570–4599 a setting of the
 * package. A code is stable: a case is never renumbered or reused
 * (registry rule 4).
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
 * use KaririCode\RestApi\Exception\RestCode;
 *
 * assert(RestCode::from(4500) === RestCode::NotAcceptable);
 * assert(RestCode::prefix() === 'REST');
 * ```
 *
 * References: ADR-005; ADR-010; ADR-013; kariricode/exception, CODE-BLOCKS.md.
 *
 * @api
 */
enum RestCode: int implements ErrorCode
{
    case NotAcceptable = 4500;
    case UnsupportedMediaType = 4501;
    case ContentTooLarge = 4502;
    case MalformedContent = 4503;
    case PreconditionRequired = 4504;
    case UnsupportedContentCoding = 4505;
    case MalformedPrecondition = 4506;
    case MalformedPatch = 4507;
    case UnprocessablePatch = 4508;
    case InvalidCursor = 4509;
    case PreconditionFailed = 4520;
    case PatchConflict = 4521;
    case InvalidSetting = 4570;

    #[Override]
    public static function prefix(): string
    {
        return 'REST';
    }

    #[Override]
    public static function block(): CodeBlock
    {
        return new CodeBlock(4500, 4599);
    }
}
