<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Domain\Event;

use Nowo\JoinLinkKitBundle\Domain\Model\ActorRef;
use Nowo\JoinLinkKitBundle\Domain\Model\JoinLinkId;
use Nowo\JoinLinkKitBundle\Domain\Model\ResourceRef;

/**
 * Dispatched when an accept of a known link is refused (expired, revoked, used up, provider refusal).
 */
final readonly class JoinLinkRefusedEvent
{
    /**
     * @param string $code the error code (`JOIN_002`…`JOIN_005`)
     * @param string $reason `expired`, `revoked`, `used_up` or the provider's reason
     */
    public function __construct(
        public JoinLinkId $linkId,
        public ResourceRef $resource,
        public ActorRef $joiner,
        public string $code,
        public string $reason,
    ) {
    }
}
