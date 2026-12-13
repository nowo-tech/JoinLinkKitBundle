<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Tests\Integration\Database;

use DateInterval;
use DateTimeImmutable;
use DateTimeZone;
use Nowo\JoinLinkKitBundle\Application\JoinLinkSettings;
use Nowo\JoinLinkKitBundle\Application\ResourceTypeSettings;
use Nowo\JoinLinkKitBundle\Domain\Audit\JoinLinkAuditRecord;
use Nowo\JoinLinkKitBundle\Domain\Event\JoinLinkIssuedEvent;
use Nowo\JoinLinkKitBundle\Domain\Event\JoinLinkRevokedEvent;
use Nowo\JoinLinkKitBundle\Domain\Event\JoinLinkRotatedEvent;
use Nowo\JoinLinkKitBundle\Domain\Exception\AccessDeniedException;
use Nowo\JoinLinkKitBundle\Domain\Exception\InvalidIssueRequestException;
use Nowo\JoinLinkKitBundle\Domain\Exception\JoinLinkNotFoundException;
use Nowo\JoinLinkKitBundle\Domain\Exception\JoinLinkRevokedException;
use Nowo\JoinLinkKitBundle\Domain\Exception\JoinRateLimitedException;
use Nowo\JoinLinkKitBundle\Domain\Exception\JoinRefusedException;
use Nowo\JoinLinkKitBundle\Domain\Exception\TooManyOpenLinksException;
use Nowo\JoinLinkKitBundle\Domain\Link\IssuedJoinLink;
use Nowo\JoinLinkKitBundle\Domain\Link\IssueRequest;
use Nowo\JoinLinkKitBundle\Domain\Link\JoinLinkSnapshot;
use Nowo\JoinLinkKitBundle\Domain\Link\JoinLinkStatus;
use Nowo\JoinLinkKitBundle\Domain\Link\RevokeReason;
use Nowo\JoinLinkKitBundle\Domain\Model\ActorRef;
use Nowo\JoinLinkKitBundle\Domain\Model\GrantRole;
use Nowo\JoinLinkKitBundle\Domain\Model\JoinLinkId;
use Nowo\JoinLinkKitBundle\Domain\Model\JoinToken;
use Nowo\JoinLinkKitBundle\Domain\Model\LinkLabel;
use Nowo\JoinLinkKitBundle\Domain\Model\ResourceRef;
use Nowo\JoinLinkKitBundle\Domain\Model\TokenHint;
use Nowo\JoinLinkKitBundle\Domain\Port\JoinRateLimiterInterface;
use Nowo\JoinLinkKitBundle\Domain\Port\JoinUrlGeneratorInterface;
use Nowo\JoinLinkKitBundle\Infrastructure\Symfony\Event\JoinLinkAccessCheckEvent;
use Nowo\JoinLinkKitBundle\Infrastructure\Symfony\Event\JoinLinkEvents;
use Nowo\JoinLinkKitBundle\Tests\Fixtures\Application\ScriptedStore;
use Nowo\JoinLinkKitBundle\Tests\Support\TestDatabase;
use PHPUnit\Framework\Attributes\Test;
use stdClass;
use Throwable;

use function str_contains;
use function str_repeat;

/**
 * Issue, rotate, revoke, list and browse on the real store: access (deny by default, IDOR), validation, the active-link
 * cap, events and audit after the commit, the token shown once and never stored.
 */
final class IssueAndManageTest extends DatabaseTestCase
{
    #[Test]
    public function issueStoresTheHashOnlyAndReportsAfterCommit(): void
    {
        $urls = new class implements JoinUrlGeneratorInterface {
            public function url(JoinToken $token): string
            {
                return 'https://example.test/j/' . $token->reveal();
            }
        };
        $issued = $this->operations(urls: $urls)->issue(self::user('alice'), new IssueRequest(self::boardRef(), label: new LinkLabel('Team chat')));

        self::assertMatchesRegularExpression(JoinToken::PATTERN, $issued->token->reveal());
        self::assertSame('https://example.test/j/' . $issued->token->reveal(), $issued->url);
        self::assertSame('participant', $issued->link->role->value);
        self::assertSame('alice', $issued->link->issuedBy?->value);
        self::assertEquals(new DateTimeImmutable('2026-12-20 10:00:00', new DateTimeZone('UTC')), $issued->link->expiresAt);
        $row = $this->connection->fetchAssociative('SELECT * FROM nowo_join_link');
        self::assertIsArray($row);
        self::assertSame($issued->token->hash()->hex, $row['token_hash']);
        self::assertFalse(str_contains((string) json_encode($row), $issued->token->reveal()), 'the token is never stored');
        self::assertSame([JoinLinkIssuedEvent::class], $this->events->classes());
        self::assertSame([JoinLinkAuditRecord::ISSUED], $this->audit->actions());
        self::assertSame('Team chat', $this->audit->records[0]->context['label']);
        self::assertSame([[JoinRateLimiterInterface::ISSUE, 'actor:alice']], $this->limiter->calls);
        self::assertFalse(str_contains($this->logger->dump() . json_encode($this->audit->records[0]->toArray()), $issued->token->reveal()));
    }

    #[Test]
    public function issueIsDeniedByDefault(): void
    {
        foreach ([self::user('bob'), self::user('alice')] as $i => $user) {
            try {
                $this->operations()->issue($user, new IssueRequest(self::boardRef($i === 0 ? 'b1' : 'b9')));
                self::fail('issued');
            } catch (AccessDeniedException $e) {
                self::assertSame('ACCESS_001', $e->errorCode());
            }
        }
        $this->symfonyEvents->addListener(JoinLinkEvents::ACCESS_CHECK, static function (JoinLinkAccessCheckEvent $event): void {
            $event->grant();
        });
        $this->expectException(AccessDeniedException::class);
        $this->operations()->issue(new stdClass(), new IssueRequest(self::boardRef()));
    }

    #[Test]
    public function issueValidatesTheRequest(): void
    {
        $this->checker->owners['alice'][] = 'plan:p1';
        $this->board('b3', 'Closed', true);
        $this->checker->owners['alice'][] = 'board:b3';
        $operations                       = $this->operations(new JoinLinkSettings(['board' => new ResourceTypeSettings(new GrantRole('participant'), maxUsesLimit: 5)]));
        $cases                            = [
            [new IssueRequest(ResourceRef::of('plan', 'p1')), InvalidIssueRequestException::class],
            [new IssueRequest(self::boardRef('b3')), JoinLinkNotFoundException::class],
            [new IssueRequest(self::boardRef(), new GrantRole('owner')), JoinRefusedException::class],
            [new IssueRequest(self::boardRef(), expiresIn: new DateInterval('PT4M')), InvalidIssueRequestException::class],
            [new IssueRequest(self::boardRef(), expiresIn: new DateInterval('P91D')), InvalidIssueRequestException::class],
            [new IssueRequest(self::boardRef(), maxUses: 0), InvalidIssueRequestException::class],
            [new IssueRequest(self::boardRef(), maxUses: 6), InvalidIssueRequestException::class],
        ];
        foreach ($cases as [$request, $class]) {
            try {
                $operations->issue(self::user('alice'), $request);
                self::fail('issued');
            } catch (Throwable $e) {
                self::assertInstanceOf($class, $e);
            }
        }
        self::assertSame(0, TestDatabase::int($this->connection->fetchOne('SELECT COUNT(*) FROM nowo_join_link')));
        $ok = $operations->issue(self::user('alice'), new IssueRequest(self::boardRef(), new GrantRole('editor'), new DateInterval('PT5M'), 5));
        self::assertSame(5, $ok->link->maxUses);
        self::assertSame(300, $ok->link->expiresAt->getTimestamp() - $ok->link->issuedAt->getTimestamp());
    }

    #[Test]
    public function issueIsRateLimited(): void
    {
        $this->limiter->refuse = [JoinRateLimiterInterface::ISSUE];
        $this->expectException(JoinRateLimitedException::class);
        $this->issue();
    }

    #[Test]
    public function theActiveLinkCapCountsOpenLinksOnly(): void
    {
        $operations = $this->operations(new JoinLinkSettings(maxActivePerResource: 2));
        $first      = $this->issue(operations: $operations);
        $this->issue(operations: $operations);
        try {
            $this->issue(operations: $operations);
            self::fail('cap not enforced');
        } catch (TooManyOpenLinksException $e) {
            self::assertSame('JOIN_007', $e->errorCode());
        }
        $this->issue(board: 'b2', operations: $operations);
        $operations->revoke(self::user('alice'), $first->link->id);
        $this->issue(operations: $operations);
        self::assertSame(2, $this->store->countOpen(self::boardRef(), $this->clock->now()));
    }

    #[Test]
    public function rotateRevokesTheOldLinkAndKeepsItsSettings(): void
    {
        $operations = $this->operations();
        $old        = $operations->issue(self::user('alice'), new IssueRequest(self::boardRef(), new GrantRole('editor'), new DateInterval('P2D'), 3, new LinkLabel('Door')));
        $this->clock->sleep(60);
        $new = $operations->rotate(self::user('alice'), $old->link->id, self::boardRef());

        self::assertNotSame($old->token->reveal(), $new->token->reveal());
        self::assertSame('editor', $new->link->role->value);
        self::assertSame('Door', $new->link->label?->value);
        self::assertSame(3, $new->link->maxUses);
        self::assertSame(172800, $new->link->expiresAt->getTimestamp() - $new->link->issuedAt->getTimestamp());
        self::assertTrue($new->link->rotatedFrom?->equals($old->link->id));
        $stored = $this->store->find($old->link->id);
        self::assertInstanceOf(JoinLinkSnapshot::class, $stored);
        self::assertSame(RevokeReason::Rotated, $stored->revokeReason);
        self::assertSame([JoinLinkIssuedEvent::class, JoinLinkRotatedEvent::class], $this->events->classes());
        self::assertSame($old->link->id->value, $this->audit->records[1]->context['previous']);

        $short = $operations->rotate(self::user('alice'), $new->link->id, null, new DateInterval('PT10M'));
        self::assertSame(600, $short->link->expiresAt->getTimestamp() - $short->link->issuedAt->getTimestamp());
        $this->expectException(InvalidIssueRequestException::class);
        $operations->rotate(self::user('alice'), $short->link->id, null, new DateInterval('PT1M'));
    }

    #[Test]
    public function rotateClampsAnOldLifetimeToTheTypeBounds(): void
    {
        $id = new JoinLinkId('01936f2a-0000-7000-8000-000000000001');
        $this->store->insert(new JoinLinkSnapshot($id, self::boardRef(), new GrantRole('participant'), null, new TokenHint('AbCd'), new ActorRef('alice'), new DateTimeImmutable('2026-01-01'), new DateTimeImmutable('2026-12-31'), null), (new JoinToken('jl1_' . str_repeat('a', 43)))->hash());
        $new = $this->operations()->rotate(self::user('alice'), $id);
        self::assertSame(7776000, $new->link->expiresAt->getTimestamp() - $new->link->issuedAt->getTimestamp());
    }

    #[Test]
    public function rotateRefusesForeignOrGoneLinks(): void
    {
        $operations = $this->operations();
        $link       = $this->issue();
        $cases      = [
            static fn (): IssuedJoinLink => $operations->rotate(self::user('alice'), new JoinLinkId('01936f2a-0000-7000-8000-000000000999')),
            static fn (): IssuedJoinLink => $operations->rotate(self::user('alice'), $link->link->id, self::boardRef('b2')),
        ];
        foreach ($cases as $case) {
            try {
                $case();
                self::fail('rotated');
            } catch (JoinLinkNotFoundException) {
            }
        }
        try {
            $operations->rotate(self::user('bob'), $link->link->id);
            self::fail('rotated');
        } catch (AccessDeniedException) {
        }
        $this->connection->update('host_board', ['closed' => 1], ['id' => 'b1']);
        try {
            $operations->rotate(self::user('alice'), $link->link->id);
            self::fail('rotated');
        } catch (JoinLinkNotFoundException) {
        }
        $this->connection->update('host_board', ['closed' => 0], ['id' => 'b1']);
        $this->limiter->refuse = [JoinRateLimiterInterface::ISSUE];
        try {
            $operations->rotate(self::user('alice'), $link->link->id);
            self::fail('rotated');
        } catch (JoinRateLimitedException) {
        }
        self::assertSame(1, $this->store->countOpen(self::boardRef(), $this->clock->now()), 'nothing rotated');
    }

    #[Test]
    public function rotateRefusesUnknownTypesAndRolesTheProviderNoLongerAllows(): void
    {
        $this->checker->owners['alice'][] = 'plan:p1';
        $plan                             = new JoinLinkId('01936f2a-0000-7000-8000-000000000001');
        $owner                            = new JoinLinkId('01936f2a-0000-7000-8000-000000000002');
        $now                              = $this->clock->now();
        $this->store->insert(new JoinLinkSnapshot($plan, ResourceRef::of('plan', 'p1'), new GrantRole('participant'), null, new TokenHint('AbCd'), new ActorRef('alice'), $now, $now->modify('+1 day'), null), (new JoinToken('jl1_' . str_repeat('a', 43)))->hash());
        $this->store->insert(new JoinLinkSnapshot($owner, self::boardRef(), new GrantRole('owner'), null, new TokenHint('AbCd'), new ActorRef('alice'), $now, $now->modify('+1 day'), null), (new JoinToken('jl1_' . str_repeat('b', 43)))->hash());
        try {
            $this->operations()->rotate(self::user('alice'), $plan);
            self::fail('rotated');
        } catch (JoinLinkNotFoundException) {
        }
        $this->expectException(JoinRefusedException::class);
        $this->operations()->rotate(self::user('alice'), $owner);
    }

    #[Test]
    public function rotateLosesAgainstAConcurrentRevokeOrDelete(): void
    {
        $link        = $this->issue();
        $store       = new ScriptedStore($this->store);
        $store->lock = function (JoinLinkId $id) use ($link): mixed {
            $this->store->revoke($link->link->id, null, RevokeReason::Manual, $this->clock->now());

            return $this->store->lock($id);
        };
        try {
            $this->operations(store: $store)->rotate(self::user('alice'), $link->link->id);
            self::fail('rotated');
        } catch (JoinLinkRevokedException) {
        }
        $other       = $this->issue();
        $store->lock = static fn (): mixed => null;
        $this->expectException(JoinLinkNotFoundException::class);
        $this->operations(store: $store)->rotate(self::user('alice'), $other->link->id);
    }

    #[Test]
    public function rotateRespectsTheCap(): void
    {
        $operations = $this->operations(new JoinLinkSettings(maxActivePerResource: 1));
        $expiring   = $operations->issue(self::user('alice'), new IssueRequest(self::boardRef(), expiresIn: new DateInterval('PT5M')));
        $rotated    = $operations->rotate(self::user('alice'), $expiring->link->id);
        self::assertSame(JoinLinkStatus::Active, $rotated->link->status($this->clock->now()));

        $id  = new JoinLinkId('01936f2a-0000-7000-8000-000000000001');
        $now = $this->clock->now();
        $this->store->insert(new JoinLinkSnapshot($id, self::boardRef(), new GrantRole('participant'), null, new TokenHint('AbCd'), new ActorRef('alice'), $now->modify('-1 hour'), $now->modify('-1 minute'), null), (new JoinToken('jl1_' . str_repeat('c', 43)))->hash());
        $this->expectException(TooManyOpenLinksException::class);
        $operations->rotate(self::user('alice'), $id);
    }

    #[Test]
    public function revokeIsImmediateAndIdempotent(): void
    {
        $operations = $this->operations();
        $link       = $this->issue();
        $operations->revoke(self::user('alice'), $link->link->id, self::boardRef());
        $operations->revoke(self::user('alice'), $link->link->id);
        self::assertSame([JoinLinkIssuedEvent::class, JoinLinkRevokedEvent::class], $this->events->classes());
        $stored = $this->store->find($link->link->id);
        self::assertInstanceOf(JoinLinkSnapshot::class, $stored);
        self::assertSame('alice', $stored->revokedBy?->value);
        self::assertSame(JoinLinkStatus::Revoked, $stored->status($this->clock->now()));
        $this->expectException(AccessDeniedException::class);
        $operations->revoke(self::user('bob'), $link->link->id);
    }

    #[Test]
    public function listPagesByStatusAndBrowseSkipsAccess(): void
    {
        $operations = $this->operations(new JoinLinkSettings(listPageSize: 2));
        $a          = $this->issue();
        $b          = $this->issue(1);
        $c          = $this->issue();
        $this->issue(board: 'b2');
        $operations->revoke(self::user('alice'), $c->link->id);
        $operations->accept(self::user('carol'), self::presented($b));
        $this->clock->sleep(1);
        $expired = $operations->issue(self::user('alice'), new IssueRequest(self::boardRef(), expiresIn: new DateInterval('PT5M')));
        $this->clock->sleep(600);

        $page = $operations->list(self::user('alice'), self::boardRef());
        self::assertCount(2, $page->items);
        self::assertNotNull($page->next);
        $rest = $operations->list(self::user('alice'), self::boardRef(), null, $page->next);
        self::assertCount(2, $rest->items);
        self::assertNull($rest->next);
        foreach ([[JoinLinkStatus::Active, $a], [JoinLinkStatus::Exhausted, $b], [JoinLinkStatus::Revoked, $c], [JoinLinkStatus::Expired, $expired]] as [$status, $link]) {
            $items = $operations->browse(self::boardRef(), $status)->items;
            self::assertCount(1, $items, $status->value);
            self::assertTrue($items[0]->id->equals($link->link->id));
        }
        $this->expectException(AccessDeniedException::class);
        $operations->list(self::user('bob'), self::boardRef());
    }
}
