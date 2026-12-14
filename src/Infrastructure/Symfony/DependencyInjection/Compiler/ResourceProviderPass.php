<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Infrastructure\Symfony\DependencyInjection\Compiler;

use Nowo\AuditKitBundle\ActionLog\ActionLogRecorderInterface;
use Nowo\JoinLinkKitBundle\Application\ProviderRegistry;
use Nowo\JoinLinkKitBundle\Bridge\AuditKit\AuditKitJoinLinkAuditSink;
use Nowo\JoinLinkKitBundle\Bridge\AuthKit\AuthKitRegistrationAvailability;
use Nowo\JoinLinkKitBundle\Domain\Port\JoinLinkAuditSinkInterface;
use Nowo\JoinLinkKitBundle\Domain\Port\JoinRegistrationAvailabilityInterface;
use Nowo\JoinLinkKitBundle\Domain\Port\JoinResourceProviderInterface;
use Nowo\JoinLinkKitBundle\Infrastructure\Symfony\Web\WebOptions;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\Compiler\ServiceLocatorTagPass;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Exception\InvalidArgumentException;
use Symfony\Component\DependencyInjection\Reference;

use function array_keys;
use function is_array;
use function is_string;
use function ksort;
use function preg_match;
use function sprintf;

/**
 * Collects the resource providers when the container is compiled (tag `nowo_join_link_kit.resource_provider` with a
 * `type`, or `#[AsJoinResourceProvider(type: ...)]`): valid and unique types, a lazy service locator for the registry.
 * Also switches the audit sink to the AuditKit bridge when the AuditKit recorder service exists, and the registration
 * availability to AuthKit's mode when AuthKit's parameter exists (else those bridges are removed), and fills the
 * sign-in / sign-up routes of the join pages left null with AuthKit's (the default profile's route names). It runs once
 * every extension is loaded, so the result does not depend on the order of the bundles in `config/bundles.php`.
 */
final class ResourceProviderPass implements CompilerPassInterface
{
    /** The provider tag. */
    public const TAG = JoinResourceProviderInterface::TAG;

    /** Parameter: whether `web.registration_availability` was left to the default. */
    public const AVAILABILITY_DEFAULT = 'nowo_join_link_kit.registration_availability_default';

    /** AuthKit's registration mode parameter. */
    public const AUTH_KIT_MODE = 'nowo_auth_kit.registration_mode';

    /** AuthKit's configuration alias. */
    public const AUTH_KIT_EXTENSION = 'nowo_auth_kit';

    /** AuthKit's default sign-in route name. */
    public const AUTH_KIT_LOGIN_ROUTE = 'nowo_auth_kit_login';

    /** AuthKit's default sign-up route name. */
    public const AUTH_KIT_REGISTER_ROUTE = 'nowo_auth_kit_register';

    /**
     * {@inheritDoc}
     */
    public function process(ContainerBuilder $container): void
    {
        $this->bridges($container);
        if (!$container->hasDefinition(ProviderRegistry::class)) {
            return;
        }
        $services = [];
        foreach ($container->findTaggedServiceIds(self::TAG) as $id => $tags) {
            foreach ($tags as $tag) {
                $type = is_array($tag) ? ($tag['type'] ?? null) : null;
                if (!is_string($type) || preg_match('/\A[a-z][a-z0-9_]{0,31}\z/D', $type) !== 1) {
                    throw new InvalidArgumentException(sprintf('Join resource provider "%s": the tag "%s" needs a "type" matching [a-z][a-z0-9_]{0,31} (use #[AsJoinResourceProvider(type: ...)]).', $id, self::TAG));
                }
                if (isset($services[$type])) {
                    throw new InvalidArgumentException(sprintf('Join resource type "%s" is registered twice.', $type));
                }
                $services[$type] = new Reference($id);
            }
        }
        ksort($services);
        $container->getDefinition(ProviderRegistry::class)
            ->setArgument(0, ServiceLocatorTagPass::register($container, $services))
            ->setArgument(1, array_keys($services));
    }

    /**
     * AuditKit and AuthKit bridges.
     */
    private function bridges(ContainerBuilder $container): void
    {
        if ($container->hasDefinition(AuditKitJoinLinkAuditSink::class)) {
            if ($container->has(ActionLogRecorderInterface::class)) {
                $container->setAlias(JoinLinkAuditSinkInterface::class, AuditKitJoinLinkAuditSink::class);
            } else {
                $container->removeDefinition(AuditKitJoinLinkAuditSink::class);
            }
        }
        $this->authKitRoutes($container);
        if (!$container->hasDefinition(AuthKitRegistrationAvailability::class)) {
            return;
        }
        if (!$container->hasParameter(self::AUTH_KIT_MODE) || !is_string($container->getParameter(self::AUTH_KIT_MODE))) {
            $container->removeDefinition(AuthKitRegistrationAvailability::class);

            return;
        }
        if ($container->hasParameter(self::AVAILABILITY_DEFAULT) && $container->getParameter(self::AVAILABILITY_DEFAULT) === true) {
            $container->setAlias(JoinRegistrationAvailabilityInterface::class, AuthKitRegistrationAvailability::class);
        }
    }

    /**
     * The sign-in (argument 1) and sign-up (argument 2) routes of {@see WebOptions} left null: AuthKit's when AuthKit is
     * registered (its extension or its registration mode parameter), named as its default profile names them.
     */
    private function authKitRoutes(ContainerBuilder $container): void
    {
        if (!$container->hasDefinition(WebOptions::class)) {
            return;
        }
        if (!$container->hasExtension(self::AUTH_KIT_EXTENSION) && !$container->hasParameter(self::AUTH_KIT_MODE)) {
            return;
        }
        $options = $container->getDefinition(WebOptions::class);
        foreach ([1 => ['login', self::AUTH_KIT_LOGIN_ROUTE], 2 => ['register', self::AUTH_KIT_REGISTER_ROUTE]] as $index => [$route, $default]) {
            if ($options->getArgument($index) === null) {
                $options->replaceArgument($index, self::authKitRouteName($container, $route) ?? $default);
            }
        }
    }

    /**
     * The name AuthKit's default profile gives a route (`nowo_auth_kit.profiles.<default>.routes.<route>.name`), if set.
     */
    private static function authKitRouteName(ContainerBuilder $container, string $route): ?string
    {
        if (!$container->hasParameter('nowo_auth_kit.default_profile') || !$container->hasParameter('nowo_auth_kit.profiles')) {
            return null;
        }
        $default  = $container->getParameter('nowo_auth_kit.default_profile');
        $profiles = $container->getParameter('nowo_auth_kit.profiles');
        if (!is_string($default) || !is_array($profiles)) {
            return null;
        }
        $profile = $profiles[$default] ?? null;
        $name    = is_array($profile) && is_array($profile['routes'] ?? null) && is_array($profile['routes'][$route] ?? null) ? ($profile['routes'][$route]['name'] ?? null) : null;

        return is_string($name) && $name !== '' ? $name : null;
    }
}
