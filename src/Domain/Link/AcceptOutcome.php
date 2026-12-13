<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Domain\Link;

/**
 * The result of an accept.
 */
enum AcceptOutcome: string
{
    /** The joiner became a member; one use consumed. */
    case Joined = 'joined';

    /** The joiner already was a member; no use consumed. */
    case AlreadyMember = 'already_member';

    /** The joiner had already accepted this link (idempotent replay); no use consumed, no second grant. */
    case AlreadyAccepted = 'already_accepted';
}
