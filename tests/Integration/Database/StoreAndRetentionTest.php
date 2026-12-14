<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Tests\Integration\Database;

use DateInterval;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use Nowo\JoinLinkKitBundle\Application\JoinLinkSettings;
use Nowo\JoinLinkKitBundle\Bridge\Scheduler\PurgeJoinLinksHandler;
use Nowo\JoinLinkKitBundle\Domain\Audit\JoinLinkAuditRecord;
use Nowo\JoinLinkKitBundle\Domain\Event\JoinLinksPurgedEvent;
use Nowo\JoinLinkKitBundle\Domain\Link\AcceptanceRecord;
use Nowo\JoinLinkKitBundle\Domain\Link\AcceptOutcome;
use Nowo\JoinLinkKitBundle\Domain\Link\IssueRequest;
use Nowo\JoinLinkKitBundle\Domain\Link\JoinLinkSnapshot;
use Nowo\JoinLinkKitBundle\Domain\Model\ActorRef;
use Nowo\JoinLinkKitBundle\Domain\Model\JoinLinkId;
use Nowo\JoinLinkKitBundle\Domain\Model\TokenHash;
use Nowo\JoinLinkKitBundle\Infrastructure\Dbal\DbalSql;
use Nowo\JoinLinkKitBundle\Tests\Fixtures\Application\RecordingLogger;
use Nowo\JoinLinkKitBundle\Tests\Fixtures\Application\ScriptedStore;
use Nowo\JoinLinkKitBundle\Tests\Support\TestDatabase;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;

use function count;
use function hash;
use function sprintf;

/**
 * The DBAL store on its own (rows that no longer pass the value objects are skipped, identifiers compare exactly), the
 * purge in batches, GDPR forget / export, and the schema (prefix, unique token hash, exact identifier collation).
 */
final class StoreAndRetentionTest extends DatabaseTestCase
{
    #[Test]
    public function theScheduledPurgeRethrowsAFailureAndLogsNoSuccess(): void
    {
        // REQ-MSG-001 failure path: the handler lets the failure reach the worker (logged there, no failure transport:
        // the purge is idempotent and the next tick picks up what is left); nothing was deleted, nothing reported.
        $this->issue();
        $store              = new ScriptedStore($this->store);
        $store->purgeClosed = static function (): never {
            throw new RuntimeException('database gone');
        };
        $logger  = new RecordingLogger();
        $handler = new PurgeJoinLinksHandler($this->operations(store: $store), $logger);
        try {
            $handler();
            self::fail('no failure');
        } catch (RuntimeException $e) {
            self::assertSame('database gone', $e->getMessage());
        }
        self::assertSame([], $logger->records);
        self::assertSame(1, TestDatabase::int($this->connection->fetchOne('SELECT COUNT(*) FROM nowo_join_link')));

        $store->purgeClosed = null;
        $handler();
        self::assertSame([['info', 'Join links purged.', ['links' => 0]]], $logger->records);
    }

    #[Test]
    public function rowsThatFailTheValueObjectsAreSkipped(): void
    {
        $now = $this->clock->now();
        $this->insertRow(1, ['token_hint' => 'xx']);
        // Only SQLite stores an unreadable timestamp; the servers refuse it at insert.
        $this->insertRow(2, $this->connection->getDatabasePlatform() instanceof SQLitePlatform ? ['issued_at' => 'garbage'] : ['token_hint' => 'yy']);
        $this->insertRow(3, ['label' => '', 'revoke_reason' => 'nonsense', 'max_uses' => null]);
        self::assertNull($this->store->find(self::id(1)));
        self::assertNull($this->store->find(self::id(2)));
        $three = $this->store->find(self::id(3));
        self::assertInstanceOf(JoinLinkSnapshot::class, $three);
        self::assertNull($three->label);
        self::assertNull($three->revokeReason);
        self::assertCount(1, $this->store->page(self::boardRef(), null, null, 10, $now)->items);
        self::assertNull($this->store->findByHash(new TokenHash(hash('sha256', 'none'))));
        self::assertNull($this->store->lock(self::id(9)));

        $this->connection->insert('nowo_join_link_acceptance', ['id' => 'a1', 'link_id' => self::id(3)->value, 'joiner_ref' => 'carol', 'outcome' => 'bogus', 'accepted_at' => '2026-12-13 10:00:00']);
        $this->connection->insert('nowo_join_link_acceptance', ['id' => 'a2', 'link_id' => self::id(3)->value, 'joiner_ref' => "bad\u{200B}ref", 'outcome' => 'joined', 'accepted_at' => '2026-12-13 10:00:00']);
        self::assertNull($this->store->findAcceptance(self::id(3), new ActorRef('carol')));
        $this->insertRow(4, ['id' => 'NOT-A-UUID']);
        $this->connection->insert('nowo_join_link_acceptance', ['id' => 'a3', 'link_id' => 'NOT-A-UUID', 'joiner_ref' => 'carol', 'outcome' => 'joined', 'accepted_at' => '2026-12-13 10:00:00']);
        self::assertSame([], $this->store->exportActor(new ActorRef('carol'))->acceptances);
    }

    #[Test]
    public function identifiersCompareExactly(): void
    {
        $this->insertRow(1, ['resource_id' => 'B1']);
        $this->insertRow(2, ['resource_id' => 'b1 ']);
        $this->insertRow(3);
        $now = $this->clock->now();
        self::assertSame(1, $this->store->countOpen(self::boardRef(), $now));
        self::assertCount(1, $this->store->page(self::boardRef(), null, null, 10, $now)->items);
        self::assertSame(1, $this->store->purgeResource(self::boardRef(), 500));
        self::assertNotNull($this->store->find(self::id(1)));
        self::assertSame(1, TestDatabase::int($this->connection->fetchOne('SELECT COUNT(*) FROM nowo_join_link WHERE id = ?', [self::id(2)->value])), 'a trailing space is another resource');
        self::assertTrue($this->store->addAcceptance(new AcceptanceRecord('a1', self::id(1), new ActorRef('Carol'), AcceptOutcome::Joined, $now)));
        self::assertFalse($this->store->addAcceptance(new AcceptanceRecord('a2', self::id(1), new ActorRef('Carol'), AcceptOutcome::Joined, $now)));
        self::assertNull($this->store->findAcceptance(self::id(1), new ActorRef('carol')));
        self::assertNotNull($this->store->findAcceptance(self::id(1), new ActorRef('Carol')));
    }

    #[Test]
    public function usesNeverGoBelowZero(): void
    {
        $this->insertRow(1);
        $this->store->decrementUses(self::id(1));
        $this->store->incrementUses(self::id(1));
        self::assertSame(1, $this->uses(self::id(1)->value));
    }

    #[Test]
    public function purgeClosedKeepsRetentionAndRunsInBatches(): void
    {
        $operations = $this->operations(new JoinLinkSettings(closedDays: 30));
        $keep       = $this->issue();
        $revoked    = $this->issue();
        $operations->revoke(self::user('alice'), $revoked->link->id);
        $operations->accept(self::user('carol'), self::presented($keep));
        self::assertSame(0, $operations->purgeClosed());
        self::assertNotContains(JoinLinksPurgedEvent::class, $this->events->classes());

        $this->clock->sleep(38 * 86400);
        $fresh = $operations->issue(self::user('alice'), new IssueRequest(self::boardRef(), expiresIn: new DateInterval('P1D')));
        self::assertSame(2, $operations->purgeClosed(), 'the revoked one and the expired one');
        self::assertNull($this->store->find($keep->link->id));
        self::assertNotNull($this->store->find($fresh->link->id));
        self::assertSame(0, TestDatabase::int($this->connection->fetchOne('SELECT COUNT(*) FROM nowo_join_link_acceptance')));
        self::assertSame(JoinLinkAuditRecord::PURGED, $this->audit->records[count($this->audit->records) - 1]->action);

        $this->connection->beginTransaction();
        for ($i = 1; $i <= 501; ++$i) {
            $this->insertRow($i, ['expires_at' => '2026-01-01 00:00:00']);
        }
        $this->connection->commit();
        self::assertSame(500, $operations->purgeClosed(1));
        self::assertSame(1, $operations->purgeClosed());
    }

    #[Test]
    public function purgeResourceDeletesEveryLinkAndTheLockRow(): void
    {
        $operations = $this->operations();
        $link       = $this->issue();
        $this->issue(board: 'b2');
        $operations->accept(self::user('carol'), self::presented($link));
        self::assertSame(1, $operations->purgeResource(self::boardRef()));
        self::assertSame(0, TestDatabase::int($this->connection->fetchOne("SELECT COUNT(*) FROM nowo_join_link_resource_lock WHERE resource_id = 'b1'")));
        self::assertSame(1, TestDatabase::int($this->connection->fetchOne('SELECT COUNT(*) FROM nowo_join_link')));
        $last = $this->events->events[count($this->events->events) - 1];
        self::assertInstanceOf(JoinLinksPurgedEvent::class, $last);
        self::assertSame(1, $last->links);

        $this->connection->beginTransaction();
        for ($i = 1; $i <= 500; ++$i) {
            $this->insertRow($i);
        }
        $this->connection->commit();
        self::assertSame(500, $operations->purgeResource(self::boardRef()));
        self::assertSame(0, $operations->purgeResource(self::boardRef()));
    }

    #[Test]
    public function forgetAndExportCoverEveryRole(): void
    {
        $operations = $this->operations();
        $link       = $this->issue();
        $other      = $this->issue();
        $operations->accept(self::user('carol'), self::presented($link));
        $operations->revoke(self::user('alice'), $other->link->id);

        $alice = $operations->exportActor(new ActorRef('alice'));
        self::assertCount(2, $alice->issued);
        self::assertSame([], $alice->acceptances);
        $carol = $operations->exportActor(new ActorRef('carol'));
        self::assertCount(1, $carol->acceptances);
        self::assertSame(AcceptOutcome::Joined, $carol->acceptances[0]->outcome);

        self::assertSame(1, $operations->forgetActor(new ActorRef('carol')));
        self::assertSame(3, $operations->forgetActor(new ActorRef('alice')), 'two issued, one revoked');
        self::assertSame([], $operations->exportActor(new ActorRef('alice'))->issued);
        self::assertNull($this->store->find($other->link->id)?->revokedBy);
        self::assertSame(1, $this->uses($link->link->id->value), 'the count stays');
    }

    #[Test]
    public function theSchemaIsPrefixedUniqueAndExact(): void
    {
        $tables = $this->connection->createSchemaManager()->listTableNames();
        foreach (['nowo_join_link', 'nowo_join_link_acceptance', 'nowo_join_link_resource_lock'] as $table) {
            self::assertContains($table, $tables);
        }
        $this->insertRow(1);
        try {
            $this->insertRow(2, ['token_hash' => hash('sha256', 't1')]);
            self::fail('duplicate hash stored');
        } catch (UniqueConstraintViolationException) {
        }
        if (TestDatabase::family($this->connection) === 'mysql' || TestDatabase::family($this->connection) === 'mariadb') {
            $collation = $this->connection->fetchOne("SELECT COLLATION_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'nowo_join_link' AND COLUMN_NAME = 'resource_id'");
            self::assertIsString($collation);
            self::assertStringEndsWith('_bin', $collation);
        }
    }

    #[Test]
    public function timesAreStoredInUtc(): void
    {
        $madrid = new DateTimeImmutable('2026-12-13 11:00:00', new DateTimeZone('Europe/Madrid'));
        self::assertSame('2026-12-13 10:00:00', DbalSql::time($madrid));
        self::assertNull(DbalSql::readTime(''));
        self::assertNull(DbalSql::readTime(42));
        self::assertNull(DbalSql::readTime('13/12/2026'));
        self::assertSame('2026-12-13 10:00:00', DbalSql::readTime('2026-12-13 10:00:00.000000')?->format('Y-m-d H:i:s'));
    }

    /**
     * Inserts a raw link row on b1.
     *
     * @param array<string, mixed> $overrides
     */
    private function insertRow(int $number, array $overrides = []): void
    {
        $this->connection->insert('nowo_join_link', $overrides + [
            'id'            => self::id($number)->value,
            'resource_type' => 'board',
            'resource_id'   => 'b1',
            'role'          => 'participant',
            'label'         => null,
            'token_hash'    => hash('sha256', 't' . $number),
            'token_hint'    => 'AbCd',
            'issued_by'     => 'alice',
            'issued_at'     => '2026-12-13 09:00:00',
            'expires_at'    => '2026-12-20 09:00:00',
            'max_uses'      => 3,
            'uses'          => 0,
            'revoked_at'    => null,
            'revoked_by'    => null,
            'revoke_reason' => null,
            'rotated_from'  => null,
            'version'       => 0,
        ]);
    }

    private static function id(int $number): JoinLinkId
    {
        return new JoinLinkId(sprintf('01936f2a-0000-7000-8000-%012d', $number));
    }
}
