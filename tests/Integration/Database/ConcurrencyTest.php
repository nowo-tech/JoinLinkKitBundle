<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Tests\Integration\Database;

use Doctrine\DBAL\Connection;
use Nowo\JoinLinkKitBundle\Application\JoinLinkSettings;
use Nowo\JoinLinkKitBundle\Domain\Exception\JoinLinkExhaustedException;
use Nowo\JoinLinkKitBundle\Domain\Exception\JoinLinkRevokedException;
use Nowo\JoinLinkKitBundle\Domain\Exception\TooManyOpenLinksException;
use Nowo\JoinLinkKitBundle\Domain\Link\AcceptOutcome;
use Nowo\JoinLinkKitBundle\Domain\Link\RevokeReason;
use Nowo\JoinLinkKitBundle\Domain\Model\JoinLinkId;
use Nowo\JoinLinkKitBundle\Infrastructure\Dbal\DbalJoinLinkStore;
use Nowo\JoinLinkKitBundle\Infrastructure\Dbal\TableNames;
use Nowo\JoinLinkKitBundle\Tests\Fixtures\Application\ScriptedStore;
use Nowo\JoinLinkKitBundle\Tests\Support\TestDatabase;
use Nowo\TransactionContract\ConcurrencyConflict;
use PHPUnit\Framework\Attributes\Test;

/**
 * REQ-RUNTIME-003 with two connections on a real database (MySQL 8.4 / 9.7, MariaDB, PostgreSQL; skipped on SQLite,
 * whose write transaction locks the whole file): the last use goes to one joiner only, a revoke committed by another
 * request wins over an accept in flight, the active-link cap holds under concurrent issues (lock row), and a lock held
 * by another connection makes the unit replay and give up with CONFLICT_001, nothing committed, connection usable.
 */
final class ConcurrencyTest extends DatabaseTestCase
{
    private Connection $other;

    protected function setUp(): void
    {
        if (!TestDatabase::isServer()) {
            self::markTestSkipped('Two-connection race tests need MySQL, MariaDB or PostgreSQL (CI "Databases" job).');
        }
        parent::setUp();
        TestDatabase::shortLockWait($this->connection);
        $this->other = TestDatabase::connection();
    }

    protected function tearDown(): void
    {
        if (isset($this->other)) {
            if ($this->other->isTransactionActive()) {
                $this->other->rollBack();
            }
            $this->other->close();
        }
        parent::tearDown();
    }

    #[Test]
    public function theLastUseGoesToOneJoinerOnly(): void
    {
        $link        = $this->issue(1);
        $rival       = $this->operations(connection: $this->other);
        $store       = new ScriptedStore($this->store);
        $store->lock = function (JoinLinkId $id) use ($rival, $link): mixed {
            // Another request takes the last use and commits between our read and our lock.
            self::assertSame(AcceptOutcome::Joined, $rival->accept(self::user('dave'), self::presented($link))->outcome);

            return $this->store->lock($id);
        };
        try {
            $this->operations(store: $store)->accept(self::user('carol'), self::presented($link));
            self::fail('two joiners took one use');
        } catch (JoinLinkExhaustedException) {
        }
        self::assertSame(1, $this->uses($link->link->id->value));
        self::assertSame(['dave'], $this->members());
    }

    #[Test]
    public function aCommittedRevokeWinsOverAnAcceptInFlight(): void
    {
        $link        = $this->issue();
        $others      = new DbalJoinLinkStore($this->other, new TableNames());
        $store       = new ScriptedStore($this->store);
        $store->lock = function (JoinLinkId $id) use ($others): mixed {
            $others->revoke($id, null, RevokeReason::Manual, $this->clock->now());

            return $this->store->lock($id);
        };
        try {
            $this->operations(store: $store)->accept(self::user('carol'), self::presented($link));
            self::fail('joined a revoked link');
        } catch (JoinLinkRevokedException) {
        }
        self::assertSame([], $this->members());
        self::assertSame(0, $this->uses($link->link->id->value));
    }

    #[Test]
    public function aHeldLinkRowGivesConflict001AndNothingIsCommitted(): void
    {
        $link = $this->issue(3);
        $this->other->beginTransaction();
        $this->other->fetchAllAssociative('SELECT id FROM nowo_join_link WHERE id = ? FOR UPDATE', [$link->link->id->value]);
        try {
            $this->operations(attempts: 2)->accept(self::user('carol'), self::presented($link));
            self::fail('no conflict');
        } catch (ConcurrencyConflict $e) {
            self::assertFalse($e->committed);
            self::assertSame(2, $e->attempts);
        }
        $this->other->rollBack();
        self::assertSame(0, $this->connection->getTransactionNestingLevel());
        self::assertSame([], $this->members());
        self::assertSame(AcceptOutcome::Joined, $this->operations()->accept(self::user('carol'), self::presented($link))->outcome, 'the connection is usable');
    }

    #[Test]
    public function theLockRowSerialisesIssuesAgainstTheCap(): void
    {
        $operations = $this->operations(new JoinLinkSettings(maxActivePerResource: 1), attempts: 2);
        $rival      = $this->operations(new JoinLinkSettings(maxActivePerResource: 1), connection: $this->other);
        $this->issue(board: 'b2', operations: $operations);
        $this->other->beginTransaction();
        $this->other->executeStatement("UPDATE nowo_join_link_resource_lock SET version = version + 1 WHERE resource_type = 'board' AND resource_id = 'b2'");
        try {
            $this->issue(board: 'b2', operations: $operations);
            self::fail('no conflict');
        } catch (ConcurrencyConflict) {
        }
        $this->other->rollBack();
        try {
            $this->issue(board: 'b2', operations: $rival);
            self::fail('cap ignored');
        } catch (TooManyOpenLinksException) {
        }
        self::assertSame(1, $this->store->countOpen(self::boardRef('b2'), $this->clock->now()));
    }
}
