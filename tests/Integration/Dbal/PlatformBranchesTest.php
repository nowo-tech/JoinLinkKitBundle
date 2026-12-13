<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Tests\Integration\Dbal;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Platforms\MariaDBPlatform;
use Doctrine\DBAL\Platforms\MySQL84Platform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\LoadClassMetadataEventArgs;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Mapping\Driver\AttributeDriver;
use Doctrine\Persistence\Mapping\RuntimeReflectionService;
use Nowo\JoinLinkKitBundle\Infrastructure\Dbal\DbalSql;
use Nowo\JoinLinkKitBundle\Infrastructure\Doctrine\Entity\JoinLink;
use Nowo\JoinLinkKitBundle\Infrastructure\Doctrine\Entity\JoinLinkAcceptance;
use Nowo\JoinLinkKitBundle\Infrastructure\Doctrine\SchemaMetadataListener;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use stdClass;

use function array_keys;
use function dirname;

/**
 * The platform branches that one CI database cannot reach alone: the insert-or-ignore syntax, FOR UPDATE, and the
 * binary NO PAD collations the schema listener adds on MySQL / MariaDB only.
 */
final class PlatformBranchesTest extends TestCase
{
    #[Test]
    public function insertIgnoreAndForUpdateFollowThePlatform(): void
    {
        $statements = [];
        self::assertSame(1, DbalSql::insertIgnore($this->connection(new MySQL84Platform(), $statements), 't', ['a' => 'x', 'n' => 3, 'z' => null], ['a', 'n']));
        self::assertSame(1, DbalSql::insertIgnore($this->connection(new PostgreSQLPlatform(), $statements), 't', ['a' => 'x'], ['a', 'n']));
        self::assertSame([
            ['INSERT INTO t (a, n, z) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE a = a', ['x', 3, null], [ParameterType::STRING, ParameterType::INTEGER, ParameterType::NULL]],
            ['INSERT INTO t (a) VALUES (?) ON CONFLICT (a, n) DO NOTHING', ['x'], [ParameterType::STRING]],
        ], $statements);
        self::assertSame(' FOR UPDATE', DbalSql::forUpdate($this->connection(new MariaDBPlatform())));
        self::assertSame(' FOR UPDATE', DbalSql::forUpdate($this->connection(new PostgreSQLPlatform())));
        self::assertSame('', DbalSql::forUpdate($this->connection(new SQLitePlatform())));
    }

    #[Test]
    public function mysqlAndMariadbGetBinaryNoPadIdentifiers(): void
    {
        $link = $this->metadata(JoinLink::class);
        $this->load($link, new MariaDBPlatform(), 'acme_');
        self::assertSame('acme_join_link', $link->getTableName());
        self::assertSame(['acme_join_link_resource_idx', 'acme_join_link_expires_idx', 'acme_join_link_revoked_idx', 'acme_join_link_issuer_idx'], array_keys($link->table['indexes'] ?? []));
        self::assertSame(['acme_join_link_token_uniq'], array_keys($link->table['uniqueConstraints'] ?? []));
        self::assertSame(['charset' => 'utf8mb4', 'collation' => 'utf8mb4_nopad_bin'], $link->fieldMappings['resourceId']->options);
        self::assertSame(['charset' => 'utf8mb4', 'collation' => 'utf8mb4_nopad_bin', 'fixed' => true], $link->fieldMappings['tokenHash']->options);
        self::assertNull($link->fieldMappings['label']->options, 'not an identifier');

        $acceptance = $this->metadata(JoinLinkAcceptance::class);
        $this->load($acceptance, new MySQL84Platform());
        self::assertSame('nowo_join_link_acceptance', $acceptance->getTableName());
        self::assertSame(['charset' => 'utf8mb4', 'collation' => 'utf8mb4_0900_bin'], $acceptance->fieldMappings['joinerRef']->options);
    }

    #[Test]
    public function postgresqlKeepsItsCollationAndHostEntitiesAreLeftAlone(): void
    {
        $link = $this->metadata(JoinLink::class);
        $this->load($link, new PostgreSQLPlatform(), '');
        self::assertSame('join_link', $link->getTableName());
        self::assertNull($link->fieldMappings['resourceId']->options);

        $other = new ClassMetadata(stdClass::class);
        $other->setPrimaryTable(['name' => 'host_table']);
        $this->load($other, new MariaDBPlatform());
        self::assertSame('host_table', $other->getTableName());
    }

    /**
     * @param list<array{string, list<mixed>, list<mixed>}> $statements
     */
    private function connection(AbstractPlatform $platform, array &$statements = []): Connection
    {
        $connection = $this->createMock(Connection::class);
        $connection->method('getDatabasePlatform')->willReturn($platform);
        $connection->method('executeStatement')->willReturnCallback(static function (string $sql, array $params = [], array $types = []) use (&$statements): int {
            $statements[] = [$sql, $params, $types];

            return 1;
        });

        return $connection;
    }

    /**
     * @param class-string $class
     *
     * @return ClassMetadata<object>
     */
    private function metadata(string $class): ClassMetadata
    {
        $metadata = new ClassMetadata($class);
        $metadata->initializeReflection(new RuntimeReflectionService());
        (new AttributeDriver([dirname(__DIR__, 3) . '/src/Infrastructure/Doctrine/Entity']))->loadMetadataForClass($class, $metadata);

        return $metadata;
    }

    /**
     * @param ClassMetadata<object> $metadata
     */
    private function load(ClassMetadata $metadata, AbstractPlatform $platform, string $prefix = 'nowo_'): void
    {
        $manager = $this->createMock(EntityManagerInterface::class);
        $manager->method('getConnection')->willReturn($this->connection($platform));
        (new SchemaMetadataListener($prefix))->loadClassMetadata(new LoadClassMetadataEventArgs($metadata, $manager));
    }
}
