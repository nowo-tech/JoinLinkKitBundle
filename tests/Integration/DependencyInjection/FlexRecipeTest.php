<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Tests\Integration\DependencyInjection;

use Nowo\JoinLinkKitBundle\Infrastructure\Symfony\DependencyInjection\ConfigurationTree;
use Nowo\JoinLinkKitBundle\Infrastructure\Symfony\Routing\JoinLinkRouteLoader;
use Nowo\JoinLinkKitBundle\NowoJoinLinkKitBundle;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Builder\TreeBuilder;
use Symfony\Component\Config\Definition\Processor;
use Symfony\Component\Yaml\Yaml;

use function dirname;
use function file_get_contents;
use function is_array;
use function json_decode;

use const JSON_THROW_ON_ERROR;

/**
 * REQ-RECIPE-001: the Flex recipe in `.symfony/recipe/` registers the bundle, copies a configuration the strict tree
 * accepts and a routes import the bundle's loader serves, and prints the next steps.
 */
final class FlexRecipeTest extends TestCase
{
    private const RECIPE = '/.symfony/recipe/nowo-tech/join-link-kit-bundle/0.1';

    #[Test]
    public function theManifestRegistersTheBundleAndCopiesTheConfiguration(): void
    {
        $manifest = json_decode((string) file_get_contents(self::dir() . '/manifest.json'), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($manifest);
        self::assertIsArray($manifest['bundles'] ?? null);
        self::assertSame(['all'], $manifest['bundles'][NowoJoinLinkKitBundle::class] ?? null);
        self::assertSame(['config/' => '%CONFIG_DIR%/'], $manifest['copy-from-recipe'] ?? null);
        self::assertFileExists(self::dir() . '/post-install.txt');
    }

    #[Test]
    public function theCopiedConfigurationIsValid(): void
    {
        $config = Yaml::parseFile(self::dir() . '/config/packages/nowo_join_link_kit.yaml');
        self::assertIsArray($config);
        self::assertIsArray($config[NowoJoinLinkKitBundle::ALIAS] ?? null);
        $tree = new TreeBuilder(NowoJoinLinkKitBundle::ALIAS);
        ConfigurationTree::define($tree->getRootNode());
        $processed = (new Processor())->process($tree->buildTree(), [$config[NowoJoinLinkKitBundle::ALIAS]]);
        $web       = $processed['web'] ?? null;
        self::assertIsArray($web);
        self::assertTrue($web['enabled']);
        self::assertSame('/j', $web['path_prefix']);
        self::assertNull($web['login_route'], 'AuthKit is detected, not hard-coded');
    }

    #[Test]
    public function theCopiedRoutesImportTheBundleLoader(): void
    {
        $routes = Yaml::parseFile(self::dir() . '/config/routes/nowo_join_link_kit.yaml');
        self::assertIsArray($routes);
        $import = $routes[NowoJoinLinkKitBundle::ALIAS] ?? null;
        self::assertTrue(is_array($import));
        self::assertSame('.', $import['resource']);
        self::assertSame(JoinLinkRouteLoader::TYPE, $import['type'] ?? null);
        self::assertTrue((new JoinLinkRouteLoader('/j', 'test'))->supports('.', JoinLinkRouteLoader::TYPE));
    }

    private static function dir(): string
    {
        return dirname(__DIR__, 3) . self::RECIPE;
    }
}
