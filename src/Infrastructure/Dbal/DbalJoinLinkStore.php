<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Infrastructure\Dbal;

use DateTimeImmutable;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Nowo\JoinLinkKitBundle\Domain\Exception\InvalidValueException;
use Nowo\JoinLinkKitBundle\Domain\Link\AcceptanceRecord;
use Nowo\JoinLinkKitBundle\Domain\Link\AcceptanceState;
use Nowo\JoinLinkKitBundle\Domain\Link\AcceptOutcome;
use Nowo\JoinLinkKitBundle\Domain\Link\ActorExport;
use Nowo\JoinLinkKitBundle\Domain\Link\JoinLinkSnapshot;
use Nowo\JoinLinkKitBundle\Domain\Link\JoinLinkStatus;
use Nowo\JoinLinkKitBundle\Domain\Link\LinkPage;
use Nowo\JoinLinkKitBundle\Domain\Link\RevokeReason;
use Nowo\JoinLinkKitBundle\Domain\Link\StoredJoinLink;
use Nowo\JoinLinkKitBundle\Domain\Model\ActorRef;
use Nowo\JoinLinkKitBundle\Domain\Model\GrantRole;
use Nowo\JoinLinkKitBundle\Domain\Model\JoinLinkId;
use Nowo\JoinLinkKitBundle\Domain\Model\LinkLabel;
use Nowo\JoinLinkKitBundle\Domain\Model\ResourceRef;
use Nowo\JoinLinkKitBundle\Domain\Model\TokenHash;
use Nowo\JoinLinkKitBundle\Domain\Model\TokenHint;
use Nowo\JoinLinkKitBundle\Domain\Port\JoinLinkStoreInterface;

use function array_slice;
use function count;
use function implode;
use function is_numeric;
use function is_string;
use function sprintf;

/**
 * The DBAL store of links, acceptances and lock rows (contract section 8). Plain SQL on the bundle's connection; no
 * entity manager is touched. Identifier columns are binary NO PAD on MySQL / MariaDB (exact on PostgreSQL and
 * SQLite) and every row read by resource or actor is re-checked with `===` (REQ-SEC-006). Timestamps are stored in UTC
 * with second precision. Stateless.
 */
final readonly class DbalJoinLinkStore implements JoinLinkStoreInterface
{
    /** Columns of a link row. */
    private const LINK_COLUMNS = 'id, resource_type, resource_id, role, label, token_hash, token_hint, issued_by, issued_at, expires_at, max_uses, uses, revoked_at, revoked_by, revoke_reason, rotated_from';

    /**
     * Builds the store.
     */
    public function __construct(private Connection $connection, private TableNames $tables = new TableNames())
    {
    }

    /**
     * {@inheritDoc}
     */
    public function findByHash(TokenHash $hash): ?StoredJoinLink
    {
        $row = $this->connection->fetchAssociative(sprintf('SELECT %s FROM %s WHERE token_hash = ?', self::LINK_COLUMNS, $this->tables->link()), [$hash->hex]);

        return $row !== false ? $this->stored($row) : null;
    }

    /**
     * {@inheritDoc}
     */
    public function find(JoinLinkId $id): ?JoinLinkSnapshot
    {
        $row = $this->connection->fetchAssociative(sprintf('SELECT %s FROM %s WHERE id = ?', self::LINK_COLUMNS, $this->tables->link()), [$id->value]);

        return $row !== false ? $this->stored($row)?->link : null;
    }

    /**
     * {@inheritDoc}
     */
    public function lock(JoinLinkId $id): ?StoredJoinLink
    {
        $row = $this->connection->fetchAssociative(sprintf('SELECT %s FROM %s WHERE id = ?%s', self::LINK_COLUMNS, $this->tables->link(), DbalSql::forUpdate($this->connection)), [$id->value]);

        return $row !== false ? $this->stored($row) : null;
    }

    /**
     * {@inheritDoc}
     */
    public function lockResource(ResourceRef $resource): void
    {
        DbalSql::insertIgnore($this->connection, $this->tables->resourceLock(), [
            'resource_type' => $resource->type->value,
            'resource_id'   => $resource->id->value,
            'version'       => 0,
        ], ['resource_type', 'resource_id']);
        // The update takes the row lock on every platform (and the write lock on SQLite) until the end of the unit.
        $this->connection->executeStatement(sprintf('UPDATE %s SET version = version + 1 WHERE resource_type = ? AND resource_id = ?', $this->tables->resourceLock()), [$resource->type->value, $resource->id->value]);
    }

    /**
     * {@inheritDoc}
     */
    public function countOpen(ResourceRef $resource, DateTimeImmutable $now): int
    {
        $rows = $this->connection->fetchAllAssociative(
            sprintf('SELECT resource_type, resource_id FROM %s WHERE resource_type = ? AND resource_id = ? AND revoked_at IS NULL AND expires_at > ?', $this->tables->link()),
            [$resource->type->value, $resource->id->value, DbalSql::time($now)],
        );
        $count = 0;
        foreach ($rows as $row) {
            if (($row['resource_type'] ?? null) === $resource->type->value && ($row['resource_id'] ?? null) === $resource->id->value) {
                ++$count;
            }
        }

        return $count;
    }

    /**
     * {@inheritDoc}
     */
    public function insert(JoinLinkSnapshot $link, TokenHash $hash): void
    {
        $this->connection->insert($this->tables->link(), [
            'id'            => $link->id->value,
            'resource_type' => $link->resource->type->value,
            'resource_id'   => $link->resource->id->value,
            'role'          => $link->role->value,
            'label'         => $link->label?->value,
            'token_hash'    => $hash->hex,
            'token_hint'    => $link->hint->value,
            'issued_by'     => $link->issuedBy?->value,
            'issued_at'     => DbalSql::time($link->issuedAt),
            'expires_at'    => DbalSql::time($link->expiresAt),
            'max_uses'      => $link->maxUses,
            'uses'          => $link->uses,
            'revoked_at'    => $link->revokedAt instanceof DateTimeImmutable ? DbalSql::time($link->revokedAt) : null,
            'revoked_by'    => $link->revokedBy?->value,
            'revoke_reason' => $link->revokeReason?->value,
            'rotated_from'  => $link->rotatedFrom?->value,
            'version'       => 0,
        ], [
            'max_uses' => $link->maxUses === null ? ParameterType::NULL : ParameterType::INTEGER,
            'uses'     => ParameterType::INTEGER,
            'version'  => ParameterType::INTEGER,
        ]);
    }

    /**
     * {@inheritDoc}
     */
    public function revoke(JoinLinkId $id, ?ActorRef $by, RevokeReason $reason, DateTimeImmutable $at): bool
    {
        return (int) $this->connection->executeStatement(
            sprintf('UPDATE %s SET revoked_at = ?, revoked_by = ?, revoke_reason = ?, version = version + 1 WHERE id = ? AND revoked_at IS NULL', $this->tables->link()),
            [DbalSql::time($at), $by?->value, $reason->value, $id->value],
        ) > 0;
    }

    /**
     * {@inheritDoc}
     */
    public function incrementUses(JoinLinkId $id): void
    {
        $this->connection->executeStatement(sprintf('UPDATE %s SET uses = uses + 1, version = version + 1 WHERE id = ?', $this->tables->link()), [$id->value]);
    }

    /**
     * {@inheritDoc}
     */
    public function decrementUses(JoinLinkId $id): void
    {
        $this->connection->executeStatement(sprintf('UPDATE %s SET uses = uses - 1, version = version + 1 WHERE id = ? AND uses > 0', $this->tables->link()), [$id->value]);
    }

    /**
     * {@inheritDoc}
     */
    public function addAcceptance(AcceptanceRecord $acceptance): bool
    {
        return DbalSql::insertIgnore($this->connection, $this->tables->acceptance(), [
            'id'          => $acceptance->id,
            'link_id'     => $acceptance->linkId->value,
            'joiner_ref'  => $acceptance->joiner->value,
            'outcome'     => $acceptance->outcome->value,
            'accepted_at' => DbalSql::time($acceptance->acceptedAt),
            'state'       => $acceptance->state->value,
        ], ['link_id', 'joiner_ref']) > 0;
    }

    /**
     * {@inheritDoc}
     */
    public function findAcceptance(JoinLinkId $id, ActorRef $joiner): ?AcceptanceRecord
    {
        $rows = $this->connection->fetchAllAssociative(sprintf('SELECT id, link_id, joiner_ref, outcome, accepted_at, state FROM %s WHERE link_id = ? AND joiner_ref = ?', $this->tables->acceptance()), [$id->value, $joiner->value]);
        foreach ($rows as $row) {
            $record = $this->acceptance($row);
            if ($record instanceof AcceptanceRecord && $record->joiner->equals($joiner) && $record->linkId->equals($id)) {
                return $record;
            }
        }

        return null;
    }

    /**
     * {@inheritDoc}
     */
    public function settleAcceptance(JoinLinkId $id, ActorRef $joiner, AcceptOutcome $outcome): bool
    {
        return (int) $this->connection->executeStatement(
            sprintf('UPDATE %s SET state = ?, outcome = ? WHERE link_id = ? AND joiner_ref = ? AND state = ?', $this->tables->acceptance()),
            [AcceptanceState::Joined->value, $outcome->value, $id->value, $joiner->value, AcceptanceState::PendingGrant->value],
        ) > 0;
    }

    /**
     * {@inheritDoc}
     */
    public function reclaimAcceptance(JoinLinkId $id, ActorRef $joiner, DateTimeImmutable $at): bool
    {
        return (int) $this->connection->executeStatement(
            sprintf('UPDATE %s SET outcome = ?, state = ?, accepted_at = ? WHERE link_id = ? AND joiner_ref = ? AND outcome = ? AND state = ?', $this->tables->acceptance()),
            [AcceptOutcome::Joined->value, AcceptanceState::PendingGrant->value, DbalSql::time($at), $id->value, $joiner->value, AcceptOutcome::AlreadyMember->value, AcceptanceState::Joined->value],
        ) > 0;
    }

    /**
     * {@inheritDoc}
     */
    public function removePendingAcceptance(JoinLinkId $id, ActorRef $joiner): bool
    {
        return (int) $this->connection->executeStatement(
            sprintf('DELETE FROM %s WHERE link_id = ? AND joiner_ref = ? AND state = ?', $this->tables->acceptance()),
            [$id->value, $joiner->value, AcceptanceState::PendingGrant->value],
        ) > 0;
    }

    /**
     * {@inheritDoc}
     */
    public function page(ResourceRef $resource, ?JoinLinkStatus $status, ?JoinLinkId $after, int $limit, DateTimeImmutable $now): LinkPage
    {
        $where  = ['resource_type = ?', 'resource_id = ?'];
        $params = [$resource->type->value, $resource->id->value];
        $time   = DbalSql::time($now);
        switch ($status) {
            case JoinLinkStatus::Active:
                $where[]  = 'revoked_at IS NULL AND expires_at > ? AND (max_uses IS NULL OR uses < max_uses)';
                $params[] = $time;
                break;
            case JoinLinkStatus::Expired:
                $where[]  = 'revoked_at IS NULL AND expires_at <= ?';
                $params[] = $time;
                break;
            case JoinLinkStatus::Revoked:
                $where[] = 'revoked_at IS NOT NULL';
                break;
            case JoinLinkStatus::Exhausted:
                $where[]  = 'revoked_at IS NULL AND expires_at > ? AND max_uses IS NOT NULL AND uses >= max_uses';
                $params[] = $time;
                break;
            case null:
                break;
        }
        if ($after instanceof JoinLinkId) {
            $where[]  = 'id < ?';
            $params[] = $after->value;
        }
        $rows  = $this->connection->fetchAllAssociative(sprintf('SELECT %s FROM %s WHERE %s ORDER BY id DESC', self::LINK_COLUMNS, $this->tables->link(), implode(' AND ', $where)) . ' ' . $this->limit($limit + 1), $params);
        $items = [];
        foreach ($rows as $row) {
            $link = $this->stored($row)?->link;
            if ($link instanceof JoinLinkSnapshot && $link->resource->equals($resource)) {
                $items[] = $link;
            }
        }
        $next = count($items) > $limit ? $items[$limit - 1]->id : null;

        return new LinkPage(array_slice($items, 0, $limit), $next);
    }

    /**
     * {@inheritDoc}
     */
    public function purgeClosed(DateTimeImmutable $before, int $limit): int
    {
        $time = DbalSql::time($before);
        $ids  = $this->connection->fetchFirstColumn(sprintf('SELECT id FROM %s WHERE (revoked_at IS NOT NULL AND revoked_at < ?) OR expires_at < ? ORDER BY id', $this->tables->link()) . ' ' . $this->limit($limit), [$time, $time]);

        return $this->delete(self::strings($ids));
    }

    /**
     * {@inheritDoc}
     */
    public function purgeResource(ResourceRef $resource, int $limit): int
    {
        $rows = $this->connection->fetchAllAssociative(sprintf('SELECT id, resource_type, resource_id FROM %s WHERE resource_type = ? AND resource_id = ? ORDER BY id', $this->tables->link()) . ' ' . $this->limit($limit), [$resource->type->value, $resource->id->value]);
        $ids  = [];
        foreach ($rows as $row) {
            if (($row['resource_type'] ?? null) === $resource->type->value && ($row['resource_id'] ?? null) === $resource->id->value) {
                $ids[] = $row['id'];
            }
        }
        $deleted = $this->delete(self::strings($ids));
        if (count($rows) < $limit) {
            $this->connection->executeStatement(sprintf('DELETE FROM %s WHERE resource_type = ? AND resource_id = ?', $this->tables->resourceLock()), [$resource->type->value, $resource->id->value]);
        }

        return $deleted;
    }

    /**
     * {@inheritDoc}
     */
    public function openIssuedBy(ActorRef $actor, DateTimeImmutable $now): array
    {
        $links = [];
        foreach ($this->connection->fetchAllAssociative(sprintf('SELECT %s FROM %s WHERE issued_by = ? AND revoked_at IS NULL AND expires_at > ? ORDER BY id', self::LINK_COLUMNS, $this->tables->link()), [$actor->value, DbalSql::time($now)]) as $row) {
            $link = $this->stored($row)?->link;
            if ($link instanceof JoinLinkSnapshot && $link->issuedBy instanceof ActorRef && $link->issuedBy->equals($actor)) {
                $links[] = $link;
            }
        }

        return $links;
    }

    /**
     * {@inheritDoc}
     */
    public function forgetActor(ActorRef $actor): int
    {
        $rows = (int) $this->connection->executeStatement(sprintf('DELETE FROM %s WHERE joiner_ref = ?', $this->tables->acceptance()), [$actor->value]);
        $rows += (int) $this->connection->executeStatement(sprintf('UPDATE %s SET issued_by = NULL, version = version + 1 WHERE issued_by = ?', $this->tables->link()), [$actor->value]);

        return $rows + (int) $this->connection->executeStatement(sprintf('UPDATE %s SET revoked_by = NULL, version = version + 1 WHERE revoked_by = ?', $this->tables->link()), [$actor->value]);
    }

    /**
     * {@inheritDoc}
     */
    public function exportActor(ActorRef $actor): ActorExport
    {
        $acceptances = [];
        foreach ($this->connection->fetchAllAssociative(sprintf('SELECT id, link_id, joiner_ref, outcome, accepted_at, state FROM %s WHERE joiner_ref = ? ORDER BY id', $this->tables->acceptance()), [$actor->value]) as $row) {
            $record = $this->acceptance($row);
            if ($record instanceof AcceptanceRecord && $record->joiner->equals($actor)) {
                $acceptances[] = $record;
            }
        }
        $issued = [];
        foreach ($this->connection->fetchAllAssociative(sprintf('SELECT %s FROM %s WHERE issued_by = ? ORDER BY id', self::LINK_COLUMNS, $this->tables->link()), [$actor->value]) as $row) {
            $link = $this->stored($row)?->link;
            if ($link instanceof JoinLinkSnapshot && $link->issuedBy instanceof ActorRef && $link->issuedBy->equals($actor)) {
                $issued[] = $link;
            }
        }

        return new ActorExport($acceptances, $issued);
    }

    /**
     * Deletes links and their acceptances.
     *
     * @param list<string> $ids
     */
    private function delete(array $ids): int
    {
        if ($ids === []) {
            return 0;
        }
        $this->connection->executeStatement(sprintf('DELETE FROM %s WHERE link_id IN (?)', $this->tables->acceptance()), [$ids], [ArrayParameterType::STRING]);

        return (int) $this->connection->executeStatement(sprintf('DELETE FROM %s WHERE id IN (?)', $this->tables->link()), [$ids], [ArrayParameterType::STRING]);
    }

    /**
     * `LIMIT n` (every supported platform).
     */
    private function limit(int $limit): string
    {
        return 'LIMIT ' . $limit;
    }

    /**
     * A link row, or null when a stored value no longer passes the value objects (never trusted blindly).
     *
     * @param array<string, mixed> $row
     */
    private function stored(array $row): ?StoredJoinLink
    {
        try {
            $issuedAt  = DbalSql::readTime($row['issued_at'] ?? null);
            $expiresAt = DbalSql::readTime($row['expires_at'] ?? null);
            if (!$issuedAt instanceof DateTimeImmutable || !$expiresAt instanceof DateTimeImmutable) {
                return null;
            }

            return new StoredJoinLink(new JoinLinkSnapshot(
                new JoinLinkId(self::text($row['id'] ?? null)),
                ResourceRef::of(self::text($row['resource_type'] ?? null), self::text($row['resource_id'] ?? null)),
                new GrantRole(self::text($row['role'] ?? null)),
                is_string($row['label'] ?? null) && $row['label'] !== '' ? new LinkLabel($row['label']) : null,
                new TokenHint(self::text($row['token_hint'] ?? null)),
                is_string($row['issued_by'] ?? null) ? new ActorRef($row['issued_by']) : null,
                $issuedAt,
                $expiresAt,
                is_numeric($row['max_uses'] ?? null) ? (int) $row['max_uses'] : null,
                is_numeric($row['uses'] ?? null) ? (int) $row['uses'] : 0,
                DbalSql::readTime($row['revoked_at'] ?? null),
                is_string($row['revoked_by'] ?? null) ? new ActorRef($row['revoked_by']) : null,
                is_string($row['revoke_reason'] ?? null) ? RevokeReason::tryFrom($row['revoke_reason']) : null,
                is_string($row['rotated_from'] ?? null) ? new JoinLinkId($row['rotated_from']) : null,
            ), new TokenHash(self::text($row['token_hash'] ?? null)));
        } catch (InvalidValueException) {
            return null;
        }
    }

    /**
     * An acceptance row, or null when a stored value no longer passes the value objects.
     *
     * @param array<string, mixed> $row
     */
    private function acceptance(array $row): ?AcceptanceRecord
    {
        $at      = DbalSql::readTime($row['accepted_at'] ?? null);
        $outcome = AcceptOutcome::tryFrom(self::text($row['outcome'] ?? null));
        $state   = AcceptanceState::tryFrom(self::text($row['state'] ?? null));
        if (!$at instanceof DateTimeImmutable || !$outcome instanceof AcceptOutcome || !$state instanceof AcceptanceState) {
            return null;
        }

        try {
            return new AcceptanceRecord(self::text($row['id'] ?? null), new JoinLinkId(self::text($row['link_id'] ?? null)), new ActorRef(self::text($row['joiner_ref'] ?? null)), $outcome, $at, $state);
        } catch (InvalidValueException) {
            return null;
        }
    }

    /**
     * A string column (empty when not a string: the value object then refuses it).
     */
    private static function text(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }

    /**
     * The string values of a column list.
     *
     * @param array<mixed> $values
     *
     * @return list<string>
     */
    private static function strings(array $values): array
    {
        $out = [];
        foreach ($values as $value) {
            if (is_string($value)) {
                $out[] = $value;
            }
        }

        return $out;
    }
}
