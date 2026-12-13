<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Infrastructure\Dbal;

/**
 * The bundle's table names with the configured prefix (`doctrine.table_prefix`, default `nowo_`, REQ-ORM-002). The
 * DBAL store and the Doctrine mapping listener both use it, so the prefix is never dead configuration.
 */
final readonly class TableNames
{
    /** Base name of the links. */
    public const LINK = 'join_link';

    /** Base name of the acceptances. */
    public const ACCEPTANCE = 'join_link_acceptance';

    /** Base name of the per-resource lock rows (Q-JL-11). */
    public const RESOURCE_LOCK = 'join_link_resource_lock';

    /**
     * @param string $prefix `^[a-z][a-z0-9_]{0,15}$` or empty (checked by the configuration)
     */
    public function __construct(public string $prefix = 'nowo_')
    {
    }

    /**
     * The prefixed link table.
     */
    public function link(): string
    {
        return $this->prefix . self::LINK;
    }

    /**
     * The prefixed acceptance table.
     */
    public function acceptance(): string
    {
        return $this->prefix . self::ACCEPTANCE;
    }

    /**
     * The prefixed lock-row table.
     */
    public function resourceLock(): string
    {
        return $this->prefix . self::RESOURCE_LOCK;
    }
}
