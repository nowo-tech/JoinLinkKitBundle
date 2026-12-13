<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Domain\Port;

use Nowo\JoinLinkKitBundle\Domain\Model\ActorRef;
use Nowo\JoinLinkKitBundle\Domain\Model\ResourceRef;

/**
 * Who may manage the links of a resource (house access pattern, REQ-UI-002). Defaults: the role-based checker
 * (`security.manage_roles`, deny by default) and the allow-all checker (demos). A DDD host implements it on its own
 * permission policy.
 */
interface JoinLinkAccessCheckerInterface
{
    /**
     * Whether the user may issue, list, rotate and revoke links of the resource.
     */
    public function canManage(?object $user, ResourceRef $resource): bool;

    /**
     * Whether the issuer of a link may still invite to the resource (re-checked at preview and accept when
     * `security.recheck_issuer`, Q-JL-7). False: the link behaves as revoked (`issuer_lost_right`).
     */
    public function canIssueByRef(ActorRef $issuer, ResourceRef $resource): bool;
}
