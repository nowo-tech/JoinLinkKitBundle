<?php

declare(strict_types=1);

namespace App\Join;

use Doctrine\DBAL\Connection;

use function is_array;
use function is_string;

/**
 * Reads and writes the demo boards on the default connection: the same connection as the bundle's write unit, so a
 * grant commits together with the claimed use (grant_mode in_transaction).
 */
final readonly class Boards
{
    public const array DEMO = [
        'saturday-ride' => ['Saturday ride', 'alice'],
        'sunday-ride'   => ['Sunday ride', 'bob'],
    ];

    public function __construct(private Connection $connection)
    {
    }

    /**
     * @return array{id: string, title: string, owner: string, capacity: int}|null
     */
    public function find(string $id): ?array
    {
        $row = $this->connection->fetchAssociative('SELECT id, title, owner, capacity FROM demo_board WHERE id = ?', [$id]);
        if (!is_array($row) || !is_string($row['id']) || $row['id'] !== $id || !is_string($row['title']) || !is_string($row['owner'])) {
            return null;
        }

        return ['id' => $row['id'], 'title' => $row['title'], 'owner' => $row['owner'], 'capacity' => (int) $row['capacity']];
    }

    /**
     * @return list<array{id: string, title: string, owner: string, capacity: int}>
     */
    public function all(): array
    {
        $boards = [];
        foreach ($this->connection->fetchFirstColumn('SELECT id FROM demo_board ORDER BY title') as $id) {
            $board = is_string($id) ? $this->find($id) : null;
            if ($board !== null) {
                $boards[] = $board;
            }
        }

        return $boards;
    }

    /**
     * @return list<array{member: string, role: string}>
     */
    public function members(string $id): array
    {
        $members = [];
        foreach ($this->connection->fetchAllAssociative('SELECT member, role FROM demo_board_member WHERE board_id = ? ORDER BY id', [$id]) as $row) {
            if (is_string($row['member']) && is_string($row['role'])) {
                $members[] = ['member' => $row['member'], 'role' => $row['role']];
            }
        }

        return $members;
    }

    public function isMember(string $id, string $member): bool
    {
        $found = $this->connection->fetchOne('SELECT member FROM demo_board_member WHERE board_id = ? AND member = ?', [$id, $member]);

        // Exact re-check: the column collation may fold case or trailing spaces.
        return $found === $member;
    }

    /**
     * Adds a member; false when the unique pair already exists (a concurrent join of the same person).
     */
    public function addMember(string $id, string $member, string $role): bool
    {
        if ($this->isMember($id, $member)) {
            return false;
        }
        $this->connection->insert('demo_board_member', ['board_id' => $id, 'member' => $member, 'role' => $role]);

        return true;
    }

    /**
     * Removes every member who is not the owner of the board (the e2e run starts from the installed state).
     */
    public function reset(): int
    {
        return (int) $this->connection->executeStatement('DELETE FROM demo_board_member WHERE member <> (SELECT owner FROM demo_board WHERE demo_board.id = demo_board_member.board_id)');
    }

    /**
     * Creates the two demo boards with their owners as members (idempotent).
     */
    public function install(): int
    {
        $created = 0;
        foreach (self::DEMO as $id => [$title, $owner]) {
            if ($this->find($id) === null) {
                $this->connection->insert('demo_board', ['id' => $id, 'title' => $title, 'owner' => $owner, 'capacity' => 12]);
                ++$created;
            }
            $this->addMember($id, $owner, 'owner');
        }

        return $created;
    }
}
