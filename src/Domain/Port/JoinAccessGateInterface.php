<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Domain\Port;

use Nowo\JoinLinkKitBundle\Domain\Model\ActorRef;
use Nowo\JoinLinkKitBundle\Domain\Model\ResourceRef;

/**
 * The decision the operations ask for: the checker's answer, then the `nowo_join_link_kit.access_check` listeners.
 */
interface JoinAccessGateInterface
{
    /**
     * Whether the user may manage the links of the resource.
     */
    public function canManage(?object $user, ResourceRef $resource): bool;

    /**
     * Whether the issuer may still invite to the resource.
     */
    public function canIssueByRef(ActorRef $issuer, ResourceRef $resource): bool;

    /**
     * Whether a denial is answered as "not found" (ACCESS_001) rather than "forbidden" (ACCESS_002).
     */
    public function hidesForbidden(): bool;
}
