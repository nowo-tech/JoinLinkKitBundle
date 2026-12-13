<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Domain\Link;

use Nowo\JoinLinkKitBundle\Domain\Model\JoinLinkId;

/**
 * One keyset page of a resource's links, newest first.
 */
final readonly class LinkPage
{
    /**
     * @param list<JoinLinkSnapshot> $items
     * @param JoinLinkId|null $next cursor of the next page (null: last page)
     */
    public function __construct(public array $items, public ?JoinLinkId $next)
    {
    }
}
