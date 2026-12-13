<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Infrastructure\Symfony\Security;

use Nowo\JoinLinkKitBundle\Domain\Model\ActorRef;
use Nowo\JoinLinkKitBundle\Domain\Model\ResourceRef;
use Nowo\JoinLinkKitBundle\Domain\Port\JoinLinkAccessCheckerInterface;
use Symfony\Component\Security\Core\Role\RoleHierarchyInterface;
use Symfony\Component\Security\Core\User\UserInterface;

use function array_intersect;

/**
 * The default checker (REQ-UI-002): managing needs one of `security.manage_roles` (default `[]`: nobody), overridable
 * per type (`resource_types.<type>.manage_roles`), role hierarchy applied. A role says nothing about who owns which
 * resource, so real hosts map ownership through their own checker or the `nowo_join_link_kit.access_check` event.
 * `canIssueByRef()` answers true: a role checker cannot judge a stored actor (hosts with a checker re-check it).
 */
final readonly class ConfigurableJoinLinkAccessChecker implements JoinLinkAccessCheckerInterface
{
    /**
     * @param list<string> $manageRoles
     * @param array<string, list<string>|null> $typeRoles per resource type
     */
    public function __construct(
        private array $manageRoles = [],
        private array $typeRoles = [],
        private ?RoleHierarchyInterface $roleHierarchy = null,
    ) {
    }

    /**
     * {@inheritDoc}
     */
    public function canManage(?object $user, ResourceRef $resource): bool
    {
        return $this->holds($user, $this->typeRoles[$resource->type->value] ?? $this->manageRoles);
    }

    /**
     * {@inheritDoc}
     */
    public function canIssueByRef(ActorRef $issuer, ResourceRef $resource): bool
    {
        return true;
    }

    /**
     * Whether the user holds one of the roles.
     *
     * @param list<string> $roles
     */
    private function holds(?object $user, array $roles): bool
    {
        if (!$user instanceof UserInterface || $roles === []) {
            return false;
        }
        $held = $user->getRoles();
        if ($this->roleHierarchy instanceof RoleHierarchyInterface) {
            $held = $this->roleHierarchy->getReachableRoleNames($held);
        }

        return array_intersect($held, $roles) !== [];
    }
}
