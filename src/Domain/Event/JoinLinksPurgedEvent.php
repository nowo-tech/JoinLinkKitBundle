<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Domain\Event;

use Nowo\JoinLinkKitBundle\Domain\Model\ResourceRef;

/**
 * Dispatched after a purge: closed links past retention (`$resource` null) or every link of one resource.
 */
final readonly class JoinLinksPurgedEvent
{
    /**
     * @param int $links links deleted (with their acceptances)
     */
    public function __construct(public int $links, public ?ResourceRef $resource = null)
    {
    }
}
