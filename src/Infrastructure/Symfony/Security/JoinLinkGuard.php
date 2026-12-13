<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Infrastructure\Symfony\Security;

use Nowo\JoinLinkKitBundle\Domain\Model\ActorRef;
use Nowo\JoinLinkKitBundle\Domain\Model\ResourceRef;
use Nowo\JoinLinkKitBundle\Domain\Port\JoinAccessGateInterface;
use Nowo\JoinLinkKitBundle\Domain\Port\JoinLinkAccessCheckerInterface;
use Nowo\JoinLinkKitBundle\Infrastructure\Symfony\Event\JoinLinkAccessCheckEvent;
use Nowo\JoinLinkKitBundle\Infrastructure\Symfony\Event\JoinLinkEvents;
use Symfony\Component\Security\Core\Role\RoleHierarchyInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;

use function array_intersect;

/**
 * The guard (house access pattern): the checker's decision (no user: denied unless `allow_unauthenticated`), then the
 * `nowo_join_link_kit.access_check` listeners. Also decides who may join through the pages (`security.access_roles`).
 * Nothing is kept between calls.
 */
final readonly class JoinLinkGuard implements JoinAccessGateInterface
{
    /**
     * @param list<string> $accessRoles roles a joiner needs on the pages
     */
    public function __construct(
        private JoinLinkAccessCheckerInterface $checker,
        private EventDispatcherInterface $dispatcher,
        private bool $allowUnauthenticated = false,
        private bool $hideForbidden = true,
        private array $accessRoles = ['ROLE_USER'],
        private ?RoleHierarchyInterface $roleHierarchy = null,
    ) {
    }

    /**
     * {@inheritDoc}
     */
    public function canManage(?object $user, ResourceRef $resource): bool
    {
        $default = ($user !== null || $this->allowUnauthenticated) && $this->checker->canManage($user, $resource);
        $event   = new JoinLinkAccessCheckEvent($user, $resource, $default);
        $this->dispatcher->dispatch($event, JoinLinkEvents::ACCESS_CHECK);

        return $event->isGranted();
    }

    /**
     * {@inheritDoc}
     */
    public function canIssueByRef(ActorRef $issuer, ResourceRef $resource): bool
    {
        return $this->checker->canIssueByRef($issuer, $resource);
    }

    /**
     * {@inheritDoc}
     */
    public function hidesForbidden(): bool
    {
        return $this->hideForbidden;
    }

    /**
     * Whether the user may join through the pages: a Symfony user holding one of `security.access_roles` (role
     * hierarchy applied); any other object is left to the actor resolver.
     */
    public function canJoin(?object $user): bool
    {
        if ($user === null) {
            return false;
        }
        if (!$user instanceof UserInterface) {
            return true;
        }
        $held = $user->getRoles();
        if ($this->roleHierarchy instanceof RoleHierarchyInterface) {
            $held = $this->roleHierarchy->getReachableRoleNames($held);
        }

        return $this->accessRoles === [] || array_intersect($held, $this->accessRoles) !== [];
    }
}
