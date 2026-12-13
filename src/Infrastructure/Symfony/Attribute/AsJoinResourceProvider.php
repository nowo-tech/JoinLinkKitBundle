<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Infrastructure\Symfony\Attribute;

use Attribute;
use Nowo\JoinLinkKitBundle\Domain\Port\JoinResourceProviderInterface;

/**
 * Registers a service as the provider of a resource type (tag `nowo_join_link_kit.resource_provider` with `type`).
 * Implementations of {@see JoinResourceProviderInterface} are also autoconfigured without it; the attribute only makes
 * the type explicit at compile time.
 */
#[Attribute(Attribute::TARGET_CLASS)]
final readonly class AsJoinResourceProvider
{
    /**
     * @param string $type the resource type (`[a-z][a-z0-9_]{0,31}`)
     */
    public function __construct(public string $type)
    {
    }
}
