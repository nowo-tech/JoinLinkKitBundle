<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Application;

use function preg_match;

/**
 * Open-redirect guard for the provider's landing path (contract section 13.1): a same-origin absolute path (`/…`,
 * not `//…`, no backslash, no control characters, no scheme); anything else is refused.
 */
final class LandingPath
{
    /**
     * The path when it is safe, else null.
     */
    public static function sanitize(string $path): ?string
    {
        return preg_match('#\A/(?![/\\\\])[^\\\\\x00-\x20\x7f]{0,2047}\z#D', $path) === 1 ? $path : null;
    }
}
