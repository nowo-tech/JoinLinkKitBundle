<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Tests\Fixtures\Application;

use Closure;
use DateTimeImmutable;
use Nowo\JoinLinkKitBundle\Domain\Link\AcceptanceRecord;
use Nowo\JoinLinkKitBundle\Domain\Link\AcceptOutcome;
use Nowo\JoinLinkKitBundle\Domain\Link\ActorExport;
use Nowo\JoinLinkKitBundle\Domain\Link\JoinLinkSnapshot;
use Nowo\JoinLinkKitBundle\Domain\Link\JoinLinkStatus;
use Nowo\JoinLinkKitBundle\Domain\Link\LinkPage;
use Nowo\JoinLinkKitBundle\Domain\Link\RevokeReason;
use Nowo\JoinLinkKitBundle\Domain\Link\StoredJoinLink;
use Nowo\JoinLinkKitBundle\Domain\Model\ActorRef;
use Nowo\JoinLinkKitBundle\Domain\Model\JoinLinkId;
use Nowo\JoinLinkKitBundle\Domain\Model\ResourceRef;
use Nowo\JoinLinkKitBundle\Domain\Model\TokenHash;
use Nowo\JoinLinkKitBundle\Domain\Port\JoinLinkStoreInterface;

/**
 * A store decorator whose `lock()` and `findByHash()` can be replaced (a link deleted between two reads, a hash index
 * that returns another row).
 */
final class ScriptedStore implements JoinLinkStoreInterface
{
    /** @var (Closure(JoinLinkId): ?StoredJoinLink)|null */
    public ?Closure $lock = null;

    /** @var (Closure(TokenHash): ?StoredJoinLink)|null */
    public ?Closure $findByHash = null;

    /** @var (Closure(AcceptanceRecord): bool)|null */
    public ?Closure $addAcceptance = null;

    /** @var (Closure(JoinLinkId, ActorRef, DateTimeImmutable): bool)|null */
    public ?Closure $reclaimAcceptance = null;

    /** @var (Closure(DateTimeImmutable, int): int)|null */
    public ?Closure $purgeClosed = null;

    public function __construct(private readonly JoinLinkStoreInterface $inner)
    {
    }

    public function findByHash(TokenHash $hash): ?StoredJoinLink
    {
        return $this->findByHash instanceof Closure ? ($this->findByHash)($hash) : $this->inner->findByHash($hash);
    }

    public function find(JoinLinkId $id): ?JoinLinkSnapshot
    {
        return $this->inner->find($id);
    }

    public function lock(JoinLinkId $id): ?StoredJoinLink
    {
        return $this->lock instanceof Closure ? ($this->lock)($id) : $this->inner->lock($id);
    }

    public function lockResource(ResourceRef $resource): void
    {
        $this->inner->lockResource($resource);
    }

    public function countOpen(ResourceRef $resource, DateTimeImmutable $now): int
    {
        return $this->inner->countOpen($resource, $now);
    }

    public function insert(JoinLinkSnapshot $link, TokenHash $hash): void
    {
        $this->inner->insert($link, $hash);
    }

    public function revoke(JoinLinkId $id, ?ActorRef $by, RevokeReason $reason, DateTimeImmutable $at): bool
    {
        return $this->inner->revoke($id, $by, $reason, $at);
    }

    public function incrementUses(JoinLinkId $id): void
    {
        $this->inner->incrementUses($id);
    }

    public function decrementUses(JoinLinkId $id): void
    {
        $this->inner->decrementUses($id);
    }

    public function addAcceptance(AcceptanceRecord $acceptance): bool
    {
        return $this->addAcceptance instanceof Closure ? ($this->addAcceptance)($acceptance) : $this->inner->addAcceptance($acceptance);
    }

    public function findAcceptance(JoinLinkId $id, ActorRef $joiner): ?AcceptanceRecord
    {
        return $this->inner->findAcceptance($id, $joiner);
    }

    public function settleAcceptance(JoinLinkId $id, ActorRef $joiner, AcceptOutcome $outcome): bool
    {
        return $this->inner->settleAcceptance($id, $joiner, $outcome);
    }

    public function reclaimAcceptance(JoinLinkId $id, ActorRef $joiner, DateTimeImmutable $at): bool
    {
        return $this->reclaimAcceptance instanceof Closure ? ($this->reclaimAcceptance)($id, $joiner, $at) : $this->inner->reclaimAcceptance($id, $joiner, $at);
    }

    public function removePendingAcceptance(JoinLinkId $id, ActorRef $joiner): bool
    {
        return $this->inner->removePendingAcceptance($id, $joiner);
    }

    public function openIssuedBy(ActorRef $actor, DateTimeImmutable $now): array
    {
        return $this->inner->openIssuedBy($actor, $now);
    }

    public function page(ResourceRef $resource, ?JoinLinkStatus $status, ?JoinLinkId $after, int $limit, DateTimeImmutable $now): LinkPage
    {
        return $this->inner->page($resource, $status, $after, $limit, $now);
    }

    public function purgeClosed(DateTimeImmutable $before, int $limit): int
    {
        return $this->purgeClosed instanceof Closure ? ($this->purgeClosed)($before, $limit) : $this->inner->purgeClosed($before, $limit);
    }

    public function purgeResource(ResourceRef $resource, int $limit): int
    {
        return $this->inner->purgeResource($resource, $limit);
    }

    public function forgetActor(ActorRef $actor): int
    {
        return $this->inner->forgetActor($actor);
    }

    public function exportActor(ActorRef $actor): ActorExport
    {
        return $this->inner->exportActor($actor);
    }
}
