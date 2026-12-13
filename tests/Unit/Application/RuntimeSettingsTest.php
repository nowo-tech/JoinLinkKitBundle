<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Tests\Unit\Application;

use Nowo\JoinLinkKitBundle\Application\ConfiguredJoinLinkSettingsProvider;
use Nowo\JoinLinkKitBundle\Application\JoinLinkSettings;
use Nowo\JoinLinkKitBundle\Application\ResourceTypeSettings;
use Nowo\JoinLinkKitBundle\Domain\Link\GrantMode;
use Nowo\JoinLinkKitBundle\Domain\Model\GrantRole;
use Nowo\JoinLinkKitBundle\Domain\Model\ResourceType;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * REQ-RUNTIME-004: runtime settings from a provider are clamped, unordered lifetimes are refused and the env-only
 * settings stay as configured.
 */
final class RuntimeSettingsTest extends TestCase
{
    #[Test]
    public function theConfiguredProviderAnswersTheConfiguration(): void
    {
        $settings = new JoinLinkSettings();
        self::assertSame($settings, (new ConfiguredJoinLinkSettingsProvider($settings))->settings());
        self::assertArrayHasKey('retention.closed_days', JoinLinkSettings::SETTINGS);
    }

    #[Test]
    public function runtimeValuesAreClampedAndEnvOnlyOnesIgnored(): void
    {
        $base    = new JoinLinkSettings(['board' => new ResourceTypeSettings(new GrantRole('participant'))], 20, 50, 30, true, GrantMode::InTransaction);
        $runtime = new JoinLinkSettings(
            [
                'board' => new ResourceTypeSettings(new GrantRole('editor'), 3600, 1, 99999999, 0),
                'plan'  => new ResourceTypeSettings(new GrantRole('participant'), 60, 600, 7200),
            ],
            5000,
            0,
            -4,
            false,
            GrantMode::AfterCommit,
        );
        $merged = $base->withRuntime($runtime);

        self::assertSame(1000, $merged->maxActivePerResource);
        self::assertSame(1, $merged->listPageSize);
        self::assertSame(0, $merged->closedDays);
        self::assertTrue($merged->recheckIssuer, 'env-only');
        self::assertSame(GrantMode::InTransaction, $merged->grantMode, 'env-only');
        $board = $merged->type(new ResourceType('board'));
        self::assertSame('editor', $board->defaultRole->value);
        self::assertSame(60, $board->minExpiresIn);
        self::assertSame(31104000, $board->maxExpiresIn);
        self::assertSame(1, $board->maxUsesLimit);
        // Default (60 s) below the minimum (600 s): the provider's type is refused, the defaults apply.
        self::assertSame(604800, $merged->type(new ResourceType('plan'))->defaultExpiresIn);
    }
}
