<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Infrastructure\Symfony\Web;

use Nowo\JoinLinkKitBundle\Domain\Model\JoinToken;
use Nowo\JoinLinkKitBundle\Domain\Port\JoinUrlGeneratorInterface;
use Nowo\JoinLinkKitBundle\Infrastructure\Symfony\Routing\JoinLinkRouteLoader;
use SensitiveParameter;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * The absolute URL of the bundle's open route (`/j/{token}`), from the router's request context (configure
 * `router.request_context.*` for console and Messenger callers).
 */
final readonly class RouterJoinUrlGenerator implements JoinUrlGeneratorInterface
{
    /**
     * Builds the generator.
     */
    public function __construct(private UrlGeneratorInterface $router)
    {
    }

    /**
     * {@inheritDoc}
     */
    public function url(#[SensitiveParameter] JoinToken $token): string
    {
        return $this->router->generate(JoinLinkRouteLoader::OPEN, ['token' => $token->reveal()], UrlGeneratorInterface::ABSOLUTE_URL);
    }
}
