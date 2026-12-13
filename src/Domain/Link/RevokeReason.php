<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Domain\Link;

/**
 * Why a link stopped working before its expiry.
 */
enum RevokeReason: string
{
    /** A manager revoked it. */
    case Manual = 'manual';

    /** Replaced by a new token (rotate). */
    case Rotated = 'rotated';

    /** The host closed the resource for joining. */
    case ResourceClosed = 'resource_closed';

    /** The issuer may no longer invite (F6, Q-JL-7). */
    case IssuerLostRight = 'issuer_lost_right';

    /** The resource was purged. */
    case Purged = 'purged';
}
