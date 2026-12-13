<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle;

use Nowo\JoinLinkKitBundle\Infrastructure\Symfony\DependencyInjection\Compiler\CsrfProtectionPass;
use Nowo\JoinLinkKitBundle\Infrastructure\Symfony\DependencyInjection\Compiler\ResourceProviderPass;
use Nowo\JoinLinkKitBundle\Infrastructure\Symfony\DependencyInjection\ConfigurationTree;
use Nowo\JoinLinkKitBundle\Infrastructure\Symfony\DependencyInjection\ServiceDefinitions;
use Nowo\JoinLinkKitBundle\Infrastructure\Symfony\Form\FormProfile;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\Compiler\PassConfig;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

use function array_key_exists;
use function array_key_first;
use function is_array;
use function is_dir;
use function is_string;

/**
 * Join links for Symfony: an owner issues a link to a host resource (a plan, a group, a board), anyone holding it sees a
 * minimal preview and, once signed in, joins. Tokens are shown once and stored only as SHA-256; every link expires;
 * links are revocable, rotatable and capped per resource; accepts are idempotent and run the host grant in the same
 * transaction; rate limits, audit events, purge and GDPR forget included.
 *
 * 0.1 ships the core, the PHP operations, the public join pages (`/j`), the purge and the provider contract test kit;
 * 0.2 adds the manage UI, the JSON API v1 and the QR bridge.
 *
 * @author Héctor Franco Aceituno <hectorfranco@nowo.tech>
 * @copyright 2026 Nowo.tech
 */
final class NowoJoinLinkKitBundle extends AbstractBundle
{
    /** Configuration root and service / parameter prefix. */
    public const ALIAS = 'nowo_join_link_kit';

    /** Translation domain. */
    public const TRANSLATION_DOMAIN = 'NowoJoinLinkKitBundle';

    /** Twig namespace of the templates (REQ-TWIG-002): `@NowoJoinLinkKitBundle/...`, overrides in `templates/bundles/NowoJoinLinkKitBundle/`. */
    public const TWIG_NAMESPACE = 'NowoJoinLinkKitBundle';

    /** FormKit profile of the bundle's forms. */
    public const FORM_PROFILE = FormProfile::NAME;

    /** Doctrine mapping name. */
    public const MAPPING_NAME = 'NowoJoinLinkKitBundle';

    protected string $extensionAlias = self::ALIAS;

    /**
     * The bundle's resources live in `src/Resources`.
     */
    public function getPath(): string
    {
        return __DIR__;
    }

    /**
     * Adds the provider pass and the CSRF guard of the pages.
     */
    public function build(ContainerBuilder $container): void
    {
        parent::build($container);
        $container->addCompilerPass(new ResourceProviderPass(), PassConfig::TYPE_BEFORE_OPTIMIZATION, 10);
        $container->addCompilerPass(new CsrfProtectionPass());
    }

    /**
     * The strict configuration tree (contract section 15).
     */
    public function configure(DefinitionConfigurator $definition): void
    {
        ConfigurationTree::define($definition->rootNode());
    }

    /**
     * Registers the read-only mapping of the bundle tables (XML by default, attributes on request) on the configured
     * entity manager, so schema tools, migrations and a host's drift gate see them; the Twig namespace and the FormKit
     * profile of the pages.
     */
    public function prependExtension(ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $this->prependUi($builder);
        if (!$builder->hasExtension('doctrine')) {
            return;
        }
        $manager = null;
        $mapping = 'xml';
        foreach ($builder->getExtensionConfig(self::ALIAS) as $config) {
            $doctrine = is_array($config) && is_array($config['doctrine'] ?? null) ? $config['doctrine'] : [];
            if (array_key_exists('entity_manager', $doctrine)) {
                $manager = is_string($doctrine['entity_manager']) && $doctrine['entity_manager'] !== '' ? $doctrine['entity_manager'] : null;
            }
            if (($doctrine['mapping'] ?? null) === 'attribute') {
                $mapping = 'attribute';
            }
        }
        $manager ??= $this->defaultEntityManager($builder);
        $builder->prependExtensionConfig('doctrine', ['orm' => ['entity_managers' => [$manager => ['mappings' => [self::MAPPING_NAME => [
            'type'      => $mapping,
            'dir'       => $mapping === 'xml' ? __DIR__ . '/Resources/config/doctrine' : __DIR__ . '/Infrastructure/Doctrine/Entity',
            'prefix'    => 'Nowo\JoinLinkKitBundle\Infrastructure\Doctrine\Entity',
            'is_bundle' => false,
        ]]]]]]);
    }

    /**
     * Registers the services.
     *
     * @param array<string, mixed> $config
     */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        ServiceDefinitions::register($builder, $config);
    }

    /**
     * The Twig namespace `NowoJoinLinkKitBundle` (host overrides in `templates/bundles/NowoJoinLinkKitBundle/` first,
     * then the bundle copy) and the FormKit profile `join_link_kit` when the host does not declare it.
     */
    private function prependUi(ContainerBuilder $builder): void
    {
        if ($builder->hasExtension('twig')) {
            $paths   = [];
            $project = $builder->hasParameter('kernel.project_dir') ? $builder->getParameter('kernel.project_dir') : null;
            if (is_string($project) && is_dir($project . '/templates/bundles/' . self::TWIG_NAMESPACE)) {
                $paths[$project . '/templates/bundles/' . self::TWIG_NAMESPACE] = self::TWIG_NAMESPACE;
            }
            $paths[__DIR__ . '/Resources/views'] = self::TWIG_NAMESPACE;
            $builder->prependExtensionConfig('twig', ['paths' => $paths]);
        }
        if ($builder->hasExtension('nowo_form_kit')) {
            $declared = false;
            foreach ($builder->getExtensionConfig('nowo_form_kit') as $config) {
                $declared = $declared || (is_array($config) && is_array($config['profiles'] ?? null) && array_key_exists(self::FORM_PROFILE, $config['profiles']));
            }
            if (!$declared) {
                $builder->prependExtensionConfig('nowo_form_kit', ['profiles' => [self::FORM_PROFILE => [
                    'alias'              => self::FORM_PROFILE,
                    'translation_domain' => self::TRANSLATION_DOMAIN,
                    'defaults'           => ['attr' => ['class' => 'nowo-ui-input'], 'row_attr' => []],
                ]]]);
            }
        }
    }

    /**
     * The host's default entity manager name: `doctrine.orm.default_entity_manager`, else the first declared one, else
     * `default` (DoctrineBundle's own rule).
     */
    private function defaultEntityManager(ContainerBuilder $builder): string
    {
        $first = null;
        foreach ($builder->getExtensionConfig('doctrine') as $doctrine) {
            $orm = is_array($doctrine) && is_array($doctrine['orm'] ?? null) ? $doctrine['orm'] : [];
            if (is_string($orm['default_entity_manager'] ?? null) && $orm['default_entity_manager'] !== '') {
                return $orm['default_entity_manager'];
            }
            if ($first === null && is_array($orm['entity_managers'] ?? null) && $orm['entity_managers'] !== []) {
                $first = (string) array_key_first($orm['entity_managers']);
            }
        }

        return $first ?? 'default';
    }
}
