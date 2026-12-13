<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Application;

use Nowo\JoinLinkKitBundle\Domain\Link\GrantMode;
use Nowo\JoinLinkKitBundle\Domain\Model\GrantRole;
use Nowo\JoinLinkKitBundle\Domain\Model\ResourceType;

/**
 * The processed configuration the operations need (contract section 15). Configuration only: safe to share between
 * requests in worker mode.
 */
final readonly class JoinLinkSettings
{
    /** Rows per purge batch (keyset). */
    public const PURGE_BATCH = 500;

    /**
     * @param array<string, ResourceTypeSettings> $types per resource type; a type without an entry gets the defaults
     * @param int $maxActivePerResource open links per resource (default 20)
     * @param int $listPageSize links per list page (default 50)
     * @param int $closedDays days a closed link (expired / revoked) is kept before the purge (default 30)
     * @param bool $recheckIssuer re-check the issuer's right at preview and accept (Q-JL-7)
     */
    public function __construct(
        private array $types = [],
        public int $maxActivePerResource = 20,
        public int $listPageSize = 50,
        public int $closedDays = 30,
        public bool $recheckIssuer = true,
        public GrantMode $grantMode = GrantMode::InTransaction,
    ) {
    }

    /**
     * The settings of a type.
     */
    public function type(ResourceType $type): ResourceTypeSettings
    {
        return $this->types[$type->value] ?? new ResourceTypeSettings(new GrantRole('participant'));
    }
}
