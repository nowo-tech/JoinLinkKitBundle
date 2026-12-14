<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Tests\Fixtures\AuthKit;

use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

/**
 * A stand-in for AuthKit (not a dev dependency): an extension `nowo_auth_kit` that sets the parameters AuthKit sets
 * (registration mode, default profile, profiles with their route names). The sign-up route of its default profile is
 * renamed to `host_sign_up`, as a host may do.
 */
final class FakeAuthKitBundle extends AbstractBundle
{
    protected string $extensionAlias = 'nowo_auth_kit';

    public function getPath(): string
    {
        return __DIR__;
    }

    /**
     * @param array<string, mixed> $config
     */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $builder->setParameter('nowo_auth_kit.registration_mode', 'always');
        $builder->setParameter('nowo_auth_kit.default_profile', 'main');
        $builder->setParameter('nowo_auth_kit.profiles', ['main' => ['routes' => [
            'login'    => ['path' => '/auth/login', 'name' => 'nowo_auth_kit_login'],
            'register' => ['path' => '/auth/sign-up', 'name' => 'host_sign_up'],
        ]]]);
    }
}
