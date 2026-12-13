<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Application;

/**
 * The default settings provider: the bundle configuration (`nowo_join_link_kit.*`), unchanged.
 */
final readonly class ConfiguredJoinLinkSettingsProvider implements JoinLinkKitSettingsProviderInterface
{
    /**
     * Builds the provider.
     */
    public function __construct(private JoinLinkSettings $settings)
    {
    }

    /**
     * {@inheritDoc}
     */
    public function settings(): JoinLinkSettings
    {
        return $this->settings;
    }
}
