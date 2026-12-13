<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Domain\Event;

use Nowo\JoinLinkKitBundle\Domain\Link\JoinLinkSnapshot;

/**
 * Dispatched after the commit of an issue (never carries the token, the hash or the URL).
 */
final readonly class JoinLinkIssuedEvent
{
    /**
     * Builds the event.
     */
    public function __construct(public JoinLinkSnapshot $link)
    {
    }
}
