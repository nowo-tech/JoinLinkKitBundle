<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Infrastructure\Symfony\Security;

use Nowo\JoinLinkKitBundle\Domain\Model\ActorRef;
use Nowo\JoinLinkKitBundle\Domain\Model\ResourceRef;
use Nowo\JoinLinkKitBundle\Domain\Port\JoinLinkAccessCheckerInterface;

/**
 * Everyone may manage every resource (demos only: `access_checker: allow_all` needs `allow_unauthenticated: true`).
 */
final readonly class AllowAllJoinLinkAccessChecker implements JoinLinkAccessCheckerInterface
{
    /**
     * {@inheritDoc}
     */
    public function canManage(?object $user, ResourceRef $resource): bool
    {
        return true;
    }

    /**
     * {@inheritDoc}
     */
    public function canIssueByRef(ActorRef $issuer, ResourceRef $resource): bool
    {
        return true;
    }
}
