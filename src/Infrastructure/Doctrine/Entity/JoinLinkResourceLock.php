<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Infrastructure\Doctrine\Entity;

use Doctrine\ORM\Mapping as ORM;
use Nowo\JoinLinkKitBundle\Infrastructure\Dbal\DbalJoinLinkStore;

/**
 * Read-only mapping of `<prefix>join_link_resource_lock`: one tiny row per resource, locked while links are issued or
 * rotated so the open-link cap is exact (Q-JL-11). Written through DBAL only ({@see DbalJoinLinkStore}).
 */
#[ORM\Entity(readOnly: true)]
#[ORM\Table(name: 'join_link_resource_lock')]
class JoinLinkResourceLock
{
    /**
     * Mapping only; rows come from DBAL.
     */
    public function __construct(
        #[ORM\Id]
        #[ORM\Column(name: 'resource_type', type: 'string', length: 32)]
        public readonly string $resourceType,
        #[ORM\Id]
        #[ORM\Column(name: 'resource_id', type: 'string', length: 128)]
        public readonly string $resourceId,
        #[ORM\Column(name: 'version', type: 'integer', options: ['default' => 0])]
        public readonly int $version,
    ) {
    }
}
