<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Domain\Port;

use Nowo\JoinLinkKitBundle\Domain\Model\ActorRef;

/**
 * Maps the host's user object to an actor reference. Default: `getUserIdentifier()` of a Symfony user. Null = not
 * eligible (unverified or paused account): an accept is refused with `JOIN_005 not_eligible`.
 */
interface JoinActorResolverInterface
{
    /**
     * The actor of the user, or null when the user may not take part.
     */
    public function fromUser(object $user): ?ActorRef;
}
