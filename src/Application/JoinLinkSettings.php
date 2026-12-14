<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Application;

use Nowo\JoinLinkKitBundle\Domain\Link\GrantMode;
use Nowo\JoinLinkKitBundle\Domain\Model\GrantRole;
use Nowo\JoinLinkKitBundle\Domain\Model\ResourceType;

use function max;
use function min;

/**
 * The processed configuration the operations need (contract section 15). Configuration only: safe to share between
 * requests in worker mode. A host may serve the runtime settings from `.env` or a database through
 * {@see JoinLinkKitSettingsProviderInterface} (REQ-RUNTIME-004); {@see self::withRuntime()} takes them from the provider,
 * clamps them and keeps the env-only ones from the configuration.
 */
final readonly class JoinLinkSettings
{
    /** Rows per purge batch (keyset). */
    public const PURGE_BATCH = 500;

    /**
     * Every env-style setting (REQ-RUNTIME-004 rule 5): key => [type, default, secret, env-only]. Env-only settings
     * (security controls and bootstrap switches) are never taken from a provider.
     *
     * @var array<string, array{type: string, default: bool|int|string|null, secret: bool, env_only: bool}>
     */
    public const SETTINGS = [
        'resource_types.<type>.default_expires_in' => ['type' => 'ISO 8601 duration', 'default' => 'P7D', 'secret' => false, 'env_only' => false],
        'resource_types.<type>.min_expires_in'     => ['type' => 'ISO 8601 duration', 'default' => 'PT5M', 'secret' => false, 'env_only' => false],
        'resource_types.<type>.max_expires_in'     => ['type' => 'ISO 8601 duration', 'default' => 'P90D', 'secret' => false, 'env_only' => false],
        'resource_types.<type>.max_uses_limit'     => ['type' => 'int', 'default' => 10000, 'secret' => false, 'env_only' => false],
        'resource_types.<type>.default_role'       => ['type' => 'string', 'default' => 'participant', 'secret' => false, 'env_only' => false],
        'limits.max_active_per_resource'           => ['type' => 'int', 'default' => 20, 'secret' => false, 'env_only' => false],
        'limits.list_page_size'                    => ['type' => 'int', 'default' => 50, 'secret' => false, 'env_only' => false],
        'retention.closed_days'                    => ['type' => 'int', 'default' => 30, 'secret' => false, 'env_only' => false],
        'security.recheck_issuer'                  => ['type' => 'bool', 'default' => true, 'secret' => false, 'env_only' => true],
        'security.redact_log_tokens'               => ['type' => 'bool', 'default' => true, 'secret' => false, 'env_only' => true],
        'transaction.grant_mode'                   => ['type' => 'string', 'default' => 'in_transaction', 'secret' => false, 'env_only' => true],
        'transaction.max_replays'                  => ['type' => 'int', 'default' => 3, 'secret' => false, 'env_only' => true],
        'transaction.conflict_status'              => ['type' => 'int', 'default' => 409, 'secret' => false, 'env_only' => true],
        'rate_limit.<limiter>.*'                   => ['type' => 'limiter', 'default' => null, 'secret' => false, 'env_only' => true],
        'rate_limit.ip_salt'                       => ['type' => 'string', 'default' => '%kernel.secret%', 'secret' => true, 'env_only' => true],
        'scheduler.enabled'                        => ['type' => 'bool', 'default' => false, 'secret' => false, 'env_only' => true],
        'scheduler.frequency'                      => ['type' => 'string', 'default' => '1 day', 'secret' => false, 'env_only' => true],
        'web.enabled'                              => ['type' => 'bool', 'default' => true, 'secret' => false, 'env_only' => true],
    ];

    /** Bounds of the runtime settings (the same as the configuration tree). */
    private const BOUNDS = ['active' => [1, 1000], 'page' => [1, 200], 'closed' => [0, 3650], 'uses' => [1, 1000000], 'seconds' => [60, 31104000]];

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
     * These settings with the runtime ones of `$runtime` (a provider's answer), clamped to the configuration bounds;
     * the env-only ones (`recheckIssuer`, `grantMode`) stay as configured. A type whose lifetimes are not ordered
     * (min <= default <= max) keeps its configured settings: a provider is never trusted (REQ-RUNTIME-004 rule 9).
     */
    public function withRuntime(self $runtime): self
    {
        $types = $this->types;
        foreach ($runtime->types as $name => $type) {
            $min = self::clamp($type->minExpiresIn, 'seconds');
            $max = self::clamp($type->maxExpiresIn, 'seconds');
            $def = self::clamp($type->defaultExpiresIn, 'seconds');
            if ($min <= $def && $def <= $max) {
                $types[$name] = new ResourceTypeSettings($type->defaultRole, $def, $min, $max, self::clamp($type->maxUsesLimit, 'uses'));
            }
        }

        return new self(
            $types,
            self::clamp($runtime->maxActivePerResource, 'active'),
            self::clamp($runtime->listPageSize, 'page'),
            self::clamp($runtime->closedDays, 'closed'),
            $this->recheckIssuer,
            $this->grantMode,
        );
    }

    /**
     * The settings of a type.
     */
    public function type(ResourceType $type): ResourceTypeSettings
    {
        return $this->types[$type->value] ?? new ResourceTypeSettings(new GrantRole('participant'));
    }

    /**
     * A value within the bounds of `$bound`.
     */
    private static function clamp(int $value, string $bound): int
    {
        return max(self::BOUNDS[$bound][0], min(self::BOUNDS[$bound][1], $value));
    }
}
