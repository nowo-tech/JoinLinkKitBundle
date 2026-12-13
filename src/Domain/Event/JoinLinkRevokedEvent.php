<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Domain\Event;

use Nowo\JoinLinkKitBundle\Domain\Link\RevokeReason;
use Nowo\JoinLinkKitBundle\Domain\Model\ActorRef;
use Nowo\JoinLinkKitBundle\Domain\Model\JoinLinkId;
use Nowo\JoinLinkKitBundle\Domain\Model\ResourceRef;

/**
 * Dispatched after the commit of a revoke (manual, or `issuer_lost_right` found at accept / preview).
 */
final readonly class JoinLinkRevokedEvent
{
    /**
     * Builds the event.
     */
    public function __construct(public JoinLinkId $linkId, public ResourceRef $resource, public RevokeReason $reason, public ?ActorRef $by)
    {
    }
}
