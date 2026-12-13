<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Tests\Integration\Database;

use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManager;
use Nowo\JoinLinkKitBundle\Application\JoinLinkOperations;
use Nowo\JoinLinkKitBundle\Application\JoinLinkSettings;
use Nowo\JoinLinkKitBundle\Application\ProviderRegistry;
use Nowo\JoinLinkKitBundle\Domain\Link\IssuedJoinLink;
use Nowo\JoinLinkKitBundle\Domain\Link\IssueRequest;
use Nowo\JoinLinkKitBundle\Domain\Model\PresentedToken;
use Nowo\JoinLinkKitBundle\Domain\Model\ResourceRef;
use Nowo\JoinLinkKitBundle\Domain\Port\JoinLinkStoreInterface;
use Nowo\JoinLinkKitBundle\Domain\Port\JoinUrlGeneratorInterface;
use Nowo\JoinLinkKitBundle\Infrastructure\Dbal\DbalJoinLinkStore;
use Nowo\JoinLinkKitBundle\Infrastructure\Dbal\DbalWriteRunner;
use Nowo\JoinLinkKitBundle\Infrastructure\Dbal\TableNames;
use Nowo\JoinLinkKitBundle\Infrastructure\Support\NullJoinUrlGenerator;
use Nowo\JoinLinkKitBundle\Infrastructure\Support\UuidV7IdGenerator;
use Nowo\JoinLinkKitBundle\Infrastructure\Symfony\Security\JoinLinkGuard;
use Nowo\JoinLinkKitBundle\Infrastructure\Symfony\Security\SecurityActorResolver;
use Nowo\JoinLinkKitBundle\Tests\Fixtures\Application\RecordingAuditSink;
use Nowo\JoinLinkKitBundle\Tests\Fixtures\Application\RecordingDispatcher;
use Nowo\JoinLinkKitBundle\Tests\Fixtures\Application\RecordingLogger;
use Nowo\JoinLinkKitBundle\Tests\Fixtures\Application\ScriptedLimiter;
use Nowo\JoinLinkKitBundle\Tests\Fixtures\Host\BoardProvider;
use Nowo\JoinLinkKitBundle\Tests\Fixtures\Host\HostHooks;
use Nowo\JoinLinkKitBundle\Tests\Fixtures\Host\OwnerAccessChecker;
use Nowo\JoinLinkKitBundle\Tests\Support\ConnectionOnlyRegistry;
use Nowo\JoinLinkKitBundle\Tests\Support\TestDatabase;
use Nowo\TransactionDoctrine\DoctrineTransactionRunner;
use Nowo\TransactionDoctrine\WriteUnit\WriteUnit;
use Nowo\TransactionDoctrine\WriteUnit\WriteUnitPolicy;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\Security\Core\User\InMemoryUser;

use function is_string;

/**
 * A fresh database per test (SQLite, or the CI matrix through `NOWO_TEST_DATABASE_URL`) with the bundle's tables (XML
 * mapping, prefix `nowo_`), the board host tables and the operations built by hand on the real DBAL store and the
 * real transaction-doctrine write unit, a MockClock (2026-12-13 10:00 UTC) and recording audit / events / logger.
 * Board `b1` ("Saturday ride") and `b2` exist; alice manages both.
 */
abstract class DatabaseTestCase extends TestCase
{
    protected Connection $connection;

    protected EntityManager $entityManager;

    protected MockClock $clock;

    protected DbalJoinLinkStore $store;

    protected HostHooks $hooks;

    protected OwnerAccessChecker $checker;

    protected ScriptedLimiter $limiter;

    protected RecordingAuditSink $audit;

    protected RecordingDispatcher $events;

    protected RecordingLogger $logger;

    protected EventDispatcher $symfonyEvents;

    protected function setUp(): void
    {
        [$this->connection, $this->entityManager] = TestDatabase::fresh();
        $this->clock                              = new MockClock('2026-12-13 10:00:00', 'UTC');
        $this->store                              = new DbalJoinLinkStore($this->connection, new TableNames());
        $this->hooks                              = new HostHooks();
        $this->checker                            = new OwnerAccessChecker();
        $this->limiter                            = new ScriptedLimiter();
        $this->audit                              = new RecordingAuditSink();
        $this->events                             = new RecordingDispatcher();
        $this->logger                             = new RecordingLogger();
        $this->symfonyEvents                      = new EventDispatcher();
        $this->board('b1', 'Saturday ride');
        $this->board('b2', 'Sunday ride');
    }

    protected function tearDown(): void
    {
        if (isset($this->connection)) {
            $this->connection->close();
        }
    }

    /**
     * The operations under test.
     */
    protected function operations(?JoinLinkSettings $settings = null, ?JoinUrlGeneratorInterface $urls = null, ?Connection $connection = null, int $attempts = 3, ?JoinLinkStoreInterface $store = null): JoinLinkOperations
    {
        $connection ??= $this->connection;
        $store ??= $connection === $this->connection ? $this->store : new DbalJoinLinkStore($connection, new TableNames());

        return new JoinLinkOperations(
            new ProviderRegistry(new ServiceLocator(['board' => fn (): BoardProvider => new BoardProvider($connection, $this->hooks)]), ['board']),
            $store,
            new DbalWriteRunner(new WriteUnit(new ConnectionOnlyRegistry($connection), new WriteUnitPolicy($attempts), null, $this->clock), DoctrineTransactionRunner::forConnection($connection, 1)),
            new JoinLinkGuard($this->checker, $this->symfonyEvents),
            new SecurityActorResolver(),
            $this->limiter,
            $this->audit,
            new UuidV7IdGenerator(),
            $urls ?? new NullJoinUrlGenerator(),
            $settings ?? new JoinLinkSettings(),
            $this->clock,
            $this->events,
            $this->logger,
        );
    }

    /**
     * A host board row.
     */
    protected function board(string $id, string $title, bool $closed = false, ?int $capacity = null): void
    {
        $this->connection->insert('host_board', ['id' => $id, 'title' => $title, 'closed' => $closed ? 1 : 0, 'capacity' => $capacity]);
    }

    /**
     * A security user.
     *
     * @param list<string> $roles
     */
    protected static function user(string $name, array $roles = ['ROLE_USER']): InMemoryUser
    {
        return new InMemoryUser($name, null, $roles);
    }

    /**
     * A board reference.
     */
    protected static function boardRef(string $id = 'b1'): ResourceRef
    {
        return ResourceRef::of('board', $id);
    }

    /**
     * Issues a link on b1 as alice.
     */
    protected function issue(?int $maxUses = null, string $board = 'b1', ?JoinLinkOperations $operations = null): IssuedJoinLink
    {
        return ($operations ?? $this->operations())->issue(self::user('alice'), new IssueRequest(self::boardRef($board), maxUses: $maxUses));
    }

    /**
     * The presented token of an issued link.
     */
    protected static function presented(IssuedJoinLink $issued): PresentedToken
    {
        return PresentedToken::fromToken($issued->token->reveal());
    }

    /**
     * The members of a board.
     *
     * @return list<string>
     */
    protected function members(string $board = 'b1'): array
    {
        $members = [];
        foreach ($this->connection->fetchFirstColumn('SELECT actor FROM host_board_member WHERE board_id = ? ORDER BY actor', [$board]) as $actor) {
            $members[] = is_string($actor) ? $actor : '';
        }

        return $members;
    }

    /**
     * The `uses` column of a link.
     */
    protected function uses(string $id): int
    {
        return TestDatabase::int($this->connection->fetchOne('SELECT uses FROM nowo_join_link WHERE id = ?', [$id]));
    }
}
