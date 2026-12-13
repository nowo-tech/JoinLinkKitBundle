<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Domain\Port;

use Nowo\JoinLinkKitBundle\Domain\Exception\JoinRefusedException;
use Nowo\JoinLinkKitBundle\Domain\Link\JoinGrantResult;
use Nowo\JoinLinkKitBundle\Domain\Link\JoinLinkSnapshot;
use Nowo\JoinLinkKitBundle\Domain\Link\JoinPreview;
use Nowo\JoinLinkKitBundle\Domain\Model\ActorRef;
use Nowo\JoinLinkKitBundle\Domain\Model\GrantRole;
use Nowo\JoinLinkKitBundle\Domain\Model\ResourceRef;
use Nowo\JoinLinkKitBundle\Domain\Model\ResourceType;

/**
 * The host SPI of one resource type (contract section 7). Register one service per type: `#[AsJoinResourceProvider(type:
 * 'plan')]` (autoconfigured), or the tag `nowo_join_link_kit.resource_provider` with a `type` attribute. The registry
 * ignores a provider whose type() differs from its registered type.
 * Implementations are stateless (FrankenPHP worker mode): nothing of a call is kept on the service.
 */
interface JoinResourceProviderInterface
{
    /** The service tag. */
    public const TAG = 'nowo_join_link_kit.resource_provider';

    /**
     * The resource type this provider serves.
     */
    public function type(): ResourceType;

    /**
     * The fields anyone holding a link may see; null = the resource is gone or closed for joining (JOIN_001).
     */
    public function preview(ResourceRef $resource): ?JoinPreview;

    /**
     * Called at issue: refuse roles the issuer may not hand out (no escalation by link).
     *
     * @throws JoinRefusedException
     */
    public function validateGrant(ResourceRef $resource, ActorRef $issuer, GrantRole $role): void;

    /**
     * Read-only, before a use is claimed: an existing member consumes no use.
     */
    public function isMember(ResourceRef $resource, ActorRef $joiner): bool;

    /**
     * Adds the membership through the host's own code, inside the bundle's write unit (default `in_transaction`) or
     * after its commit (`after_commit`). Must be idempotent per resource and joiner, must not commit, and dispatches
     * side effects after the commit (host outbox or listener). Throw JoinRefusedException to refuse: the whole unit is
     * rolled back and no use is consumed.
     *
     * @throws JoinRefusedException
     */
    public function grant(ResourceRef $resource, ActorRef $joiner, GrantRole $role, JoinLinkSnapshot $link): JoinGrantResult;

    /**
     * Same-origin path where the joiner lands after joining (e.g. `/plans/42`); anything else falls back to `/`.
     */
    public function landingPath(ResourceRef $resource): string;
}
