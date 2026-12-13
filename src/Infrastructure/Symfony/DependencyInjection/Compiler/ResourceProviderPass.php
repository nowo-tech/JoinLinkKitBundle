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
 * availability to AuthKit's mode when AuthKit's parameter exists (else those bridges are removed).
 */
final class ResourceProviderPass implements CompilerPassInterface
{
    /** The provider tag. */
    public const TAG = JoinResourceProviderInterface::TAG;

    /** Parameter: whether `web.registration_availability` was left to the default. */
    public const AVAILABILITY_DEFAULT = 'nowo_join_link_kit.registration_availability_default';

    /** AuthKit's registration mode parameter. */
    public const AUTH_KIT_MODE = 'nowo_auth_kit.registration_mode';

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
}
