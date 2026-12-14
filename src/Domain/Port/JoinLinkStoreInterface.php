<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Domain\Port;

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

/**
 * Storage of links, acceptances and per-resource lock rows (DBAL by default). Every read by resource or actor is
 * re-checked byte for byte (REQ-SEC-006). Write methods run inside the caller's write unit.
 */
interface JoinLinkStoreInterface
{
    /**
     * The link with this hash (unique index), without a lock.
     */
    public function findByHash(TokenHash $hash): ?StoredJoinLink;

    /**
     * The link with this id, without a lock.
     */
    public function find(JoinLinkId $id): ?JoinLinkSnapshot;

    /**
     * The link with this id, row-locked until the end of the transaction (`SELECT … FOR UPDATE`).
     */
    public function lock(JoinLinkId $id): ?StoredJoinLink;

    /**
     * Takes the resource's lock row (created on first use), held until the end of the transaction (Q-JL-11).
     */
    public function lockResource(ResourceRef $resource): void;

    /**
     * Number of links of the resource that are neither revoked nor expired at `$now` (used-up links count: they still
     * show in the owner's list until they expire).
     */
    public function countOpen(ResourceRef $resource, DateTimeImmutable $now): int;

    /**
     * Inserts a new link.
     */
    public function insert(JoinLinkSnapshot $link, TokenHash $hash): void;

    /**
     * Marks the link revoked unless it already is (conditional update). Returns whether this call revoked it.
     */
    public function revoke(JoinLinkId $id, ?ActorRef $by, RevokeReason $reason, DateTimeImmutable $at): bool;

    /**
     * `uses = uses + 1` (call with the link row locked).
     */
    public function incrementUses(JoinLinkId $id): void;

    /**
     * `uses = uses - 1` when above zero (after-commit compensation).
     */
    public function decrementUses(JoinLinkId $id): void;

    /**
     * Inserts the acceptance unless one exists for the link and joiner (unique key). Returns whether a row was added.
     */
    public function addAcceptance(AcceptanceRecord $acceptance): bool;

    /**
     * The acceptance of the joiner for the link.
     */
    public function findAcceptance(JoinLinkId $id, ActorRef $joiner): ?AcceptanceRecord;

    /**
     * Confirms a pending acceptance (state `joined`, with the final outcome). Returns whether a pending row was changed.
     */
    public function settleAcceptance(JoinLinkId $id, ActorRef $joiner, AcceptOutcome $outcome): bool;

    /**
     * Turns a settled `already_member` acceptance into a fresh claim (`joined`, `pending_grant`, accepted at `$at`): the
     * joiner left the resource and joins again through this link. Returns whether such a row was changed.
     */
    public function reclaimAcceptance(JoinLinkId $id, ActorRef $joiner, DateTimeImmutable $at): bool;

    /**
     * Deletes a pending acceptance of the joiner for the link (a refused grant). Returns whether a row was deleted.
     */
    public function removePendingAcceptance(JoinLinkId $id, ActorRef $joiner): bool;

    /**
     * One keyset page of the resource's links (newest first), optionally filtered by status at `$now`.
     */
    public function page(ResourceRef $resource, ?JoinLinkStatus $status, ?JoinLinkId $after, int $limit, DateTimeImmutable $now): LinkPage;

    /**
     * Deletes up to `$limit` links (and their acceptances) expired or revoked before `$before`. Returns links deleted.
     */
    public function purgeClosed(DateTimeImmutable $before, int $limit): int;

    /**
     * Deletes up to `$limit` links (and their acceptances) of the resource, and its lock row once none is left.
     * Returns links deleted.
     */
    public function purgeResource(ResourceRef $resource, int $limit): int;

    /**
     * The links the actor issued that are not revoked and not expired at `$now` (GDPR forget revokes them first).
     *
     * @return list<JoinLinkSnapshot>
     */
    public function openIssuedBy(ActorRef $actor, DateTimeImmutable $now): array;

    /**
     * Deletes the acceptances of the actor and clears it as issuer / revoker. Returns rows touched.
     */
    public function forgetActor(ActorRef $actor): int;

    /**
     * The actor's acceptances and issued links.
     */
    public function exportActor(ActorRef $actor): ActorExport;
}
