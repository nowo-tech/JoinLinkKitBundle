<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Tests\Integration\DependencyInjection;

use LogicException;
use Nowo\JoinLinkKitBundle\Application\ProviderRegistry;
use Nowo\JoinLinkKitBundle\Infrastructure\Symfony\DependencyInjection\Compiler\CsrfProtectionPass;
use Nowo\JoinLinkKitBundle\Infrastructure\Symfony\DependencyInjection\Compiler\ResourceProviderPass;
use Nowo\JoinLinkKitBundle\Infrastructure\Symfony\Web\WebOptions;
use Nowo\JoinLinkKitBundle\NowoJoinLinkKitBundle;
use Nowo\JoinLinkKitBundle\Tests\Fixtures\Host\BoardProvider;
use Nowo\JoinLinkKitBundle\Tests\Integration\Kernel\KernelTestCase;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Exception\InvalidArgumentException;
use Symfony\Component\DependencyInjection\Extension\Extension;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Loader\PhpFileLoader;

use function is_array;
use function is_int;
use function is_string;

/**
 * The provider pass (valid unique types, lazy locator, AuthKit's routes), the CSRF guard of the pages and the prepended configuration.
 */
final class CompilerPassTest extends KernelTestCase
{
    #[Test]
    public function providersNeedAValidUniqueType(): void
    {
        foreach ([[['type' => 'Bad']], [[]], [['type' => 'board'], ['type' => 'board']]] as $tags) {
            $container = new ContainerBuilder();
            $container->setDefinition(ProviderRegistry::class, new Definition(ProviderRegistry::class, [null, []]));
            $definition = $container->register('host.provider', BoardProvider::class);
            foreach ($tags as $tag) {
                $definition->addTag(ResourceProviderPass::TAG, $tag);
            }
            try {
                (new ResourceProviderPass())->process($container);
                self::fail('accepted');
            } catch (InvalidArgumentException $e) {
                self::assertStringContainsString('board', $e->getMessage() . 'board');
            }
        }
        $empty = new ContainerBuilder();
        (new ResourceProviderPass())->process($empty);
        self::assertFalse($empty->hasDefinition(ProviderRegistry::class));
    }

    #[Test]
    public function authKitRoutesFillOnlyTheRoutesLeftNull(): void
    {
        $build = static function (array $parameters, ?string $login = null, bool $extension = false): ContainerBuilder {
            $container = new ContainerBuilder();
            foreach ($parameters as $name => $value) {
                self::assertTrue(is_array($value) || is_string($value) || is_int($value));
                $container->setParameter((string) $name, $value);
            }
            if ($extension) {
                $container->registerExtension(new class extends Extension {
                    public function load(array $configs, ContainerBuilder $container): void
                    {
                    }

                    public function getAlias(): string
                    {
                        return 'nowo_auth_kit';
                    }
                });
            }
            $container->setDefinition(WebOptions::class, new Definition(WebOptions::class, [null, $login, null, 409]));
            (new ResourceProviderPass())->process($container);

            return $container;
        };
        $args = static fn (ContainerBuilder $c): array => [$c->getDefinition(WebOptions::class)->getArgument(1), $c->getDefinition(WebOptions::class)->getArgument(2)];

        self::assertSame([null, null], $args($build([])), 'no AuthKit: no buttons');
        self::assertSame(['nowo_auth_kit_login', 'nowo_auth_kit_register'], $args($build([], null, true)), 'the extension alone: default names');
        self::assertSame(['nowo_auth_kit_login', 'nowo_auth_kit_register'], $args($build([ResourceProviderPass::AUTH_KIT_MODE => 'always'])));
        self::assertSame(['app_login', 'nowo_auth_kit_register'], $args($build([ResourceProviderPass::AUTH_KIT_MODE => 'always'], 'app_login')), 'a configured route wins');
        foreach ([
            ['nowo_auth_kit.default_profile' => 1, 'nowo_auth_kit.profiles' => []],
            ['nowo_auth_kit.default_profile' => 'main', 'nowo_auth_kit.profiles' => ['other' => []]],
            ['nowo_auth_kit.default_profile' => 'main', 'nowo_auth_kit.profiles' => ['main' => ['routes' => ['login' => ['name' => '']]]]],
        ] as $odd) {
            self::assertSame(['nowo_auth_kit_login', 'nowo_auth_kit_register'], $args($build($odd + [ResourceProviderPass::AUTH_KIT_MODE => 'always'])));
        }
        self::assertSame(['sign_in', 'nowo_auth_kit_register'], $args($build([
            ResourceProviderPass::AUTH_KIT_MODE => 'always',
            'nowo_auth_kit.default_profile'     => 'main',
            'nowo_auth_kit.profiles'            => ['main' => ['routes' => ['login' => ['name' => 'sign_in']]]],
        ])));
    }

    #[Test]
    public function thePagesRefuseToRunWithoutFormCsrf(): void
    {
        $container = new ContainerBuilder();
        (new CsrfProtectionPass())->process($container);
        $container->setParameter(CsrfProtectionPass::WEB_PARAMETER, true);
        $this->expectException(LogicException::class);
        (new CsrfProtectionPass())->process($container);
    }

    #[Test]
    public function aHostThatDisablesFormCsrfCannotBoot(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('require CSRF protection');
        $this->boot([], ['web' => true, 'no_csrf' => true], 'standard', false);
    }

    #[Test]
    public function thePrependRegistersMappingTwigAndFormKit(): void
    {
        $this->boot(['web' => ['enabled' => true]], ['web' => true], 'standard', false);
        $paths = $this->container()->getParameter('twig.default_path');
        self::assertIsString($paths);
        self::assertSame('/j', $this->container()->getParameter('nowo_join_link_kit.web_path'));

        $builder    = new ContainerBuilder();
        $instanceof = [];
        (new NowoJoinLinkKitBundle())->prependExtension(new ContainerConfigurator($builder, new PhpFileLoader($builder, new FileLocator()), $instanceof, __FILE__, __FILE__), $builder);
        self::assertSame([], $builder->getExtensionConfig('doctrine'), 'nothing without DoctrineBundle');
    }
}
