<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * A demo board (a group ride): the resource people join through a link. Only its owner manages its links.
 */
#[ORM\Entity]
#[ORM\Table(name: 'demo_board')]
class Board
{
    public function __construct(
        #[ORM\Id]
        #[ORM\Column(type: Types::STRING, length: 32)]
        public string $id,
        #[ORM\Column(type: Types::STRING, length: 120)]
        public string $title,
        #[ORM\Column(type: Types::STRING, length: 180)]
        public string $owner,
        #[ORM\Column(type: Types::INTEGER)]
        public int $capacity = 12,
    ) {
    }
}
