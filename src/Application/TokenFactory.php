<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Application;

use Nowo\JoinLinkKitBundle\Domain\Model\JoinToken;

use function base64_encode;
use function random_bytes;
use function rtrim;
use function strtr;

/**
 * Generates tokens: 32 bytes from the CSPRNG, base64url without padding (43 characters), prefix `jl1_` (contract
 * section 6). 256 bits: guessing is infeasible at any limiter setting.
 */
final class TokenFactory
{
    /**
     * A new random token.
     */
    public static function generate(): JoinToken
    {
        return new JoinToken(JoinToken::PREFIX . rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '='));
    }
}
