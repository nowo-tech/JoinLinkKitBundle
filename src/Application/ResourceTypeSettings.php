<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Application;

use Nowo\JoinLinkKitBundle\Domain\Model\GrantRole;

/**
 * Settings of one resource type (`resource_types.<type>`, contract section 15): default role, lifetime bounds in
 * seconds, highest `maxUses`.
 */
final readonly class ResourceTypeSettings
{
    /**
     * @param int $defaultExpiresIn seconds (default 7 days)
     * @param int $minExpiresIn seconds (default 5 minutes)
     * @param int $maxExpiresIn seconds (default 90 days)
     * @param int $maxUsesLimit highest `maxUses` (default 10 000)
     */
    public function __construct(
        public GrantRole $defaultRole,
        public int $defaultExpiresIn = 604800,
        public int $minExpiresIn = 300,
        public int $maxExpiresIn = 7776000,
        public int $maxUsesLimit = 10000,
    ) {
    }
}
