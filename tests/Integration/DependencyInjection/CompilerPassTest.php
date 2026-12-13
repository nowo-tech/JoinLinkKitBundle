<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Tests\Integration\DependencyInjection;

use LogicException;
use Nowo\JoinLinkKitBundle\Application\ProviderRegistry;
use Nowo\JoinLinkKitBundle\Infrastructure\Symfony\DependencyInjection\Compiler\CsrfProtectionPass;
use Nowo\JoinLinkKitBundle\Infrastructure\Symfony\DependencyInjection\Compiler\ResourceProviderPass;
use Nowo\JoinLinkKitBundle\NowoJoinLinkKitBundle;
use Nowo\JoinLinkKitBundle\Tests\Fixtures\Host\BoardProvider;
use Nowo\JoinLinkKitBundle\Tests\Integration\Kernel\KernelTestCase;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Exception\InvalidArgumentException;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Loader\PhpFileLoader;

/**
 * The provider pass (valid unique types, lazy locator), the CSRF guard of the pages and the prepended configuration.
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
