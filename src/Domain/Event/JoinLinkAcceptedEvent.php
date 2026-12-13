<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Domain\Event;

use Nowo\JoinLinkKitBundle\Domain\Link\AcceptOutcome;
use Nowo\JoinLinkKitBundle\Domain\Model\ActorRef;
use Nowo\JoinLinkKitBundle\Domain\Model\GrantRole;
use Nowo\JoinLinkKitBundle\Domain\Model\JoinLinkId;
use Nowo\JoinLinkKitBundle\Domain\Model\ResourceRef;

/**
 * Dispatched after the commit of an accept, for every outcome (Joined, AlreadyMember, AlreadyAccepted). A host can
 * create follow-up state here (a pending RSVP) instead of inside `grant()`.
 */
final readonly class JoinLinkAcceptedEvent
{
    /**
     * Builds the event.
     */
    public function __construct(
        public JoinLinkId $linkId,
        public ResourceRef $resource,
        public ActorRef $joiner,
        public AcceptOutcome $outcome,
        public GrantRole $role,
    ) {
    }
}
