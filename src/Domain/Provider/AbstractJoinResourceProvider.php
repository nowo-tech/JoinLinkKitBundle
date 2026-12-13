<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Domain\Provider;

use Nowo\JoinLinkKitBundle\Domain\Exception\JoinRefusedException;
use Nowo\JoinLinkKitBundle\Domain\Model\ActorRef;
use Nowo\JoinLinkKitBundle\Domain\Model\GrantRole;
use Nowo\JoinLinkKitBundle\Domain\Model\ResourceRef;
use Nowo\JoinLinkKitBundle\Domain\Model\ResourceType;
use Nowo\JoinLinkKitBundle\Domain\Port\JoinResourceProviderInterface;

use function in_array;

/**
 * Optional base for standard hosts: the type from the constructor, a role allow-list for `validateGrant()` (default
 * `participant` only) and `/` as landing path. Implement `preview()`, `isMember()` and `grant()`.
 */
abstract class AbstractJoinResourceProvider implements JoinResourceProviderInterface
{
    private readonly ResourceType $resourceType;

    /**
     * @param string $type the resource type
     * @param list<string> $grantableRoles roles a link may hand out
     */
    public function __construct(string $type, private readonly array $grantableRoles = ['participant'])
    {
        $this->resourceType = new ResourceType($type);
    }

    /**
     * {@inheritDoc}
     */
    public function type(): ResourceType
    {
        return $this->resourceType;
    }

    /**
     * Refuses roles outside the allow-list.
     *
     * @throws JoinRefusedException
     */
    public function validateGrant(ResourceRef $resource, ActorRef $issuer, GrantRole $role): void
    {
        if (!in_array($role->value, $this->grantableRoles, true)) {
            throw new JoinRefusedException(JoinRefusedException::ROLE_REFUSED);
        }
    }

    /**
     * {@inheritDoc}
     */
    public function landingPath(ResourceRef $resource): string
    {
        return '/';
    }
}
