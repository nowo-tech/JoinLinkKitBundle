<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Domain\Link;

/**
 * What a provider's `grant()` did.
 */
enum JoinGrantResult: string
{
    /** The membership was added. */
    case Granted = 'granted';

    /** The joiner already was a member (a race with another path of the host): no use is consumed. */
    case AlreadyMember = 'already_member';
}
