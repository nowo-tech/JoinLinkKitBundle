<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Domain\Link;

/**
 * Whether the host confirmed the grant of an acceptance (contract section 7).
 */
enum AcceptanceState: string
{
    /** The use is claimed; the host grant is not confirmed yet (`after_commit`). A replay grants again. */
    case PendingGrant = 'pending_grant';

    /** The grant is confirmed (or no grant was needed: an existing member). A replay never grants again. */
    case Joined = 'joined';
}
