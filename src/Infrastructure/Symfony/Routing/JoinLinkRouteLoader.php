<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Infrastructure\Symfony\Routing;

use Nowo\JoinLinkKitBundle\Infrastructure\Symfony\Controller\JoinPageController;
use Symfony\Component\Config\Loader\Loader;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;

/**
 * The routes of the public join pages (contract section 11.1) under `web.path_prefix` (default `/j`): open
 * (`GET /j/{token}`), show (`GET /j`) and accept (`POST /j/accept`). Import it with `resource: . type:
 * nowo_join_link_kit` (Flex recipe, docs/INSTALLATION.md); nothing is registered while `web.enabled` is false. The
 * prefix is also the container parameter `nowo_join_link_kit.web_path` for the host's `access_control`.
 */
final class JoinLinkRouteLoader extends Loader
{
    /** Loader type. */
    public const TYPE = 'nowo_join_link_kit';

    /** Route of `GET /j/{token}`. */
    public const OPEN = 'nowo_join_link_kit_open';

    /** Route of `GET /j`. */
    public const SHOW = 'nowo_join_link_kit_show';

    /** Route of `POST /j/accept`. */
    public const ACCEPT = 'nowo_join_link_kit_accept';

    /**
     * @param string|null $prefix the path prefix, null when the pages are off
     */
    public function __construct(private readonly ?string $prefix = null, ?string $env = null)
    {
        parent::__construct($env);
    }

    /**
     * {@inheritDoc}
     */
    public function load(mixed $resource, ?string $type = null): RouteCollection
    {
        $routes = new RouteCollection();
        if ($this->prefix === null) {
            return $routes;
        }
        $controller = JoinPageController::class . '::';
        $routes->add(self::ACCEPT, new Route($this->prefix . '/accept', ['_controller' => $controller . 'accept'], [], [], '', [], ['POST']));
        $routes->add(self::SHOW, new Route($this->prefix, ['_controller' => $controller . 'show'], [], [], '', [], ['GET']));
        $routes->add(self::OPEN, new Route($this->prefix . '/{token}', ['_controller' => $controller . 'open'], ['token' => '[^/]{1,128}'], [], '', [], ['GET']));

        return $routes;
    }

    /**
     * {@inheritDoc}
     */
    public function supports(mixed $resource, ?string $type = null): bool
    {
        return $type === self::TYPE;
    }
}
