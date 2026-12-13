<?php

declare(strict_types=1);

namespace App\Join;

use Nowo\JoinLinkKitBundle\Domain\Model\ActorRef;
use Nowo\JoinLinkKitBundle\Domain\Model\ResourceRef;
use Nowo\JoinLinkKitBundle\Domain\Port\JoinLinkAccessCheckerInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * Only the owner of a board manages its links, and a link keeps working only while its issuer still owns the board
 * (re-checked at preview and accept). Everything else is denied.
 */
final readonly class BoardOwnerAccessChecker implements JoinLinkAccessCheckerInterface
{
    public function __construct(private Boards $boards)
    {
    }

    public function canManage(?object $user, ResourceRef $resource): bool
    {
        return $user instanceof UserInterface && $this->owns($user->getUserIdentifier(), $resource);
    }

    public function canIssueByRef(ActorRef $issuer, ResourceRef $resource): bool
    {
        return $this->owns($issuer->value, $resource);
    }

    private function owns(string $actor, ResourceRef $resource): bool
    {
        if ($resource->type->value !== 'board') {
            return false;
        }
        $board = $this->boards->find($resource->id->value);

        return $board !== null && $board['owner'] === $actor;
    }
}
