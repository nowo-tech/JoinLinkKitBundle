<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Tests\Integration\Database;

use DateInterval;
use DateTimeImmutable;
use DateTimeZone;
use Nowo\JoinLinkKitBundle\Application\JoinLinkSettings;
use Nowo\JoinLinkKitBundle\Domain\Audit\JoinLinkAuditRecord;
use Nowo\JoinLinkKitBundle\Domain\Event\JoinLinkAcceptedEvent;
use Nowo\JoinLinkKitBundle\Domain\Event\JoinLinkIssuedEvent;
use Nowo\JoinLinkKitBundle\Domain\Event\JoinLinkRefusedEvent;
use Nowo\JoinLinkKitBundle\Domain\Event\JoinLinkRevokedEvent;
use Nowo\JoinLinkKitBundle\Domain\Exception\AuthenticationRequiredException;
use Nowo\JoinLinkKitBundle\Domain\Exception\JoinLinkExhaustedException;
use Nowo\JoinLinkKitBundle\Domain\Exception\JoinLinkExpiredException;
use Nowo\JoinLinkKitBundle\Domain\Exception\JoinLinkGoneException;
use Nowo\JoinLinkKitBundle\Domain\Exception\JoinLinkNotFoundException;
use Nowo\JoinLinkKitBundle\Domain\Exception\JoinLinkRevokedException;
use Nowo\JoinLinkKitBundle\Domain\Exception\JoinRateLimitedException;
use Nowo\JoinLinkKitBundle\Domain\Exception\JoinRefusedException;
use Nowo\JoinLinkKitBundle\Domain\Link\AcceptanceRecord;
use Nowo\JoinLinkKitBundle\Domain\Link\AcceptanceState;
use Nowo\JoinLinkKitBundle\Domain\Link\AcceptOutcome;
use Nowo\JoinLinkKitBundle\Domain\Link\GrantMode;
use Nowo\JoinLinkKitBundle\Domain\Link\IssueRequest;
use Nowo\JoinLinkKitBundle\Domain\Link\JoinLinkSnapshot;
use Nowo\JoinLinkKitBundle\Domain\Link\JoinPreviewView;
use Nowo\JoinLinkKitBundle\Domain\Link\JoinResult;
use Nowo\JoinLinkKitBundle\Domain\Link\RevokeReason;
use Nowo\JoinLinkKitBundle\Domain\Link\StoredJoinLink;
use Nowo\JoinLinkKitBundle\Domain\Model\ActorRef;
use Nowo\JoinLinkKitBundle\Domain\Model\ClientKey;
use Nowo\JoinLinkKitBundle\Domain\Model\GrantRole;
use Nowo\JoinLinkKitBundle\Domain\Model\JoinLinkId;
use Nowo\JoinLinkKitBundle\Domain\Model\JoinToken;
use Nowo\JoinLinkKitBundle\Domain\Model\PresentedToken;
use Nowo\JoinLinkKitBundle\Domain\Model\ResourceRef;
use Nowo\JoinLinkKitBundle\Domain\Model\TokenHash;
use Nowo\JoinLinkKitBundle\Domain\Model\TokenHint;
use Nowo\JoinLinkKitBundle\Domain\Port\JoinRateLimiterInterface;
use Nowo\JoinLinkKitBundle\Tests\Fixtures\Application\ScriptedStore;
use Nowo\JoinLinkKitBundle\Tests\Support\TestDatabase;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use stdClass;

use function str_contains;
use function str_repeat;

/**
 * Locate, preview and accept on the real store: idempotency, the use cap, gone links with their reason, the issuer
 * re-check, the host grant in the unit (rollback on refusal) or after the commit (compensation), rate limits and the
 * miss log.
 */
final class JoinTest extends DatabaseTestCase
{
    private const CLIENT = 'aaaaaaaabbbbbbbbccccccccdddddddd';

    #[Test]
    public function locateResolvesWithoutWritingAndCountsMisses(): void
    {
        $operations = $this->operations();
        $link       = $this->issue();
        $client     = new ClientKey(self::CLIENT);
        self::assertTrue($operations->locate(self::presented($link), $client)->equals($link->link->id));
        self::assertSame([JoinRateLimiterInterface::PREVIEW, 'client:' . self::CLIENT], $this->limiter->calls[1]);

        foreach (['jl1_' . str_repeat('z', 43), 'nope', ''] as $token) {
            try {
                $operations->locate(PresentedToken::fromToken($token), $client);
                self::fail('located');
            } catch (JoinLinkNotFoundException) {
            }
        }
        try {
            $operations->locate(PresentedToken::fromToken('nope'));
            self::fail('located');
        } catch (JoinLinkNotFoundException) {
        }
        self::assertSame(4, $this->countCalls(JoinRateLimiterInterface::PREVIEW));
        self::assertSame(3, $this->countCalls(JoinRateLimiterInterface::MISS));
        self::assertStringContainsString('"client":"aaaaaaaa"', $this->logger->dump());
        self::assertFalse(str_contains($this->logger->dump(), self::CLIENT));
        self::assertFalse(str_contains($this->logger->dump(), str_repeat('z', 43)));
        self::assertSame(0, $this->uses($link->link->id->value));
    }

    #[Test]
    public function aHashIndexHitIsReCheckedWithHashEquals(): void
    {
        $link              = $this->issue();
        $store             = new ScriptedStore($this->store);
        $store->findByHash = fn (TokenHash $hash): ?StoredJoinLink => $this->store->findByHash($link->token->hash());
        $operations        = $this->operations(store: $store);
        self::assertTrue($operations->locate(self::presented($link))->equals($link->link->id));
        $this->expectException(JoinLinkNotFoundException::class);
        $operations->locate(PresentedToken::fromToken('jl1_' . str_repeat('q', 43)));
    }

    #[Test]
    public function previewShowsTheHostFieldsAndTheViewerState(): void
    {
        $operations = $this->operations();
        $link       = $this->issue(2);
        $anonymous  = $operations->preview(self::presented($link), null, new ClientKey(self::CLIENT));
        self::assertSame('Saturday ride', $anonymous->preview->title);
        self::assertFalse($anonymous->signedIn);
        self::assertFalse($anonymous->canAccept());
        self::assertNull($anonymous->landingPath);

        $carol = $operations->preview(self::presented($link), self::user('carol'));
        self::assertTrue($carol->canAccept());
        $operations->accept(self::user('carol'), self::presented($link));
        $member = $operations->preview(self::presented($link), self::user('carol'));
        self::assertTrue($member->alreadyMember);
        self::assertSame('/boards/b1', $member->landingPath);
        self::assertFalse($operations->preview(self::presented($link), new stdClass())->alreadyMember);
    }

    #[Test]
    public function previewOfAGoneLinkSaysWhy(): void
    {
        $operations = $this->operations();
        $used       = $this->issue(1);
        $operations->accept(self::user('carol'), self::presented($used));
        self::assertTrue($operations->preview(self::presented($used), self::user('carol'))->alreadyMember, 'the member still sees it');
        $this->assertGone(JoinLinkExhaustedException::class, 'used_up', static fn (): JoinPreviewView => $operations->preview(self::presented($used), self::user('dave')));

        $revoked = $this->issue();
        $operations->revoke(self::user('alice'), $revoked->link->id);
        $this->assertGone(JoinLinkRevokedException::class, 'revoked', static fn (): JoinPreviewView => $operations->preview(self::presented($revoked)));

        $expiring = $operations->issue(self::user('alice'), new IssueRequest(self::boardRef(), expiresIn: new DateInterval('PT5M')));
        $this->clock->sleep(300);
        $this->assertGone(JoinLinkExpiredException::class, 'expired', static fn (): JoinPreviewView => $operations->preview(self::presented($expiring)));

        $open                = $this->issue();
        $this->checker->lost = ['alice'];
        $this->assertGone(JoinLinkRevokedException::class, 'revoked', static fn (): JoinPreviewView => $operations->preview(self::presented($open)));
        self::assertNull($this->store->find($open->link->id)?->revokedAt, 'a preview never writes');

        $this->connection->update('host_board', ['closed' => 1], ['id' => 'b1']);
        $this->expectException(JoinLinkNotFoundException::class);
        $operations->preview(self::presented($open));
    }

    #[Test]
    public function previewAndAcceptOfAnUnknownTypeAreNotFound(): void
    {
        $token = new JoinToken('jl1_' . str_repeat('p', 43));
        $now   = $this->clock->now();
        $this->store->insert(new JoinLinkSnapshot(new JoinLinkId('01936f2a-0000-7000-8000-000000000001'), ResourceRef::of('plan', 'p1'), new GrantRole('participant'), null, $token->hint(), new ActorRef('alice'), $now, $now->modify('+1 day'), null), $token->hash());
        try {
            $this->operations()->preview(PresentedToken::fromToken($token->reveal()));
            self::fail('previewed');
        } catch (JoinLinkNotFoundException) {
        }
        $this->expectException(JoinLinkNotFoundException::class);
        $this->operations()->accept(self::user('carol'), PresentedToken::fromToken($token->reveal()));
    }

    #[Test]
    public function acceptJoinsOnceAndIsIdempotent(): void
    {
        $operations = $this->operations();
        $link       = $this->issue(2);
        $result     = $operations->accept(self::user('carol'), self::presented($link), new ClientKey(self::CLIENT));
        self::assertSame(AcceptOutcome::Joined, $result->outcome);
        self::assertSame('/boards/b1', $result->landingPath);
        self::assertSame(['carol'], $this->members());
        self::assertSame(1, $this->uses($link->link->id->value));

        self::assertSame(AcceptOutcome::AlreadyAccepted, $operations->accept(self::user('carol'), self::presented($link))->outcome);
        self::assertSame(1, $this->uses($link->link->id->value), 'a second accept consumes no use');
        self::assertSame(1, $this->hooks->grants);
        self::assertSame([JoinLinkIssuedEvent::class, JoinLinkAcceptedEvent::class, JoinLinkAcceptedEvent::class], $this->events->classes());
        self::assertSame([JoinLinkAuditRecord::ISSUED, JoinLinkAuditRecord::ACCEPTED, JoinLinkAuditRecord::ACCEPTED], $this->audit->actions());
        self::assertSame(['joined', 'already_accepted'], [$this->audit->records[1]->context['outcome'], $this->audit->records[2]->context['outcome']]);
        self::assertContains([JoinRateLimiterInterface::ACCEPT, 'actor:carol'], $this->limiter->calls);
        self::assertContains([JoinRateLimiterInterface::ACCEPT, 'client:' . self::CLIENT], $this->limiter->calls);

        $this->connection->insert('host_board_member', ['board_id' => 'b1', 'actor' => 'erin', 'role' => 'participant']);
        self::assertSame(AcceptOutcome::AlreadyMember, $operations->accept(self::user('erin'), self::presented($link))->outcome);
        self::assertSame(AcceptOutcome::AlreadyAccepted, $operations->accept(self::user('erin'), self::presented($link))->outcome);
        self::assertSame(1, $this->uses($link->link->id->value), 'a member consumes no use');
        self::assertSame(2, TestDatabase::int($this->connection->fetchOne('SELECT COUNT(*) FROM nowo_join_link_acceptance')));

        self::assertSame(AcceptOutcome::Joined, $operations->accept(self::user('dave'), self::presented($link))->outcome);
        $this->assertGone(JoinLinkExhaustedException::class, 'used_up', static fn (): JoinResult => $operations->accept(self::user('frank'), self::presented($link)));
        self::assertSame(['carol', 'dave', 'erin'], $this->members());
        self::assertSame(JoinLinkRefusedEvent::class, $this->events->classes()[6] ?? null);
    }

    #[Test]
    public function acceptNeedsAnEligibleSignedInUser(): void
    {
        $operations = $this->operations();
        $link       = $this->issue();
        try {
            $operations->accept(null, self::presented($link));
            self::fail('accepted');
        } catch (AuthenticationRequiredException $e) {
            self::assertSame('JOIN_008', $e->errorCode());
        }
        try {
            $operations->accept(new stdClass(), self::presented($link));
            self::fail('accepted');
        } catch (JoinRefusedException $e) {
            self::assertSame(JoinRefusedException::NOT_ELIGIBLE, $e->reason);
        }
        $this->limiter->refuse = [JoinRateLimiterInterface::ACCEPT];
        try {
            $operations->accept(self::user('carol'), self::presented($link));
            self::fail('accepted');
        } catch (JoinRateLimitedException $e) {
            self::assertSame(7, $e->retryAfter);
        }
        self::assertSame([], $this->members());
    }

    #[Test]
    public function acceptOfDeadLinksIsRefusedWithAudit(): void
    {
        $operations = $this->operations();
        $revoked    = $this->issue();
        $operations->revoke(self::user('alice'), $revoked->link->id);
        $this->assertGone(JoinLinkRevokedException::class, 'revoked', static fn (): JoinResult => $operations->accept(self::user('carol'), self::presented($revoked)));
        $refused = $this->audit->records[2];
        self::assertSame(JoinLinkAuditRecord::REFUSED, $refused->action);
        self::assertSame(['JOIN_003', 'revoked'], [$refused->context['code'], $refused->context['reason']]);

        $this->expectException(JoinLinkNotFoundException::class);
        $operations->accept(self::user('carol'), PresentedToken::fromToken('jl1_' . str_repeat('m', 43)), new ClientKey(self::CLIENT));
    }

    #[Test]
    public function acceptOnAClosedResourceIsNotFound(): void
    {
        $link = $this->issue();
        $this->connection->update('host_board', ['closed' => 1], ['id' => 'b1']);
        $this->expectException(JoinLinkNotFoundException::class);
        $this->operations()->accept(self::user('carol'), self::presented($link));
    }

    #[Test]
    public function anIssuerWhoLostTheRightRevokesTheLinkAtAccept(): void
    {
        $operations          = $this->operations();
        $link                = $this->issue();
        $this->checker->lost = ['alice'];
        $this->assertGone(JoinLinkRevokedException::class, 'revoked', static fn (): JoinResult => $operations->accept(self::user('carol'), self::presented($link)));
        $stored = $this->store->find($link->link->id);
        self::assertInstanceOf(JoinLinkSnapshot::class, $stored);
        self::assertSame(RevokeReason::IssuerLostRight, $stored->revokeReason);
        self::assertNull($stored->revokedBy);
        self::assertSame([JoinLinkIssuedEvent::class, JoinLinkRevokedEvent::class, JoinLinkRefusedEvent::class], $this->events->classes());
        self::assertSame([], $this->members());

        $this->assertGone(JoinLinkRevokedException::class, 'revoked', static fn (): JoinResult => $operations->accept(self::user('carol'), self::presented($link)));

        $other = $this->issue(board: 'b2');
        self::assertSame(AcceptOutcome::Joined, $this->operations(new JoinLinkSettings(recheckIssuer: false))->accept(self::user('carol'), self::presented($other))->outcome, 'recheck off');
    }

    #[Test]
    public function forgettingTheIssuerRevokesItsOpenLinks(): void
    {
        // QJA-M1 proof of concept: issue as alice, alice loses the right, forget alice, carol accepts => 410 revoked.
        $operations = $this->operations();
        $link       = $this->issue();
        $other      = $this->issue(board: 'b2');
        $this->connection->update('nowo_join_link', ['expires_at' => '2026-12-01 00:00:00'], ['id' => $other->link->id->value]);
        $this->checker->lost = ['alice'];
        $operations->forgetActor(new ActorRef('alice'));
        self::assertSame([JoinLinkIssuedEvent::class, JoinLinkIssuedEvent::class, JoinLinkRevokedEvent::class], $this->events->classes());
        self::assertSame(JoinLinkAuditRecord::REVOKED, $this->audit->records[2]->action);
        $stored = $this->store->find($link->link->id);
        self::assertInstanceOf(JoinLinkSnapshot::class, $stored);
        self::assertSame(RevokeReason::IssuerLostRight, $stored->revokeReason);
        self::assertNull($stored->revokedBy);
        self::assertNull($stored->issuedBy);
        self::assertNull($this->store->find($other->link->id)?->revokedAt, 'an expired link is left alone');
        $this->assertGone(JoinLinkRevokedException::class, 'revoked', static fn (): JoinResult => $operations->accept(self::user('carol'), self::presented($link)));
        self::assertSame([], $this->members());
    }

    #[Test]
    public function aLinkWithoutAnIssuerFailsClosedWhileTheRecheckIsOn(): void
    {
        $token = new JoinToken('jl1_' . str_repeat('n', 43));
        $now   = $this->clock->now();
        $this->store->insert(new JoinLinkSnapshot(new JoinLinkId('01936f2a-0000-7000-8000-000000000002'), self::boardRef(), new GrantRole('participant'), null, new TokenHint('nnnn'), null, $now, $now->modify('+1 day'), null), $token->hash());
        $this->assertGone(JoinLinkRevokedException::class, 'revoked', fn (): JoinResult => $this->operations()->accept(self::user('carol'), PresentedToken::fromToken($token->reveal())));
        self::assertSame(RevokeReason::IssuerLostRight, $this->store->find(new JoinLinkId('01936f2a-0000-7000-8000-000000000002'))?->revokeReason);

        $open = new JoinToken('jl1_' . str_repeat('o', 43));
        $this->store->insert(new JoinLinkSnapshot(new JoinLinkId('01936f2a-0000-7000-8000-000000000003'), self::boardRef(), new GrantRole('participant'), null, new TokenHint('oooo'), null, $now, $now->modify('+1 day'), null), $open->hash());
        self::assertSame(AcceptOutcome::Joined, $this->operations(new JoinLinkSettings(recheckIssuer: false))->accept(self::user('carol'), PresentedToken::fromToken($open->reveal()))->outcome, 'recheck off');
    }

    #[Test]
    public function aRefusedGrantRollsTheWholeUnitBack(): void
    {
        $this->board('b9', 'Tiny', false, 1);
        $this->checker->owners['alice'][] = 'board:b9';
        $operations                       = $this->operations();
        $link                             = $this->issue(board: 'b9');
        $operations->accept(self::user('carol'), self::presented($link));
        try {
            $operations->accept(self::user('dave'), self::presented($link));
            self::fail('accepted');
        } catch (JoinRefusedException $e) {
            self::assertSame(JoinRefusedException::CAPACITY, $e->reason);
        }
        self::assertSame(1, $this->uses($link->link->id->value));
        self::assertNull($this->store->findAcceptance($link->link->id, new ActorRef('dave')));
        self::assertSame(['carol'], $this->members('b9'));
    }

    #[Test]
    public function aGrantThatFindsAMemberRecordsAlreadyMember(): void
    {
        $operations                      = $this->operations();
        $link                            = $this->issue();
        $this->hooks->forceAlreadyMember = true;
        self::assertSame(AcceptOutcome::AlreadyMember, $operations->accept(self::user('carol'), self::presented($link))->outcome);
        self::assertSame(0, $this->uses($link->link->id->value));
        self::assertSame(AcceptOutcome::AlreadyMember, $this->store->findAcceptance($link->link->id, new ActorRef('carol'))?->outcome);
    }

    #[Test]
    public function aLinkDeletedDuringTheAcceptIsNotFound(): void
    {
        $link        = $this->issue();
        $store       = new ScriptedStore($this->store);
        $store->lock = static fn (): mixed => null;
        $this->expectException(JoinLinkNotFoundException::class);
        $this->operations(store: $store)->accept(self::user('carol'), self::presented($link));
    }

    #[Test]
    public function aLinkExpiredBetweenReadAndLockIsGone(): void
    {
        $link        = $this->issue();
        $store       = new ScriptedStore($this->store);
        $store->lock = function (JoinLinkId $id): mixed {
            $this->store->revoke($id, null, RevokeReason::Manual, $this->clock->now());

            return $this->store->lock($id);
        };
        $this->assertGone(JoinLinkRevokedException::class, 'revoked', fn (): JoinResult => $this->operations(store: $store)->accept(self::user('carol'), self::presented($link)));
        self::assertSame(0, $this->uses($link->link->id->value));
    }

    #[Test]
    public function afterCommitGrantsOutsideTheUnitAndSettles(): void
    {
        $operations               = $this->operations(new JoinLinkSettings(grantMode: GrantMode::AfterCommit));
        $link                     = $this->issue(5);
        $id                       = $link->link->id;
        $inside                   = null;
        $this->hooks->beforeGrant = function () use (&$inside): void {
            $inside = $this->connection->isTransactionActive();
        };
        self::assertSame(AcceptOutcome::Joined, $operations->accept(self::user('carol'), self::presented($link))->outcome);
        self::assertFalse($inside);
        self::assertSame(['carol'], $this->members());
        self::assertSame(AcceptanceState::Joined, $this->store->findAcceptance($id, new ActorRef('carol'))?->state);

        self::assertSame(AcceptOutcome::AlreadyAccepted, $operations->accept(self::user('carol'), self::presented($link))->outcome);
        self::assertSame(1, $this->hooks->grants, 'a member replaying the accept is not granted again');

        // A lost grant (the process died after the claim): the acceptance stays pending and a replay grants it.
        $this->hooks->beforeGrant = static function (): never {
            throw new RuntimeException('lost');
        };
        try {
            $operations->accept(self::user('dave'), self::presented($link));
            self::fail('granted');
        } catch (RuntimeException) {
        }
        self::assertSame(AcceptanceState::PendingGrant, $this->store->findAcceptance($id, new ActorRef('dave'))?->state);
        self::assertSame(2, $this->uses($id->value));
        $this->hooks->beforeGrant = null;
        self::assertSame(AcceptOutcome::Joined, $operations->accept(self::user('dave'), self::presented($link))->outcome);
        self::assertSame(AcceptanceState::Joined, $this->store->findAcceptance($id, new ActorRef('dave'))?->state);
        self::assertSame(2, $this->uses($id->value), 'the replay holds the use counted at the claim');
        self::assertSame(['carol', 'dave'], $this->members());

        // A pending acceptance whose grant did reach the host: the replay only settles it.
        $this->hooks->beforeGrant = function (): never {
            $this->connection->insert('host_board_member', ['board_id' => 'b1', 'actor' => 'frank', 'role' => 'participant']);

            throw new RuntimeException('lost after the grant');
        };
        try {
            $operations->accept(self::user('frank'), self::presented($link));
            self::fail('granted');
        } catch (RuntimeException) {
        }
        $this->hooks->beforeGrant = null;
        $grants                   = $this->hooks->grants;
        self::assertSame(AcceptOutcome::AlreadyAccepted, $operations->accept(self::user('frank'), self::presented($link))->outcome);
        self::assertSame($grants, $this->hooks->grants);
        self::assertSame(AcceptanceState::Joined, $this->store->findAcceptance($id, new ActorRef('frank'))?->state);
        self::assertSame(3, $this->uses($id->value));

        $this->hooks->refuse = JoinRefusedException::BLOCKED;
        try {
            $operations->accept(self::user('erin'), self::presented($link));
            self::fail('accepted');
        } catch (JoinRefusedException) {
        }
        self::assertSame(3, $this->uses($id->value), 'the use was given back');
        self::assertNull($this->store->findAcceptance($id, new ActorRef('erin')));

        $this->hooks->refuse             = null;
        $this->hooks->forceAlreadyMember = true;
        self::assertSame(AcceptOutcome::AlreadyMember, $operations->accept(self::user('gina'), self::presented($link))->outcome);
        self::assertSame(3, $this->uses($id->value));
        $gina = $this->store->findAcceptance($id, new ActorRef('gina'));
        self::assertInstanceOf(AcceptanceRecord::class, $gina);
        self::assertSame(AcceptOutcome::AlreadyMember, $gina->outcome);
        self::assertSame(AcceptanceState::Joined, $gina->state);
    }

    #[Test]
    public function aRemovedMemberIsRefusedInBothGrantModes(): void
    {
        foreach ([GrantMode::InTransaction, GrantMode::AfterCommit] as $mode) {
            $this->connection->delete('host_board_member', ['actor' => 'carol']);
            $operations = $this->operations(new JoinLinkSettings(grantMode: $mode));
            $link       = $this->issue(5, operations: $operations);
            self::assertSame(AcceptOutcome::Joined, $operations->accept(self::user('carol'), self::presented($link))->outcome);
            $this->connection->delete('host_board_member', ['actor' => 'carol']);
            $grants = $this->hooks->grants;
            try {
                $operations->accept(self::user('carol'), self::presented($link));
                self::fail('accepted');
            } catch (JoinRefusedException $e) {
                self::assertSame(JoinRefusedException::REMOVED, $e->reason, $mode->value);
            }
            self::assertSame($grants, $this->hooks->grants, 'no grant for a removed member');
            self::assertSame(1, $this->uses($link->link->id->value));
            self::assertSame([], $this->members());
        }
    }

    #[Test]
    public function aFormerMemberWhoLeftJoinsAfreshInBothGrantModes(): void
    {
        foreach ([GrantMode::InTransaction, GrantMode::AfterCommit] as $mode) {
            $this->connection->delete('host_board_member', ['actor' => 'erin']);
            $operations = $this->operations(new JoinLinkSettings(grantMode: $mode));
            $link       = $this->issue(5, operations: $operations);
            $id         = $link->link->id;
            $this->connection->insert('host_board_member', ['board_id' => 'b1', 'actor' => 'erin', 'role' => 'participant']);
            self::assertSame(AcceptOutcome::AlreadyMember, $operations->accept(self::user('erin'), self::presented($link))->outcome);
            self::assertSame(0, $this->uses($id->value));

            // Erin leaves; the link never admitted her, so it may let her in now (a use, a grant).
            $this->connection->delete('host_board_member', ['actor' => 'erin']);
            self::assertSame(AcceptOutcome::Joined, $operations->accept(self::user('erin'), self::presented($link))->outcome, $mode->value);
            self::assertSame(1, $this->uses($id->value));
            self::assertSame(['erin'], $this->members());
            $erin = $this->store->findAcceptance($id, new ActorRef('erin'));
            self::assertInstanceOf(AcceptanceRecord::class, $erin);
            self::assertSame(AcceptOutcome::Joined, $erin->outcome);
            self::assertSame(AcceptanceState::Joined, $erin->state);

            // Removed again: now this link admitted her, so it refuses.
            $this->connection->delete('host_board_member', ['actor' => 'erin']);
            try {
                $operations->accept(self::user('erin'), self::presented($link));
                self::fail('accepted');
            } catch (JoinRefusedException $e) {
                self::assertSame(JoinRefusedException::REMOVED, $e->reason);
            }
            self::assertSame(1, $this->uses($id->value));
        }
    }

    #[Test]
    public function aFormerMemberWhoLeftStillMeetsTheCap(): void
    {
        $operations = $this->operations();
        $link       = $this->issue(1);
        $this->connection->insert('host_board_member', ['board_id' => 'b1', 'actor' => 'erin', 'role' => 'participant']);
        self::assertSame(AcceptOutcome::AlreadyMember, $operations->accept(self::user('erin'), self::presented($link))->outcome);
        self::assertSame(AcceptOutcome::Joined, $operations->accept(self::user('carol'), self::presented($link))->outcome);
        $this->connection->delete('host_board_member', ['actor' => 'erin']);
        $this->assertGone(JoinLinkExhaustedException::class, 'used_up', static fn (): JoinResult => $operations->accept(self::user('erin'), self::presented($link)));
        self::assertSame(AcceptOutcome::AlreadyMember, $this->store->findAcceptance($link->link->id, new ActorRef('erin'))?->outcome);

        $other = $this->issue(5);
        $this->connection->insert('host_board_member', ['board_id' => 'b1', 'actor' => 'erin', 'role' => 'participant']);
        $operations->accept(self::user('erin'), self::presented($other));
        $this->connection->delete('host_board_member', ['actor' => 'erin']);
        $store                    = new ScriptedStore($this->store);
        $store->reclaimAcceptance = static fn (): bool => false;
        self::assertSame(AcceptOutcome::AlreadyAccepted, $this->operations(store: $store)->accept(self::user('erin'), self::presented($other))->outcome, 'reclaimed by another unit in between');
        self::assertSame(0, $this->uses($other->link->id->value));
    }

    #[Test]
    public function aPendingAcceptanceKeepsItsUseUnderTheCap(): void
    {
        $afterCommit              = $this->operations(new JoinLinkSettings(grantMode: GrantMode::AfterCommit));
        $link                     = $this->issue(1, operations: $afterCommit);
        $this->hooks->beforeGrant = static function (): never {
            throw new RuntimeException('lost');
        };
        try {
            $afterCommit->accept(self::user('carol'), self::presented($link));
            self::fail('granted');
        } catch (RuntimeException) {
        }
        $this->hooks->beforeGrant = null;
        $this->assertGone(JoinLinkExhaustedException::class, 'used_up', fn (): JoinResult => $this->operations()->accept(self::user('dave'), self::presented($link)));
        self::assertSame(AcceptOutcome::Joined, $this->operations()->accept(self::user('carol'), self::presented($link))->outcome, 'a pending acceptance left by after_commit is granted inside the unit');
        self::assertSame(AcceptanceState::Joined, $this->store->findAcceptance($link->link->id, new ActorRef('carol'))?->state);
        self::assertSame(1, $this->uses($link->link->id->value));
        self::assertSame(['carol'], $this->members());
    }

    #[Test]
    public function aSettledRowIsNeverSettledTwice(): void
    {
        $operations               = $this->operations(new JoinLinkSettings(grantMode: GrantMode::AfterCommit));
        $link                     = $this->issue(5);
        $id                       = $link->link->id;
        $this->hooks->beforeGrant = function () use ($id): void {
            // A concurrent replay settled the row first.
            $this->store->settleAcceptance($id, new ActorRef('carol'), AcceptOutcome::Joined);
        };
        $this->hooks->forceAlreadyMember = true;
        self::assertSame(AcceptOutcome::AlreadyAccepted, $operations->accept(self::user('carol'), self::presented($link))->outcome);
        self::assertSame(1, $this->uses($id->value), 'the use is not given back twice');

        $this->hooks->forceAlreadyMember = false;
        $this->hooks->refuse             = JoinRefusedException::BLOCKED;
        $this->hooks->beforeGrant        = function () use ($id): void {
            $this->store->removePendingAcceptance($id, new ActorRef('dave'));
        };
        try {
            $operations->accept(self::user('dave'), self::presented($link));
            self::fail('accepted');
        } catch (JoinRefusedException) {
        }
        self::assertSame(2, $this->uses($id->value), 'nothing given back for a row another unit removed');
    }

    #[Test]
    public function anAcceptanceRecordedInBetweenIsNeitherCountedNorGranted(): void
    {
        $link                 = $this->issue(5);
        $store                = new ScriptedStore($this->store);
        $store->addAcceptance = static fn (): bool => false;
        $operations           = $this->operations(store: $store);
        self::assertSame(AcceptOutcome::AlreadyAccepted, $operations->accept(self::user('carol'), self::presented($link))->outcome);
        self::assertSame(0, $this->uses($link->link->id->value));
        self::assertSame(0, $this->hooks->grants);
        $this->connection->insert('host_board_member', ['board_id' => 'b1', 'actor' => 'erin', 'role' => 'participant']);
        self::assertSame(AcceptOutcome::AlreadyAccepted, $operations->accept(self::user('erin'), self::presented($link))->outcome);
    }

    #[Test]
    public function aStoredLinkWithAWrongHashIsIgnored(): void
    {
        $token = new JoinToken('jl1_' . str_repeat('w', 43));
        $now   = $this->clock->now();
        $this->store->insert(new JoinLinkSnapshot(new JoinLinkId('01936f2a-0000-7000-8000-000000000001'), self::boardRef(), new GrantRole('participant'), null, new TokenHint('wwww'), new ActorRef('alice'), $now, $now->modify('+1 day'), null), $token->hash());
        self::assertTrue($this->operations()->locate(PresentedToken::fromToken($token->reveal()))->equals(new JoinLinkId('01936f2a-0000-7000-8000-000000000001')));
        self::assertEquals(new DateTimeImmutable('2026-12-14 10:00:00', new DateTimeZone('UTC')), $this->store->find(new JoinLinkId('01936f2a-0000-7000-8000-000000000001'))?->expiresAt);
    }

    /**
     * Asserts that the call throws the gone exception with its reason.
     *
     * @param class-string<JoinLinkGoneException> $class
     * @param callable(): mixed $call
     */
    private function assertGone(string $class, string $reason, callable $call): void
    {
        try {
            $call();
            self::fail('not gone');
        } catch (JoinLinkGoneException $e) {
            self::assertInstanceOf($class, $e);
            self::assertSame($reason, $e->reason());
        }
    }

    private function countCalls(string $limiter): int
    {
        $count = 0;
        foreach ($this->limiter->calls as [$name]) {
            $count += $name === $limiter ? 1 : 0;
        }

        return $count;
    }
}
