<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Application;

/**
 * Serves the runtime settings (REQ-RUNTIME-004): link lifetimes and use limits per resource type, the open-link cap, the
 * list page size and the retention of closed links. The default reads the bundle configuration; a host serves them
 * from `.env` or a database by aliasing this interface to its own service. Asked on every operation; the bundle clamps
 * every value and ignores the env-only settings (see {@see JoinLinkSettings::SETTINGS}).
 */
interface JoinLinkKitSettingsProviderInterface
{
    /**
     * The current settings.
     */
    public function settings(): JoinLinkSettings;
}
