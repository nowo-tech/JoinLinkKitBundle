<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Infrastructure\Symfony\Twig;

use Nowo\JoinLinkKitBundle\Infrastructure\Symfony\Routing\JoinLinkRouteLoader;
use Nowo\JoinLinkKitBundle\Infrastructure\Symfony\Web\PendingJoin;
use Nowo\JoinLinkKitBundle\Infrastructure\Symfony\Web\PendingJoinStore;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * `nowo_join_link_pending_path()`: the path of the join page while the session holds a join in progress, else null.
 * A host shows a "continue joining" banner on its landing page with it (sign-ins that ignore the saved target, contract
 * section 2). Reads the current request on every call.
 */
final class JoinLinkTwigExtension extends AbstractExtension
{
    /**
     * Builds the extension.
     */
    public function __construct(private readonly RequestStack $requests, private readonly PendingJoinStore $pending, private readonly UrlGeneratorInterface $router)
    {
    }

    /**
     * {@inheritDoc}
     */
    public function getFunctions(): array
    {
        return [new TwigFunction('nowo_join_link_pending_path', $this->pendingPath(...))];
    }

    /**
     * The join page path, or null.
     */
    public function pendingPath(): ?string
    {
        $request = $this->requests->getCurrentRequest();
        if (!$request instanceof Request || !$this->pending->get($request) instanceof PendingJoin) {
            return null;
        }

        return $this->router->generate(JoinLinkRouteLoader::SHOW);
    }
}
