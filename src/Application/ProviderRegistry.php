<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Application;

use Nowo\JoinLinkKitBundle\Domain\Model\ResourceType;
use Nowo\JoinLinkKitBundle\Domain\Port\JoinResourceProviderInterface;
use Psr\Container\ContainerInterface;

use function in_array;

/**
 * The registered providers by resource type (lazy service locator, built when the container is compiled).
 */
final readonly class ProviderRegistry
{
    /**
     * @param ContainerInterface $providers resource type => provider
     * @param list<string> $types the registered types
     */
    public function __construct(private ContainerInterface $providers, private array $types)
    {
    }

    /**
     * The provider of the type, or null when none is registered.
     */
    public function find(ResourceType $type): ?JoinResourceProviderInterface
    {
        if (!in_array($type->value, $this->types, true)) {
            return null;
        }
        $provider = $this->providers->get($type->value);

        return $provider instanceof JoinResourceProviderInterface && $provider->type()->equals($type) ? $provider : null;
    }

    /**
     * The registered types.
     *
     * @return list<string>
     */
    public function types(): array
    {
        return $this->types;
    }
}
