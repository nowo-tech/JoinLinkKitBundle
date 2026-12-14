<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Application;

use DateInterval;
use DateTimeImmutable;
use Nowo\JoinLinkKitBundle\Domain\Audit\JoinLinkAuditRecord;
use Nowo\JoinLinkKitBundle\Domain\Event\JoinLinkAcceptedEvent;
use Nowo\JoinLinkKitBundle\Domain\Event\JoinLinkIssuedEvent;
use Nowo\JoinLinkKitBundle\Domain\Event\JoinLinkRefusedEvent;
use Nowo\JoinLinkKitBundle\Domain\Event\JoinLinkRevokedEvent;
use Nowo\JoinLinkKitBundle\Domain\Event\JoinLinkRotatedEvent;
use Nowo\JoinLinkKitBundle\Domain\Event\JoinLinksPurgedEvent;
use Nowo\JoinLinkKitBundle\Domain\Exception\AccessDeniedException;
use Nowo\JoinLinkKitBundle\Domain\Exception\AuthenticationRequiredException;
use Nowo\JoinLinkKitBundle\Domain\Exception\InvalidIssueRequestException;
use Nowo\JoinLinkKitBundle\Domain\Exception\JoinLinkExhaustedException;
use Nowo\JoinLinkKitBundle\Domain\Exception\JoinLinkExpiredException;
use Nowo\JoinLinkKitBundle\Domain\Exception\JoinLinkGoneException;
use Nowo\JoinLinkKitBundle\Domain\Exception\JoinLinkNotFoundException;
use Nowo\JoinLinkKitBundle\Domain\Exception\JoinLinkRevokedException;
use Nowo\JoinLinkKitBundle\Domain\Exception\JoinRateLimitedException;
use Nowo\JoinLinkKitBundle\Domain\Exception\JoinRefusedException;
use Nowo\JoinLinkKitBundle\Domain\Exception\TooManyOpenLinksException;
use Nowo\JoinLinkKitBundle\Domain\Link\AcceptanceRecord;
use Nowo\JoinLinkKitBundle\Domain\Link\AcceptanceState;
use Nowo\JoinLinkKitBundle\Domain\Link\AcceptOutcome;
use Nowo\JoinLinkKitBundle\Domain\Link\ActorExport;
use Nowo\JoinLinkKitBundle\Domain\Link\GrantMode;
use Nowo\JoinLinkKitBundle\Domain\Link\IssuedJoinLink;
use Nowo\JoinLinkKitBundle\Domain\Link\IssueRequest;
use Nowo\JoinLinkKitBundle\Domain\Link\JoinGrantResult;
use Nowo\JoinLinkKitBundle\Domain\Link\JoinLinkSnapshot;
use Nowo\JoinLinkKitBundle\Domain\Link\JoinLinkStatus;
use Nowo\JoinLinkKitBundle\Domain\Link\JoinPreview;
use Nowo\JoinLinkKitBundle\Domain\Link\JoinPreviewView;
use Nowo\JoinLinkKitBundle\Domain\Link\JoinResult;
use Nowo\JoinLinkKitBundle\Domain\Link\LinkPage;
use Nowo\JoinLinkKitBundle\Domain\Link\RevokeReason;
use Nowo\JoinLinkKitBundle\Domain\Link\StoredJoinLink;
use Nowo\JoinLinkKitBundle\Domain\Model\ActorRef;
use Nowo\JoinLinkKitBundle\Domain\Model\ClientKey;
use Nowo\JoinLinkKitBundle\Domain\Model\JoinLinkId;
use Nowo\JoinLinkKitBundle\Domain\Model\PresentedToken;
use Nowo\JoinLinkKitBundle\Domain\Model\ResourceRef;
use Nowo\JoinLinkKitBundle\Domain\Model\TokenHash;
use Nowo\JoinLinkKitBundle\Domain\Port\IdGeneratorInterface;
use Nowo\JoinLinkKitBundle\Domain\Port\JoinAccessGateInterface;
use Nowo\JoinLinkKitBundle\Domain\Port\JoinActorResolverInterface;
use Nowo\JoinLinkKitBundle\Domain\Port\JoinLinkAuditSinkInterface;
use Nowo\JoinLinkKitBundle\Domain\Port\JoinLinkStoreInterface;
use Nowo\JoinLinkKitBundle\Domain\Port\JoinRateLimiterInterface;
use Nowo\JoinLinkKitBundle\Domain\Port\JoinResourceProviderInterface;
use Nowo\JoinLinkKitBundle\Domain\Port\JoinUrlGeneratorInterface;
use Nowo\JoinLinkKitBundle\Domain\Port\WriteRunnerInterface;
use Nowo\TransactionContract\ConcurrencyConflict;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

use function max;
use function min;
use function substr;

use const DATE_ATOM;

/**
 * The PHP operations of the bundle (contract sections 9 and 10): issue, rotate, revoke, list, preview, accept, purge,
 * forget and export. Every manage call re-checks access; every write runs in one write unit; events and audit
 * records follow the commit. A DDD host calls these from its own controllers or command handlers; the bundle's join
 * pages call them too. Stateless (FrankenPHP worker mode).
 *
 * @author Héctor Franco Aceituno <hectorfranco@nowo.tech>
 * @copyright 2026 Nowo.tech
 */
final readonly class JoinLinkOperations
{
    /**
     * Builds the operations.
     */
    public function __construct(
        private ProviderRegistry $providers,
        private JoinLinkStoreInterface $store,
        private WriteRunnerInterface $writer,
        private JoinAccessGateInterface $gate,
        private JoinActorResolverInterface $actors,
        private JoinRateLimiterInterface $limiter,
        private JoinLinkAuditSinkInterface $audit,
        private IdGeneratorInterface $ids,
        private JoinUrlGeneratorInterface $urls,
        private JoinLinkSettings $settings,
        private ClockInterface $clock,
        private ?EventDispatcherInterface $events = null,
        private LoggerInterface $logger = new NullLogger(),
        private ?JoinLinkKitSettingsProviderInterface $settingsProvider = null,
    ) {
    }

    /**
     * Issues a link (token shown once in the result).
     *
     * @throws AccessDeniedException|AuthenticationRequiredException|InvalidIssueRequestException|JoinRateLimitedException
     * @throws JoinLinkNotFoundException when the resource is gone
     * @throws JoinRefusedException when the provider refuses the role
     * @throws ConcurrencyConflict|TooManyOpenLinksException
     */
    public function issue(object $user, IssueRequest $request): IssuedJoinLink
    {
        $resource = $request->resource;
        $issuer   = $this->manager($user, $resource);
        $this->limiter->consume(JoinRateLimiterInterface::ISSUE, 'actor:' . $issuer->value);
        $provider = $this->providers->find($resource->type) ?? throw new InvalidIssueRequestException();
        if (!$provider->preview($resource) instanceof JoinPreview) {
            throw new JoinLinkNotFoundException();
        }
        $type = $this->settings()->type($resource->type);
        $role = $request->role ?? $type->defaultRole;
        $provider->validateGrant($resource, $issuer, $role);
        $lifetime = $request->expiresIn instanceof DateInterval ? $this->lifetime($request->expiresIn) : $type->defaultExpiresIn;
        if ($lifetime < $type->minExpiresIn || $lifetime > $type->maxExpiresIn) {
            throw new InvalidIssueRequestException();
        }
        if ($request->maxUses !== null && ($request->maxUses < 1 || $request->maxUses > $type->maxUsesLimit)) {
            throw new InvalidIssueRequestException();
        }
        $token = TokenFactory::generate();
        /** @var JoinLinkSnapshot $link */

        // @igor-ignore - the write runner calls the closure inside one write unit and keeps nothing.
        $link = $this->writer->write(function () use ($resource, $role, $request, $token, $issuer, $lifetime): JoinLinkSnapshot {
            $now = $this->now();
            $this->store->lockResource($resource);
            if ($this->store->countOpen($resource, $now) >= $this->settings()->maxActivePerResource) {
                throw new TooManyOpenLinksException();
            }
            // @igor-ignore - DateTimeImmutable returns a new object; nothing shared is changed.
            $link = new JoinLinkSnapshot($this->ids->linkId(), $resource, $role, $request->label, $token->hint(), $issuer, $now, $now->modify('+' . $lifetime . ' seconds'), $request->maxUses);
            $this->store->insert($link, $token->hash());

            return $link;
        });

        $this->events?->dispatch(new JoinLinkIssuedEvent($link));
        $this->audit->record(new JoinLinkAuditRecord(JoinLinkAuditRecord::ISSUED, $link->id, $resource, $issuer, self::linkContext($link)));

        return new IssuedJoinLink($link, $token, $this->urls->url($token));
    }

    /**
     * Replaces the token of a link: a new link with the same resource, role, label and max uses (uses reset), the old
     * one revoked (`rotated`) in the same unit. "Copy the link again" is a rotate (Q-JL-3).
     *
     * @param ResourceRef|null $resource the resource of the route; the link must belong to it (IDOR guard)
     * @param DateInterval|null $expiresIn new lifetime; null keeps the old lifetime (clamped to the type's bounds)
     *
     * @throws AccessDeniedException|AuthenticationRequiredException|InvalidIssueRequestException|JoinRateLimitedException
     * @throws ConcurrencyConflict|JoinLinkNotFoundException|JoinLinkRevokedException|JoinRefusedException|TooManyOpenLinksException
     */
    public function rotate(object $user, JoinLinkId $id, ?ResourceRef $resource = null, ?DateInterval $expiresIn = null): IssuedJoinLink
    {
        $old    = $this->owned($id, $resource);
        $issuer = $this->manager($user, $old->resource);
        $this->limiter->consume(JoinRateLimiterInterface::ISSUE, 'actor:' . $issuer->value);
        $provider = $this->providers->find($old->resource->type) ?? throw new JoinLinkNotFoundException();
        if (!$provider->preview($old->resource) instanceof JoinPreview) {
            throw new JoinLinkNotFoundException();
        }
        $provider->validateGrant($old->resource, $issuer, $old->role);
        $type = $this->settings()->type($old->resource->type);
        if ($expiresIn instanceof DateInterval) {
            $lifetime = $this->lifetime($expiresIn);
            if ($lifetime < $type->minExpiresIn || $lifetime > $type->maxExpiresIn) {
                throw new InvalidIssueRequestException();
            }
        } else {
            $lifetime = min($type->maxExpiresIn, max($type->minExpiresIn, $old->expiresAt->getTimestamp() - $old->issuedAt->getTimestamp()));
        }
        $token = TokenFactory::generate();
        /** @var JoinLinkSnapshot $link */

        // @igor-ignore - the write runner calls the closure inside one write unit and keeps nothing.
        $link = $this->writer->write(function () use ($old, $token, $issuer, $lifetime): JoinLinkSnapshot {
            $now = $this->now();
            $this->store->lockResource($old->resource);
            $locked = $this->store->lock($old->id) ?? throw new JoinLinkNotFoundException();
            if ($locked->link->revokedAt instanceof DateTimeImmutable) {
                throw new JoinLinkRevokedException();
            }
            $wasOpen = $locked->link->expiresAt > $now ? 1 : 0;
            if ($this->store->countOpen($old->resource, $now) - $wasOpen >= $this->settings()->maxActivePerResource) {
                throw new TooManyOpenLinksException();
            }
            $this->store->revoke($old->id, $issuer, RevokeReason::Rotated, $now);
            // @igor-ignore - DateTimeImmutable returns a new object; nothing shared is changed.
            $link = new JoinLinkSnapshot($this->ids->linkId(), $old->resource, $old->role, $old->label, $token->hint(), $issuer, $now, $now->modify('+' . $lifetime . ' seconds'), $old->maxUses, 0, null, null, null, $old->id);
            $this->store->insert($link, $token->hash());

            return $link;
        });

        $this->events?->dispatch(new JoinLinkRotatedEvent($link, $old->id));
        $this->audit->record(new JoinLinkAuditRecord(JoinLinkAuditRecord::ROTATED, $link->id, $link->resource, $issuer, self::linkContext($link) + ['previous' => $old->id->value]));

        return new IssuedJoinLink($link, $token, $this->urls->url($token));
    }

    /**
     * Revokes a link at once; idempotent (an already revoked link is not an error).
     *
     * @param ResourceRef|null $resource the resource of the route; the link must belong to it (IDOR guard)
     *
     * @throws AccessDeniedException|AuthenticationRequiredException|ConcurrencyConflict|JoinLinkNotFoundException
     */
    public function revoke(object $user, JoinLinkId $id, ?ResourceRef $resource = null): void
    {
        $link  = $this->owned($id, $resource);
        $actor = $this->manager($user, $link->resource);
        /** @var bool $revoked */

        // @igor-ignore - the write runner calls the closure inside one write unit and keeps nothing.
        $revoked = $this->writer->write(fn (): bool => $this->store->revoke($id, $actor, RevokeReason::Manual, $this->now()));
        if ($revoked) {
            $this->revoked($link, RevokeReason::Manual, $actor);
        }
    }

    /**
     * One page of the resource's links (newest first; hint and label only, never the token).
     *
     * @throws AccessDeniedException|AuthenticationRequiredException
     */
    public function list(object $user, ResourceRef $resource, ?JoinLinkStatus $status = null, ?JoinLinkId $after = null): LinkPage
    {
        $this->manager($user, $resource);

        return $this->store->page($resource, $status, $after, $this->settings()->listPageSize, $this->now());
    }

    /**
     * One page of the resource's links without an access check: for operators (console) and host code that already
     * decided access.
     */
    public function browse(ResourceRef $resource, ?JoinLinkStatus $status = null, ?JoinLinkId $after = null): LinkPage
    {
        return $this->store->page($resource, $status, $after, $this->settings()->listPageSize, $this->now());
    }

    /**
     * Resolves a presented token to its link id without any write (the web flow stores it in the session). Counts a
     * miss for unknown or malformed tokens.
     *
     * @throws JoinLinkNotFoundException|JoinRateLimitedException
     */
    public function locate(PresentedToken $token, ?ClientKey $client = null): JoinLinkId
    {
        if ($client instanceof ClientKey) {
            $this->limiter->consume(JoinRateLimiterInterface::PREVIEW, 'client:' . $client->value);
        }

        return $this->resolve($token, $client)->link->id;
    }

    /**
     * What a holder of the link may see, and whether the viewer may join (contract section 9 `preview`). Never writes.
     *
     * @param object|null $viewer the signed-in user, if any
     *
     * @throws JoinLinkGoneException|JoinLinkNotFoundException|JoinRateLimitedException
     */
    public function preview(PresentedToken $token, ?object $viewer = null, ?ClientKey $client = null): JoinPreviewView
    {
        if ($client instanceof ClientKey) {
            $this->limiter->consume(JoinRateLimiterInterface::PREVIEW, 'client:' . $client->value);
        }
        $link     = $this->resolve($token, $client)->link;
        $provider = $this->providers->find($link->resource->type) ?? throw new JoinLinkNotFoundException();
        $preview  = $provider->preview($link->resource) ?? throw new JoinLinkNotFoundException();
        $this->assertUsable($link, $this->now());
        if (!$this->issuerMayInvite($link)) {
            throw new JoinLinkRevokedException();
        }
        $joiner = $viewer !== null ? $this->actors->fromUser($viewer) : null;
        $member = $joiner instanceof ActorRef && $provider->isMember($link->resource, $joiner);
        if (!$member && $link->isExhausted()) {
            throw new JoinLinkExhaustedException();
        }

        return new JoinPreviewView($preview, $link->id, $link->expiresAt, $viewer !== null, $member, $member ? LandingPath::sanitize($provider->landingPath($link->resource)) : null);
    }

    /**
     * Joins the resource (contract section 10). Idempotent: accepting again answers AlreadyAccepted and consumes no
     * use; an existing member consumes no use either.
     *
     * @param object|null $user the signed-in user
     *
     * @throws AuthenticationRequiredException|JoinLinkNotFoundException|JoinRateLimitedException|JoinRefusedException
     * @throws ConcurrencyConflict|JoinLinkGoneException
     */
    public function accept(?object $user, PresentedToken $token, ?ClientKey $client = null): JoinResult
    {
        if ($user === null) {
            throw new AuthenticationRequiredException();
        }
        $joiner = $this->actors->fromUser($user) ?? throw new JoinRefusedException(JoinRefusedException::NOT_ELIGIBLE);
        $this->limiter->consume(JoinRateLimiterInterface::ACCEPT, 'actor:' . $joiner->value);
        if ($client instanceof ClientKey) {
            $this->limiter->consume(JoinRateLimiterInterface::ACCEPT, 'client:' . $client->value);
        }
        $stored   = $this->resolve($token, $client);
        $link     = $stored->link;
        $provider = $this->providers->find($link->resource->type) ?? throw new JoinLinkNotFoundException();
        if (!$provider->preview($link->resource) instanceof JoinPreview) {
            throw new JoinLinkNotFoundException();
        }

        try {
            $this->assertUsable($link, $this->now());
            if (!$this->issuerMayInvite($link)) {
                $this->revokeIssuerLost($link);

                throw new JoinLinkRevokedException();
            }
            $outcome = $this->join($link, $joiner, $provider);
        } catch (JoinLinkGoneException|JoinRefusedException $e) {
            $this->refused($link, $joiner, $e);

            throw $e;
        }

        $this->events?->dispatch(new JoinLinkAcceptedEvent($link->id, $link->resource, $joiner, $outcome, $link->role));
        $this->audit->record(new JoinLinkAuditRecord(JoinLinkAuditRecord::ACCEPTED, $link->id, $link->resource, $joiner, ['role' => $link->role->value, 'hint' => $link->hint->value, 'outcome' => $outcome->value]));

        return new JoinResult($outcome, $link->id, $link->resource, LandingPath::sanitize($provider->landingPath($link->resource)));
    }

    /**
     * Deletes every link of a resource with its acceptances (host call, no user: a deleted group or event).
     * Runs in batches; returns the links deleted.
     *
     * @throws ConcurrencyConflict
     */
    public function purgeResource(ResourceRef $resource): int
    {
        $total = 0;
        do {
            /** @var int $deleted */
            // @igor-ignore - the write runner calls the closure inside one write unit and keeps nothing.
            $deleted = $this->writer->write(fn (): int => $this->store->purgeResource($resource, JoinLinkSettings::PURGE_BATCH));
            $total += $deleted;
        } while ($deleted === JoinLinkSettings::PURGE_BATCH);

        $this->events?->dispatch(new JoinLinksPurgedEvent($total, $resource));
        $this->audit->record(new JoinLinkAuditRecord(JoinLinkAuditRecord::PURGED, null, $resource, null, ['links' => $total]));

        return $total;
    }

    /**
     * Deletes links expired or revoked more than `retention.closed_days` ago, with their acceptances, in batches of
     * 500. Returns the links deleted.
     *
     * @param int|null $maxBatches stop after this many batches (null: until none is left)
     *
     * @throws ConcurrencyConflict
     */
    public function purgeClosed(?int $maxBatches = null): int
    {
        $before  = $this->now()->modify('-' . $this->settings()->closedDays . ' days');
        $total   = 0;
        $batches = 0;
        do {
            /** @var int $deleted */
            // @igor-ignore - the write runner calls the closure inside one write unit and keeps nothing.
            $deleted = $this->writer->write(fn (): int => $this->store->purgeClosed($before, JoinLinkSettings::PURGE_BATCH));
            $total += $deleted;
            ++$batches;
        } while ($deleted === JoinLinkSettings::PURGE_BATCH && ($maxBatches === null || $batches < $maxBatches));

        if ($total > 0) {
            $this->events?->dispatch(new JoinLinksPurgedEvent($total));
            $this->audit->record(new JoinLinkAuditRecord(JoinLinkAuditRecord::PURGED, null, null, null, ['links' => $total]));
        }

        return $total;
    }

    /**
     * GDPR erasure (contract section 14): in one unit, revokes every open link the actor issued (`issuer_lost_right`, no
     * revoker: a forgotten issuer can no longer vouch for them), then deletes the actor's acceptances and clears it as
     * issuer and revoker. The revoked events follow the commit. Returns the rows touched by the erasure.
     *
     * @throws ConcurrencyConflict
     */
    public function forgetActor(ActorRef $actor): int
    {
        /** @var array{int, list<JoinLinkSnapshot>} $forgot */
        // @igor-ignore - the write runner calls the closure inside one write unit and keeps nothing.
        $forgot = $this->writer->write(function () use ($actor): array {
            $now     = $this->now();
            $revoked = [];
            foreach ($this->store->openIssuedBy($actor, $now) as $link) {
                if ($this->store->revoke($link->id, null, RevokeReason::IssuerLostRight, $now)) {
                    $revoked[] = $link;
                }
            }

            return [$this->store->forgetActor($actor), $revoked];
        });
        [$rows, $revoked] = $forgot;
        foreach ($revoked as $link) {
            $this->revoked($link, RevokeReason::IssuerLostRight, null);
        }

        return $rows;
    }

    /**
     * GDPR access (contract section 14): the actor's acceptances and issued links.
     */
    public function exportActor(ActorRef $actor): ActorExport
    {
        return $this->store->exportActor($actor);
    }

    /**
     * The issuer of a manage call: a user the gate lets manage the resource, mapped to an actor.
     *
     * @throws AccessDeniedException
     */
    private function manager(object $user, ResourceRef $resource): ActorRef
    {
        if (!$this->gate->canManage($user, $resource)) {
            throw new AccessDeniedException($this->gate->hidesForbidden());
        }

        return $this->actors->fromUser($user) ?? throw new AccessDeniedException($this->gate->hidesForbidden());
    }

    /**
     * The link by id, checked against the route's resource (byte-exact).
     *
     * @throws JoinLinkNotFoundException
     */
    private function owned(JoinLinkId $id, ?ResourceRef $resource): JoinLinkSnapshot
    {
        $link = $this->store->find($id);
        if (!$link instanceof JoinLinkSnapshot || ($resource instanceof ResourceRef && !$link->resource->equals($resource))) {
            throw new JoinLinkNotFoundException();
        }

        return $link;
    }

    /**
     * The stored link of a presented token: syntax first, then the unique hash index, then `hash_equals`. A miss is
     * counted (per client) and logged at info with a client prefix only.
     *
     * @throws JoinLinkNotFoundException|JoinRateLimitedException
     */
    private function resolve(PresentedToken $token, ?ClientKey $client): StoredJoinLink
    {
        $stored = $token->hash instanceof TokenHash ? $this->store->findByHash($token->hash) : null;
        if ($stored instanceof StoredJoinLink && $token->hash instanceof TokenHash && $stored->hash->equals($token->hash)) {
            return $stored;
        }
        $this->logger->info('Join link miss.', ['client' => $client instanceof ClientKey ? substr($client->value, 0, 8) : null, 'well_formed' => $token->wellFormed]);
        if ($client instanceof ClientKey) {
            $this->limiter->consume(JoinRateLimiterInterface::MISS, 'client:' . $client->value);
        }

        throw new JoinLinkNotFoundException();
    }

    /**
     * Revoked, then expired.
     *
     * @throws JoinLinkExpiredException|JoinLinkRevokedException
     */
    private function assertUsable(JoinLinkSnapshot $link, DateTimeImmutable $now): void
    {
        $status = $link->status($now);
        if ($status === JoinLinkStatus::Revoked) {
            throw new JoinLinkRevokedException();
        }
        if ($status === JoinLinkStatus::Expired) {
            throw new JoinLinkExpiredException();
        }
    }

    /**
     * F6 / Q-JL-7: whether the issuer may still invite (true when the re-check is off). Fails closed: a link without an
     * issuer (forgotten) may not invite while the re-check is on.
     */
    private function issuerMayInvite(JoinLinkSnapshot $link): bool
    {
        if (!$this->settings->recheckIssuer) {
            return true;
        }

        return $link->issuedBy instanceof ActorRef && $this->gate->canIssueByRef($link->issuedBy, $link->resource);
    }

    /**
     * Revokes a link whose issuer lost the right to invite (own unit, so the refusal that follows keeps it).
     *
     * @throws ConcurrencyConflict
     */
    private function revokeIssuerLost(JoinLinkSnapshot $link): void
    {
        /** @var bool $revoked */
        // @igor-ignore - the write runner calls the closure inside one write unit and keeps nothing.
        $revoked = $this->writer->write(fn (): bool => $this->store->revoke($link->id, null, RevokeReason::IssuerLostRight, $this->now()));
        if ($revoked) {
            $this->revoked($link, RevokeReason::IssuerLostRight, null);
        }
    }

    /**
     * Claims a use and grants the membership: one unit (`in_transaction`), or claim then grant then settle
     * (`after_commit`, at-least-once: only a `pending_grant` acceptance is granted again on a replay). The claim also
     * throws the gone, not-found and refused exceptions from inside the unit.
     *
     * @throws ConcurrencyConflict|JoinRefusedException
     */
    private function join(JoinLinkSnapshot $link, ActorRef $joiner, JoinResourceProviderInterface $provider): AcceptOutcome
    {
        $inTransaction = $this->settings->grantMode === GrantMode::InTransaction;
        /** @var array{AcceptOutcome, JoinLinkSnapshot, bool} $claim */

        // @igor-ignore - the write runner calls the closure inside one write unit and keeps nothing.
        $claim                      = $this->writer->write(fn (): array => $this->claim($link->id, $joiner, $provider, $inTransaction));
        [$outcome, $locked, $grant] = $claim;
        if (!$grant) {
            return $outcome;
        }

        try {
            $granted = $provider->grant($locked->resource, $joiner, $locked->role, $locked);
        } catch (JoinRefusedException $e) {
            // @igor-ignore - the write runner calls the closure inside one write unit and keeps nothing.
            $this->writer->write(fn (): AcceptOutcome => $this->settle($locked->id, $joiner, null));

            throw $e;
        }
        /** @var AcceptOutcome $settled */

        // @igor-ignore - the write runner calls the closure inside one write unit and keeps nothing.
        $settled = $this->writer->write(fn (): AcceptOutcome => $this->settle($locked->id, $joiner, $granted));

        return $settled;
    }

    /**
     * Inside the unit (REQ-RUNTIME-003): lock the link row and re-check it, then by the joiner's acceptance:
     *  - none: a member records `already_member` (no use); anyone else passes the cap, the acceptance is inserted
     *    `pending_grant` and the use counted, then the grant runs here (`in_transaction`) or after the commit;
     *  - `joined`: a member gets `already_accepted`; a joiner no longer a member is refused (`removed`) when this link
     *    admitted them (outcome `joined`), and joins afresh (cap, use, row reclaimed) when they only were a member then
     *    (outcome `already_member`);
     *  - `pending_grant` (a lost after-commit grant): a member settles it; anyone else is granted again (the use is already
     *    counted).
     * Returns the outcome, the locked link and whether the grant still has to run after the commit.
     *
     * @throws JoinLinkGoneException|JoinLinkNotFoundException|JoinRefusedException
     *
     * @return array{AcceptOutcome, JoinLinkSnapshot, bool}
     */
    private function claim(JoinLinkId $id, ActorRef $joiner, JoinResourceProviderInterface $provider, bool $inTransaction): array
    {
        $now    = $this->now();
        $locked = ($this->store->lock($id) ?? throw new JoinLinkNotFoundException())->link;
        $this->assertUsable($locked, $now);
        $existing = $this->store->findAcceptance($id, $joiner);
        $member   = $provider->isMember($locked->resource, $joiner);
        if ($existing instanceof AcceptanceRecord && $existing->state === AcceptanceState::Joined) {
            if ($member) {
                return [AcceptOutcome::AlreadyAccepted, $locked, false];
            }
            if ($existing->outcome === AcceptOutcome::Joined) {
                throw new JoinRefusedException(JoinRefusedException::REMOVED);
            }
            // A former member this link never admitted (`already_member`) who left since: a fresh join.
            if ($locked->isExhausted()) {
                throw new JoinLinkExhaustedException();
            }
            // @igor-ignore - a database write through the store; the store keeps no state.
            if (!$this->store->reclaimAcceptance($id, $joiner, $now)) {
                return [AcceptOutcome::AlreadyAccepted, $locked, false];
            }
            $this->store->incrementUses($id);
        } elseif ($existing instanceof AcceptanceRecord) {
            if ($member) {
                // @igor-ignore - a database write through the store; the store keeps no state.
                $this->store->settleAcceptance($id, $joiner, AcceptOutcome::Joined);

                return [AcceptOutcome::AlreadyAccepted, $locked, false];
            }
        } elseif ($member) {
            // @igor-ignore - a database write through the store; the store keeps no state.
            $added = $this->store->addAcceptance(new AcceptanceRecord($this->ids->acceptanceId(), $id, $joiner, AcceptOutcome::AlreadyMember, $now));

            return [$added ? AcceptOutcome::AlreadyMember : AcceptOutcome::AlreadyAccepted, $locked, false];
        } else {
            if ($locked->isExhausted()) {
                throw new JoinLinkExhaustedException();
            }
            // @igor-ignore - a database write through the store; the store keeps no state.
            if (!$this->store->addAcceptance(new AcceptanceRecord($this->ids->acceptanceId(), $id, $joiner, AcceptOutcome::Joined, $now, AcceptanceState::PendingGrant))) {
                // Recorded by another unit in between: no second use and no second grant.
                return [AcceptOutcome::AlreadyAccepted, $locked, false];
            }
            $this->store->incrementUses($id);
        }
        if (!$inTransaction) {
            return [AcceptOutcome::Joined, $locked, true];
        }

        return [$this->settle($id, $joiner, $provider->grant($locked->resource, $joiner, $locked->role, $locked)), $locked, false];
    }

    /**
     * Settles a pending acceptance once the host answered: `joined` (granted), `already_member` (the use is given back)
     * or removed (refused, `null`: the use is given back). Acts only on a row still pending, so a concurrent replay never
     * gives a use back twice; returns `already_accepted` when the row was settled already.
     *
     * @throws ConcurrencyConflict
     */
    private function settle(JoinLinkId $id, ActorRef $joiner, ?JoinGrantResult $granted): AcceptOutcome
    {
        $this->store->lock($id);
        $outcome = match ($granted) {
            JoinGrantResult::Granted       => AcceptOutcome::Joined,
            JoinGrantResult::AlreadyMember => AcceptOutcome::AlreadyMember,
            null                           => null,
        };
        // @igor-ignore - a database write through the store; the store keeps no state.
        $changed = $outcome instanceof AcceptOutcome ? $this->store->settleAcceptance($id, $joiner, $outcome) : $this->store->removePendingAcceptance($id, $joiner);
        if (!$changed) {
            return AcceptOutcome::AlreadyAccepted;
        }
        if ($outcome !== AcceptOutcome::Joined) {
            $this->store->decrementUses($id);
        }

        return $outcome ?? AcceptOutcome::AlreadyAccepted;
    }

    /**
     * Event and audit of a refused accept.
     */
    private function refused(JoinLinkSnapshot $link, ActorRef $joiner, JoinLinkGoneException|JoinRefusedException $e): void
    {
        $reason = $e instanceof JoinRefusedException ? $e->reason : $e->reason();
        $this->events?->dispatch(new JoinLinkRefusedEvent($link->id, $link->resource, $joiner, $e->errorCode(), $reason));
        $this->audit->record(new JoinLinkAuditRecord(JoinLinkAuditRecord::REFUSED, $link->id, $link->resource, $joiner, ['role' => $link->role->value, 'hint' => $link->hint->value, 'code' => $e->errorCode(), 'reason' => $reason]));
    }

    /**
     * Event and audit of a revoke.
     */
    private function revoked(JoinLinkSnapshot $link, RevokeReason $reason, ?ActorRef $by): void
    {
        $this->events?->dispatch(new JoinLinkRevokedEvent($link->id, $link->resource, $reason, $by));
        $this->audit->record(new JoinLinkAuditRecord(JoinLinkAuditRecord::REVOKED, $link->id, $link->resource, $by, ['hint' => $link->hint->value, 'reason' => $reason->value]));
    }

    /**
     * The clock's time truncated to the second (the precision of the stored timestamps).
     */
    private function now(): DateTimeImmutable
    {
        $now = $this->clock->now();

        // @igor-ignore - DateTimeImmutable::setTime() returns a new object; nothing shared is changed.
        return $now->setTime((int) $now->format('H'), (int) $now->format('i'), (int) $now->format('s'));
    }

    /**
     * Lifetime of an interval in seconds, measured from now.
     */
    private function lifetime(DateInterval $interval): int
    {
        $now = $this->now();

        // @igor-ignore - DateTimeImmutable returns a new object; nothing shared is changed.
        return $now->add($interval)->getTimestamp() - $now->getTimestamp();
    }

    /**
     * Audit context of a link.
     *
     * @return array<string, int|string|null>
     */
    private static function linkContext(JoinLinkSnapshot $link): array
    {
        return [
            'role'       => $link->role->value,
            'hint'       => $link->hint->value,
            'expires_at' => $link->expiresAt->format(DATE_ATOM),
            'max_uses'   => $link->maxUses,
            'label'      => $link->label?->value,
        ];
    }

    /**
     * The settings of this call: the provider's runtime settings (asked on every call, clamped), else the configuration.
     */
    private function settings(): JoinLinkSettings
    {
        return $this->settingsProvider instanceof JoinLinkKitSettingsProviderInterface ? $this->settings->withRuntime($this->settingsProvider->settings()) : $this->settings;
    }
}
