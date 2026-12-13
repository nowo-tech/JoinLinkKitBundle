<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Infrastructure\Symfony\DependencyInjection\Compiler;

use LogicException;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Fails closed when form CSRF protection is unavailable while the join pages are on (REQ-SEC-005): the Join button is
 * a FormKit form that relies on Symfony's form CSRF extension. A host that disables
 * `framework.form.csrf_protection` (or has no CSRF token manager) would silently turn the check off, so the container
 * refuses to compile instead.
 */
final class CsrfProtectionPass implements CompilerPassInterface
{
    /** Parameter set by the extension: whether `web.enabled` is on. */
    public const WEB_PARAMETER = 'nowo_join_link_kit.web_enabled';

    /**
     * Throws when the pages are enabled and form CSRF protection or the CSRF token manager is unavailable.
     *
     * @throws LogicException
     */
    public function process(ContainerBuilder $container): void
    {
        if (!$container->hasParameter(self::WEB_PARAMETER) || $container->getParameter(self::WEB_PARAMETER) !== true) {
            return;
        }
        $formCsrfDisabled = $container->hasParameter('form.type_extension.csrf.enabled')
            && $container->getParameter('form.type_extension.csrf.enabled') === false;
        if (!$container->has('security.csrf.token_manager') || !$container->hasDefinition('form.type_extension.csrf') || $formCsrfDisabled) {
            throw new LogicException('NowoJoinLinkKitBundle: the join pages (nowo_join_link_kit.web.enabled) require CSRF protection. Enable framework.csrf_protection and framework.form.csrf_protection (composer require symfony/security-csrf), or set web.enabled: false.');
        }
    }
}
