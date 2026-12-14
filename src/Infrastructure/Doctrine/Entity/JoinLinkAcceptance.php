<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Infrastructure\Doctrine\Entity;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use Nowo\JoinLinkKitBundle\Infrastructure\Dbal\DbalJoinLinkStore;

/**
 * Read-only mapping of `<prefix>join_link_acceptance` (unique per link and joiner; deleted with its link). Written
 * through DBAL only ({@see DbalJoinLinkStore}); XML twin in `Resources/config/doctrine`.
 */
#[ORM\Entity(readOnly: true)]
#[ORM\Table(name: 'join_link_acceptance')]
#[ORM\UniqueConstraint(name: 'join_link_acceptance_uniq', columns: ['link_id', 'joiner_ref'])]
#[ORM\Index(name: 'join_link_acceptance_joiner_idx', columns: ['joiner_ref'])]
class JoinLinkAcceptance
{
    /**
     * Mapping only; rows come from DBAL.
     */
    public function __construct(
        #[ORM\Id]
        #[ORM\Column(name: 'id', type: 'string', length: 36)]
        public readonly string $id,
        #[ORM\ManyToOne(targetEntity: JoinLink::class)]
        #[ORM\JoinColumn(name: 'link_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
        public readonly JoinLink $link,
        #[ORM\Column(name: 'joiner_ref', type: 'string', length: 190)]
        public readonly string $joinerRef,
        #[ORM\Column(name: 'outcome', type: 'string', length: 16)]
        public readonly string $outcome,
        #[ORM\Column(name: 'accepted_at', type: 'datetime_immutable')]
        public readonly DateTimeImmutable $acceptedAt,
        #[ORM\Column(name: 'state', type: 'string', length: 16, options: ['default' => 'joined'])]
        public readonly string $state = 'joined',
    ) {
    }
}
