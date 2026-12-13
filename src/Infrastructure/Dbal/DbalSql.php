<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Infrastructure\Dbal;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;

use function array_fill;
use function array_keys;
use function array_values;
use function count;
use function implode;
use function is_int;
use function is_string;
use function sprintf;
use function substr;

/**
 * Platform-specific SQL the query builder does not cover, and the UTC timestamp format of the bundle's columns.
 */
final class DbalSql
{
    /** Timestamp format of the bundle's columns (UTC, second precision). */
    public const FORMAT = 'Y-m-d H:i:s';

    /**
     * Inserts a row unless the unique key already holds one: `ON DUPLICATE KEY UPDATE` (MySQL / MariaDB), `ON CONFLICT
     * DO NOTHING` (PostgreSQL, SQLite). No error is raised, so a PostgreSQL transaction is never aborted.
     *
     * @param array<string, int|string|null> $row
     * @param list<string> $conflict the unique key's columns
     *
     * @return int rows inserted (0 or 1; MySQL reports 0 for the no-op update)
     */
    public static function insertIgnore(Connection $connection, string $table, array $row, array $conflict): int
    {
        $columns = implode(', ', array_keys($row));
        $holders = implode(', ', array_fill(0, count($row), '?'));
        $suffix  = $connection->getDatabasePlatform() instanceof AbstractMySQLPlatform ? sprintf('ON DUPLICATE KEY UPDATE %s = %s', $conflict[0], $conflict[0]) : sprintf('ON CONFLICT (%s) DO NOTHING', implode(', ', $conflict));
        $types   = [];
        foreach ($row as $value) {
            $types[] = match (true) {
                is_int($value)  => ParameterType::INTEGER,
                $value === null => ParameterType::NULL,
                default         => ParameterType::STRING,
            };
        }

        return (int) $connection->executeStatement(sprintf('INSERT INTO %s (%s) VALUES (%s) %s', $table, $columns, $holders, $suffix), array_values($row), $types);
    }

    /**
     * ` FOR UPDATE` on MySQL / MariaDB / PostgreSQL; nothing on SQLite (its write transactions are serialised).
     */
    public static function forUpdate(Connection $connection): string
    {
        $platform = $connection->getDatabasePlatform();

        return $platform instanceof AbstractMySQLPlatform || $platform instanceof PostgreSQLPlatform ? ' FOR UPDATE' : '';
    }

    /**
     * A timestamp as stored (UTC).
     */
    public static function time(DateTimeImmutable $time): string
    {
        // @igor-ignore - DateTimeImmutable returns a new object; nothing shared is changed.
        return $time->setTimezone(new DateTimeZone('UTC'))->format(self::FORMAT);
    }

    /**
     * A stored timestamp (UTC), or null.
     */
    public static function readTime(mixed $value): ?DateTimeImmutable
    {
        if (!is_string($value) || $value === '') {
            return null;
        }
        $time = DateTimeImmutable::createFromFormat('!' . self::FORMAT, substr($value, 0, 19), new DateTimeZone('UTC'));

        return $time instanceof DateTimeImmutable ? $time : null;
    }
}
