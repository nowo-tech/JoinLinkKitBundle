<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Domain\Link;

use DateInterval;
use Nowo\JoinLinkKitBundle\Domain\Model\GrantRole;
use Nowo\JoinLinkKitBundle\Domain\Model\LinkLabel;
use Nowo\JoinLinkKitBundle\Domain\Model\ResourceRef;

/**
 * What an owner asks for when issuing a link. Null fields take the defaults of the resource type; bounds are checked
 * by the operation (JOIN_006).
 */
final readonly class IssueRequest
{
    /**
     * @param DateInterval|null $expiresIn lifetime (default `default_expires_in`, bounds `min_expires_in`…`max_expires_in`)
     * @param int|null $maxUses 1…`max_uses_limit`, null = no cap
     */
    public function __construct(
        public ResourceRef $resource,
        public ?GrantRole $role = null,
        public ?DateInterval $expiresIn = null,
        public ?int $maxUses = null,
        public ?LinkLabel $label = null,
    ) {
    }
}
