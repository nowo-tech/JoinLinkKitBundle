<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Tests\Fixtures\Host;

use Nowo\JoinLinkKitBundle\Domain\Model\ActorRef;
use Nowo\JoinLinkKitBundle\Domain\Model\ResourceRef;
use Nowo\JoinLinkKitBundle\Domain\Port\JoinLinkAccessCheckerInterface;
use Symfony\Component\Security\Core\User\UserInterface;

use function in_array;

/**
 * Host access checker of the tests: `owners` maps a user identifier to the resource keys it manages; `lost` lists the
 * identifiers that lost the right to invite.
 */
final class OwnerAccessChecker implements JoinLinkAccessCheckerInterface
{
    /**
     * @param array<string, list<string>> $owners
     * @param list<string> $lost
     */
    public function __construct(public array $owners = ['alice' => ['board:b1', 'board:b2']], public array $lost = [])
    {
    }

    public function canManage(?object $user, ResourceRef $resource): bool
    {
        return $user instanceof UserInterface && in_array($resource->key(), $this->owners[$user->getUserIdentifier()] ?? [], true);
    }

    public function canIssueByRef(ActorRef $issuer, ResourceRef $resource): bool
    {
        return !in_array($issuer->value, $this->lost, true) && in_array($resource->key(), $this->owners[$issuer->value] ?? [], true);
    }
}
