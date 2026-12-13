<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Domain\Event;

use Nowo\JoinLinkKitBundle\Domain\Link\JoinLinkSnapshot;
use Nowo\JoinLinkKitBundle\Domain\Model\JoinLinkId;

/**
 * Dispatched after the commit of a rotate: `$link` replaces `$previous`, which is revoked (`rotated`).
 */
final readonly class JoinLinkRotatedEvent
{
    /**
     * Builds the event.
     */
    public function __construct(public JoinLinkSnapshot $link, public JoinLinkId $previous)
    {
    }
}
