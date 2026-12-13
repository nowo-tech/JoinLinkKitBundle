<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Domain\Link;

/**
 * The state of a link, computed from its row and the clock.
 */
enum JoinLinkStatus: string
{
    case Active    = 'active';
    case Expired   = 'expired';
    case Revoked   = 'revoked';
    case Exhausted = 'exhausted';
}
