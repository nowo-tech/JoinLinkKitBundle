<?php

declare(strict_types=1);

namespace App\Join;

use Nowo\JoinLinkKitBundle\Domain\Exception\JoinRefusedException;
use Nowo\JoinLinkKitBundle\Domain\Link\JoinGrantResult;
use Nowo\JoinLinkKitBundle\Domain\Link\JoinLinkSnapshot;
use Nowo\JoinLinkKitBundle\Domain\Link\JoinPreview;
use Nowo\JoinLinkKitBundle\Domain\Model\ActorRef;
use Nowo\JoinLinkKitBundle\Domain\Model\GrantRole;
use Nowo\JoinLinkKitBundle\Domain\Model\ResourceRef;
use Nowo\JoinLinkKitBundle\Domain\Provider\AbstractJoinResourceProvider;
use Nowo\JoinLinkKitBundle\Infrastructure\Symfony\Attribute\AsJoinResourceProvider;

use function count;

/**
 * The "board" resource type of the demo (standard host: extends the bundle's base class). The preview shows only the
 * title and a fixed subtitle: never members, owners or counts.
 */
#[AsJoinResourceProvider(type: 'board')]
final class BoardJoinProvider extends AbstractJoinResourceProvider
{
    public function __construct(private readonly Boards $boards)
    {
        parent::__construct('board', ['participant']);
    }

    public function preview(ResourceRef $resource): ?JoinPreview
    {
        $board = $this->boards->find($resource->id->value);

        return $board === null ? null : new JoinPreview($board['title'], subtitle: 'A group ride of the Join Link Kit demo.');
    }

    public function isMember(ResourceRef $resource, ActorRef $joiner): bool
    {
        return $this->boards->isMember($resource->id->value, $joiner->value);
    }

    public function grant(ResourceRef $resource, ActorRef $joiner, GrantRole $role, JoinLinkSnapshot $link): JoinGrantResult
    {
        $board = $this->boards->find($resource->id->value);
        if ($board === null) {
            throw new JoinRefusedException(JoinRefusedException::RESOURCE_CLOSED);
        }
        if ($this->boards->isMember($board['id'], $joiner->value)) {
            return JoinGrantResult::AlreadyMember;
        }
        if (count($this->boards->members($board['id'])) >= $board['capacity']) {
            throw new JoinRefusedException(JoinRefusedException::CAPACITY);
        }

        return $this->boards->addMember($board['id'], $joiner->value, $role->value) ? JoinGrantResult::Granted : JoinGrantResult::AlreadyMember;
    }

    public function landingPath(ResourceRef $resource): string
    {
        return '/boards/' . $resource->id->value;
    }
}
