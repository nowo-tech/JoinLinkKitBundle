<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * A member of a demo board. The unique (board, member) pair makes the provider's grant idempotent under races.
 */
#[ORM\Entity]
#[ORM\Table(name: 'demo_board_member')]
#[ORM\UniqueConstraint(name: 'uniq_demo_board_member', columns: ['board_id', 'member'])]
class BoardMember
{
    public function __construct(
        #[ORM\Id]
        #[ORM\GeneratedValue]
        #[ORM\Column(type: Types::INTEGER)]
        public ?int $id,
        #[ORM\Column(name: 'board_id', type: Types::STRING, length: 32)]
        public string $boardId,
        #[ORM\Column(type: Types::STRING, length: 180)]
        public string $member,
        #[ORM\Column(type: Types::STRING, length: 32)]
        public string $role,
    ) {
    }
}
