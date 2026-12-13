<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Tests\Fixtures\Host;

use Closure;
use Doctrine\DBAL\Connection;
use Nowo\JoinLinkKitBundle\Domain\Exception\JoinRefusedException;
use Nowo\JoinLinkKitBundle\Domain\Link\JoinGrantResult;
use Nowo\JoinLinkKitBundle\Domain\Link\JoinLinkSnapshot;
use Nowo\JoinLinkKitBundle\Domain\Link\JoinPreview;
use Nowo\JoinLinkKitBundle\Domain\Model\ActorRef;
use Nowo\JoinLinkKitBundle\Domain\Model\GrantRole;
use Nowo\JoinLinkKitBundle\Domain\Model\ResourceRef;
use Nowo\JoinLinkKitBundle\Domain\Provider\AbstractJoinResourceProvider;
use Nowo\JoinLinkKitBundle\Infrastructure\Symfony\Attribute\AsJoinResourceProvider;

use function is_array;
use function is_numeric;
use function is_string;

/**
 * A DB-backed host provider (`board`): preview from `host_board` (closed → null), members in `host_board_member`,
 * an optional capacity (refused with `capacity`), landing `/boards/<id>`.
 */
#[AsJoinResourceProvider(type: 'board')]
final class BoardProvider extends AbstractJoinResourceProvider
{
    public function __construct(private readonly Connection $connection, private readonly HostHooks $hooks = new HostHooks())
    {
        parent::__construct('board', ['participant', 'editor']);
    }

    public function preview(ResourceRef $resource): ?JoinPreview
    {
        $row = $this->connection->fetchAssociative('SELECT title, closed FROM host_board WHERE id = ?', [$resource->id->value]);
        if (!is_array($row) || !is_string($row['title']) || !is_numeric($row['closed']) || (int) $row['closed'] === 1) {
            return null;
        }

        return new JoinPreview($row['title'], subtitle: 'A shared board', extra: ['owner_city' => 'Madrid']);
    }

    public function isMember(ResourceRef $resource, ActorRef $joiner): bool
    {
        return $this->connection->fetchOne('SELECT actor FROM host_board_member WHERE board_id = ? AND actor = ?', [$resource->id->value, $joiner->value]) === $joiner->value;
    }

    public function grant(ResourceRef $resource, ActorRef $joiner, GrantRole $role, JoinLinkSnapshot $link): JoinGrantResult
    {
        ++$this->hooks->grants;
        if ($this->hooks->beforeGrant instanceof Closure) {
            ($this->hooks->beforeGrant)();
        }
        if ($this->hooks->refuse !== null) {
            throw new JoinRefusedException($this->hooks->refuse);
        }
        if ($this->hooks->forceAlreadyMember || $this->isMember($resource, $joiner)) {
            return JoinGrantResult::AlreadyMember;
        }
        $capacity = $this->connection->fetchOne('SELECT capacity FROM host_board WHERE id = ?', [$resource->id->value]);
        $members  = $this->connection->fetchOne('SELECT COUNT(*) FROM host_board_member WHERE board_id = ?', [$resource->id->value]);
        if (is_numeric($capacity) && is_numeric($members) && (int) $members >= (int) $capacity) {
            throw new JoinRefusedException(JoinRefusedException::CAPACITY);
        }
        $this->connection->insert('host_board_member', ['board_id' => $resource->id->value, 'actor' => $joiner->value, 'role' => $role->value]);

        return JoinGrantResult::Granted;
    }

    public function landingPath(ResourceRef $resource): string
    {
        return '/boards/' . $resource->id->value;
    }
}
