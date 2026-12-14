<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Infrastructure\Symfony\DependencyInjection;

use Monolog\LogRecord;
use Nowo\AuditKitBundle\ActionLog\ActionLogRecorderInterface;
use Nowo\FormKitBundle\Attribute\FormKitConfig;
use Nowo\JoinLinkKitBundle\Application\ConfiguredJoinLinkSettingsProvider;
use Nowo\JoinLinkKitBundle\Application\JoinLinkKitSettingsProviderInterface;
use Nowo\JoinLinkKitBundle\Application\JoinLinkOperations;
use Nowo\JoinLinkKitBundle\Application\JoinLinkSettings;
use Nowo\JoinLinkKitBundle\Application\ProviderRegistry;
use Nowo\JoinLinkKitBundle\Application\ResourceTypeSettings;
use Nowo\JoinLinkKitBundle\Bridge\AuditKit\AuditKitJoinLinkAuditSink;
use Nowo\JoinLinkKitBundle\Bridge\AuthKit\AuthKitRegistrationAvailability;
use Nowo\JoinLinkKitBundle\Bridge\Monolog\RedactJoinTokensProcessor;
use Nowo\JoinLinkKitBundle\Bridge\Scheduler\JoinLinkPurgeSchedule;
use Nowo\JoinLinkKitBundle\Bridge\Scheduler\PurgeJoinLinks;
use Nowo\JoinLinkKitBundle\Bridge\Scheduler\PurgeJoinLinksHandler;
use Nowo\JoinLinkKitBundle\Domain\Link\GrantMode;
use Nowo\JoinLinkKitBundle\Domain\Model\GrantRole;
use Nowo\JoinLinkKitBundle\Domain\Port\IdGeneratorInterface;
use Nowo\JoinLinkKitBundle\Domain\Port\JoinAccessGateInterface;
use Nowo\JoinLinkKitBundle\Domain\Port\JoinActorResolverInterface;
use Nowo\JoinLinkKitBundle\Domain\Port\JoinLinkAccessCheckerInterface;
use Nowo\JoinLinkKitBundle\Domain\Port\JoinLinkAuditSinkInterface;
use Nowo\JoinLinkKitBundle\Domain\Port\JoinLinkStoreInterface;
use Nowo\JoinLinkKitBundle\Domain\Port\JoinRateLimiterInterface;
use Nowo\JoinLinkKitBundle\Domain\Port\JoinRegistrationAvailabilityInterface;
use Nowo\JoinLinkKitBundle\Domain\Port\JoinUrlGeneratorInterface;
use Nowo\JoinLinkKitBundle\Domain\Port\WriteRunnerInterface;
use Nowo\JoinLinkKitBundle\Infrastructure\Dbal\DbalJoinLinkStore;
use Nowo\JoinLinkKitBundle\Infrastructure\Dbal\DbalWriteRunner;
use Nowo\JoinLinkKitBundle\Infrastructure\Dbal\TableNames;
use Nowo\JoinLinkKitBundle\Infrastructure\Doctrine\SchemaMetadataListener;
use Nowo\JoinLinkKitBundle\Infrastructure\Support\NullJoinUrlGenerator;
use Nowo\JoinLinkKitBundle\Infrastructure\Support\PsrLogAuditSink;
use Nowo\JoinLinkKitBundle\Infrastructure\Support\SymfonyJoinRateLimiter;
use Nowo\JoinLinkKitBundle\Infrastructure\Support\UuidV7IdGenerator;
use Nowo\JoinLinkKitBundle\Infrastructure\Symfony\Attribute\AsJoinResourceProvider;
use Nowo\JoinLinkKitBundle\Infrastructure\Symfony\Command\ActorForgetCommand;
use Nowo\JoinLinkKitBundle\Infrastructure\Symfony\Command\ListCommand;
use Nowo\JoinLinkKitBundle\Infrastructure\Symfony\Command\PurgeCommand;
use Nowo\JoinLinkKitBundle\Infrastructure\Symfony\Controller\JoinPageController;
use Nowo\JoinLinkKitBundle\Infrastructure\Symfony\DependencyInjection\Compiler\CsrfProtectionPass;
use Nowo\JoinLinkKitBundle\Infrastructure\Symfony\DependencyInjection\Compiler\ResourceProviderPass;
use Nowo\JoinLinkKitBundle\Infrastructure\Symfony\Form\JoinAcceptType;
use Nowo\JoinLinkKitBundle\Infrastructure\Symfony\Routing\JoinLinkRouteLoader;
use Nowo\JoinLinkKitBundle\Infrastructure\Symfony\Security\AllowAllJoinLinkAccessChecker;
use Nowo\JoinLinkKitBundle\Infrastructure\Symfony\Security\ConfigurableJoinLinkAccessChecker;
use Nowo\JoinLinkKitBundle\Infrastructure\Symfony\Security\JoinLinkGuard;
use Nowo\JoinLinkKitBundle\Infrastructure\Symfony\Security\OpenRegistrationAvailability;
use Nowo\JoinLinkKitBundle\Infrastructure\Symfony\Security\SecurityActorResolver;
use Nowo\JoinLinkKitBundle\Infrastructure\Symfony\Twig\JoinLinkTwigExtension;
use Nowo\JoinLinkKitBundle\Infrastructure\Symfony\Web\ClientKeyFactory;
use Nowo\JoinLinkKitBundle\Infrastructure\Symfony\Web\JoinClientKeyFactoryInterface;
use Nowo\JoinLinkKitBundle\Infrastructure\Symfony\Web\PendingJoinStore;
use Nowo\JoinLinkKitBundle\Infrastructure\Symfony\Web\RouterJoinUrlGenerator;
use Nowo\JoinLinkKitBundle\Infrastructure\Symfony\Web\WebOptions;
use Nowo\TransactionDoctrine\DoctrineTransactionRunner;
use Nowo\TransactionDoctrine\WriteUnit\WriteUnit;
use Nowo\TransactionDoctrine\WriteUnit\WriteUnitPolicy;
use Nowo\UiKitBundle\View\AuthPage;
use Symfony\Component\DependencyInjection\ChildDefinition;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Exception\InvalidArgumentException;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\CacheStorage;
use Symfony\Component\Scheduler\ScheduleProviderInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Twig\Environment;

use function class_exists;
use function interface_exists;
use function is_string;
use function sprintf;

/**
 * Registers the bundle's services from the processed configuration (contract section 15). Providers are collected by
 * {@see ResourceProviderPass}; optional collaborators (logger, token storage, AuditKit, Twig, Scheduler) are wired only
 * when present.
 */
final class ServiceDefinitions
{
    /** Service and parameter prefix. */
    public const P = 'nowo_join_link_kit.';

    /** Container parameter with the pages' path prefix (null when off), for the host's `access_control`. */
    public const WEB_PATH = 'nowo_join_link_kit.web_path';

    /**
     * Registers the services.
     *
     * @param array<string, mixed> $config the processed configuration
     *
     * @throws InvalidArgumentException when a feature is enabled without its package
     */
    public static function register(ContainerBuilder $container, array $config): void
    {
        /** @var array{resource_types: array<string, array{default_role: string, default_expires_in: string, min_expires_in: string, max_expires_in: string, max_uses_limit: int, manage_roles: list<string>|null}>, actor_resolver: ?string, doctrine: array{entity_manager: ?string, table_prefix: string, mapping: string}, transaction: array{max_replays: int, grant_mode: string, conflict_status: int}, limits: array{max_active_per_resource: int, list_page_size: int}, rate_limit: array<string, mixed>, retention: array{closed_days: int}, web: array{enabled: bool, path_prefix: string, pending_ttl: string, login_route: ?string, register_route: ?string, layout: ?string, registration_availability: ?string}, links: array{url_generator: ?string}, audit: array{auditkit: bool, sink: ?string, log_level: string}, scheduler: array{enabled: bool, frequency: string}, security: array{access_roles: list<string>, access_checker: ?string, allow_unauthenticated: bool, manage_roles: list<string>, recheck_issuer: bool, hide_forbidden_resources: bool, redact_log_tokens: bool}} $config */
        $logger = new Reference('logger', ContainerInterface::NULL_ON_INVALID_REFERENCE);
        $events = new Reference('event_dispatcher', ContainerInterface::NULL_ON_INVALID_REFERENCE);
        $clock  = new Reference('clock');

        $types     = [];
        $typeRoles = [];
        foreach ($config['resource_types'] as $type => $definition) {
            $types[(string) $type] = new Definition(ResourceTypeSettings::class, [
                new Definition(GrantRole::class, [$definition['default_role']]),
                ConfigurationTree::seconds($definition['default_expires_in']),
                ConfigurationTree::seconds($definition['min_expires_in']),
                ConfigurationTree::seconds($definition['max_expires_in']),
                $definition['max_uses_limit'],
            ]);
            $typeRoles[(string) $type] = $definition['manage_roles'];
        }
        $container->setDefinition(JoinLinkSettings::class, new Definition(JoinLinkSettings::class, [
            $types,
            $config['limits']['max_active_per_resource'],
            $config['limits']['list_page_size'],
            $config['retention']['closed_days'],
            $config['security']['recheck_issuer'],
            GrantMode::from($config['transaction']['grant_mode']),
        ]));
        // REQ-RUNTIME-004: a host serves the runtime settings from .env or a database by aliasing the interface.
        $container->setDefinition(ConfiguredJoinLinkSettingsProvider::class, new Definition(ConfiguredJoinLinkSettingsProvider::class, [new Reference(JoinLinkSettings::class)]));
        $container->setAlias(JoinLinkKitSettingsProviderInterface::class, ConfiguredJoinLinkSettingsProvider::class);

        $container->registerAttributeForAutoconfiguration(AsJoinResourceProvider::class, static function (ChildDefinition $definition, AsJoinResourceProvider $attribute): void {
            $definition->addTag(ResourceProviderPass::TAG, ['type' => $attribute->type]);
        });
        $container->setDefinition(ProviderRegistry::class, new Definition(ProviderRegistry::class, [new Reference('service_container'), []]));

        self::storage($container, $config['doctrine'], $config['transaction']['max_replays'], $logger, $clock);
        self::ports($container, $config, $typeRoles, $logger);
        self::rateLimits($container, $config['rate_limit']);

        $container->setDefinition(JoinLinkOperations::class, (new Definition(JoinLinkOperations::class, [
            new Reference(ProviderRegistry::class),
            new Reference(JoinLinkStoreInterface::class),
            new Reference(WriteRunnerInterface::class),
            new Reference(JoinAccessGateInterface::class),
            new Reference(JoinActorResolverInterface::class),
            new Reference(JoinRateLimiterInterface::class),
            new Reference(JoinLinkAuditSinkInterface::class),
            new Reference(IdGeneratorInterface::class),
            new Reference(JoinUrlGeneratorInterface::class),
            new Reference(JoinLinkSettings::class),
            $clock,
            $events,
            $logger,
            new Reference(JoinLinkKitSettingsProviderInterface::class),
        ]))->setPublic(true)->addTag('monolog.logger', ['channel' => 'join_link_kit']));

        self::web($container, $config, $clock);
        self::scheduler($container, $config['scheduler'], $logger);
        self::logging($container, $config['security']['redact_log_tokens']);
        self::commands($container, $clock);
    }

    /**
     * Entity manager, connection, tables, store, write unit, mapping listener.
     *
     * @param array{entity_manager: ?string, table_prefix: string, mapping: string} $doctrine
     */
    private static function storage(ContainerBuilder $container, array $doctrine, int $maxReplays, Reference $logger, Reference $clock): void
    {
        $p       = self::P;
        $manager = $doctrine['entity_manager'];
        $container->setAlias($p . 'entity_manager', is_string($manager) && $manager !== '' ? sprintf('doctrine.orm.%s_entity_manager', $manager) : 'doctrine.orm.entity_manager');
        $container->setDefinition($p . 'connection', (new Definition('Doctrine\DBAL\Connection'))->setFactory([new Reference($p . 'entity_manager'), 'getConnection']));
        $container->setDefinition(TableNames::class, new Definition(TableNames::class, [$doctrine['table_prefix']]));
        $container->setDefinition(DbalJoinLinkStore::class, new Definition(DbalJoinLinkStore::class, [new Reference($p . 'connection'), new Reference(TableNames::class)]));
        $container->setAlias(JoinLinkStoreInterface::class, DbalJoinLinkStore::class);
        // The host's registry: the host grant may flush the host's entity manager inside the unit; a replay rolls back
        // the leftover levels and repairs a manager the conflict closed (transaction-doctrine >= 1.8 never clears one
        // that managed entities before the unit).
        $container->setDefinition($p . 'write_unit', (new Definition(WriteUnit::class, [
            new Reference('doctrine'),
            new Definition(WriteUnitPolicy::class, [$maxReplays]),
            null,
            $clock,
            $logger,
            null,
            new Reference('nowo_transaction_doctrine.commit_ledger', ContainerInterface::NULL_ON_INVALID_REFERENCE),
        ]))->addTag('monolog.logger', ['channel' => 'join_link_kit']));
        $container->setDefinition(DbalWriteRunner::class, new Definition(DbalWriteRunner::class, [
            new Reference($p . 'write_unit'),
            (new Definition(DoctrineTransactionRunner::class))->setFactory([DoctrineTransactionRunner::class, 'forConnection'])->setArguments([new Reference($p . 'connection'), 1, $logger]),
        ]));
        $container->setAlias(WriteRunnerInterface::class, DbalWriteRunner::class);
        $container->setDefinition(SchemaMetadataListener::class, (new Definition(SchemaMetadataListener::class, [$doctrine['table_prefix']]))
            ->addTag('doctrine.event_listener', ['event' => 'loadClassMetadata']));
    }

    /**
     * Actor resolver, access checker, guard, audit sink, ids, URL generator, registration availability.
     *
     * @param array<string, mixed> $config
     * @param array<string, list<string>|null> $typeRoles
     */
    private static function ports(ContainerBuilder $container, array $config, array $typeRoles, Reference $logger): void
    {
        /** @var array{actor_resolver: ?string, links: array{url_generator: ?string}, web: array{enabled: bool, registration_availability: ?string}, audit: array{auditkit: bool, sink: ?string, log_level: string}, security: array{access_roles: list<string>, access_checker: ?string, allow_unauthenticated: bool, manage_roles: list<string>, hide_forbidden_resources: bool}} $config */
        $hierarchy = new Reference('security.role_hierarchy', ContainerInterface::NULL_ON_INVALID_REFERENCE);
        $container->setDefinition(SecurityActorResolver::class, new Definition(SecurityActorResolver::class));
        $container->setAlias(JoinActorResolverInterface::class, $config['actor_resolver'] ?? SecurityActorResolver::class);

        $security = $config['security'];
        $container->setDefinition(ConfigurableJoinLinkAccessChecker::class, new Definition(ConfigurableJoinLinkAccessChecker::class, [$security['manage_roles'], $typeRoles, $hierarchy]));
        $container->setDefinition(AllowAllJoinLinkAccessChecker::class, new Definition(AllowAllJoinLinkAccessChecker::class));
        $container->setAlias(JoinLinkAccessCheckerInterface::class, match ($security['access_checker']) {
            null        => ConfigurableJoinLinkAccessChecker::class,
            'allow_all' => AllowAllJoinLinkAccessChecker::class,
            default     => $security['access_checker'],
        });
        $container->setDefinition(JoinLinkGuard::class, new Definition(JoinLinkGuard::class, [
            new Reference(JoinLinkAccessCheckerInterface::class),
            new Reference('event_dispatcher'),
            $security['allow_unauthenticated'],
            $security['hide_forbidden_resources'],
            $security['access_roles'],
            $hierarchy,
        ]));
        $container->setAlias(JoinAccessGateInterface::class, JoinLinkGuard::class);

        $container->setDefinition(PsrLogAuditSink::class, (new Definition(PsrLogAuditSink::class, [$logger, $config['audit']['log_level']]))->addTag('monolog.logger', ['channel' => 'join_link_kit']));
        $container->setAlias(JoinLinkAuditSinkInterface::class, $config['audit']['sink'] ?? PsrLogAuditSink::class);
        if ($config['audit']['sink'] === null && $config['audit']['auditkit'] && interface_exists(ActionLogRecorderInterface::class)) {
            // Switched on by ResourceProviderPass only when the AuditKit recorder service really exists.
            $container->setDefinition(AuditKitJoinLinkAuditSink::class, new Definition(AuditKitJoinLinkAuditSink::class, [new Reference(ActionLogRecorderInterface::class)]));
        }

        $container->setDefinition(UuidV7IdGenerator::class, new Definition(UuidV7IdGenerator::class));
        $container->setAlias(IdGeneratorInterface::class, UuidV7IdGenerator::class);
        $container->setDefinition(NullJoinUrlGenerator::class, new Definition(NullJoinUrlGenerator::class));
        $container->setDefinition(RouterJoinUrlGenerator::class, new Definition(RouterJoinUrlGenerator::class, [new Reference('router')]));
        $container->setAlias(JoinUrlGeneratorInterface::class, $config['links']['url_generator'] ?? ($config['web']['enabled'] ? RouterJoinUrlGenerator::class : NullJoinUrlGenerator::class));

        $container->setDefinition(OpenRegistrationAvailability::class, new Definition(OpenRegistrationAvailability::class));
        $container->setDefinition(AuthKitRegistrationAvailability::class, new Definition(AuthKitRegistrationAvailability::class, ['%nowo_auth_kit.registration_mode%']));
        $container->setAlias(JoinRegistrationAvailabilityInterface::class, $config['web']['registration_availability'] ?? OpenRegistrationAvailability::class);
        // ResourceProviderPass switches to AuthKitRegistrationAvailability when AuthKit's parameter exists (and removes
        // it otherwise).
        $container->setParameter(ResourceProviderPass::AVAILABILITY_DEFAULT, $config['web']['registration_availability'] === null);
    }

    /**
     * The four limiters on `symfony/rate-limiter` (contract section 13.2), state in `rate_limit.cache_pool`.
     *
     * @param array<string, mixed> $rate
     */
    private static function rateLimits(ContainerBuilder $container, array $rate): void
    {
        $storage   = (new Definition(CacheStorage::class, [new Reference(is_string($rate['cache_pool'] ?? null) ? $rate['cache_pool'] : 'cache.rate_limiter')]));
        $factories = [];
        foreach (ConfigurationTree::LIMITERS as $name => $defaults) {
            /** @var array{enabled: bool, policy: string, limit: int, interval: string} $limiter */
            $limiter = $rate[$name];
            if (!$limiter['enabled']) {
                $factories[$name] = null;

                continue;
            }
            $definition = ['id' => 'nowo_join_link_kit_' . $name, 'policy' => $limiter['policy'], 'limit' => $limiter['limit']];
            $definition += $limiter['policy'] === 'token_bucket' ? ['rate' => ['interval' => $limiter['interval'], 'amount' => $limiter['limit']]] : ['interval' => $limiter['interval']];
            $factories[$name] = new Definition(RateLimiterFactory::class, [$definition, $storage]);
        }
        $container->setDefinition(SymfonyJoinRateLimiter::class, new Definition(SymfonyJoinRateLimiter::class, [$factories]));
        $container->setAlias(JoinRateLimiterInterface::class, SymfonyJoinRateLimiter::class);
        $container->setDefinition(ClientKeyFactory::class, new Definition(ClientKeyFactory::class, [$rate['ip_salt']]));
        $container->setAlias(JoinClientKeyFactoryInterface::class, ClientKeyFactory::class);
    }

    /**
     * The public join pages (contract section 11.1): route loader (always, so the routes import stays valid while off),
     * controller, form, session store, Twig function, `nowo_join_link_kit.web_path`.
     *
     * @param array<string, mixed> $config
     *
     * @throws InvalidArgumentException when a package is missing
     */
    private static function web(ContainerBuilder $container, array $config, Reference $clock): void
    {
        /** @var array{web: array{enabled: bool, path_prefix: string, pending_ttl: string, login_route: ?string, register_route: ?string, layout: ?string}, transaction: array{conflict_status: int}, security: array{allow_unauthenticated: bool}} $config */
        $web = $config['web'];
        $container->setParameter(self::WEB_PATH, $web['enabled'] ? $web['path_prefix'] : null);
        $container->setParameter(CsrfProtectionPass::WEB_PARAMETER, $web['enabled']);
        $container->setDefinition(JoinLinkRouteLoader::class, (new Definition(JoinLinkRouteLoader::class, [$web['enabled'] ? $web['path_prefix'] : null, '%kernel.environment%']))->addTag('routing.loader'));
        if (!$web['enabled']) {
            return;
        }
        Requirement::check(class_exists(Environment::class), 'nowo_join_link_kit.web.enabled needs twig/twig (symfony/twig-bundle); set web.enabled: false to use the PHP operations only.');
        Requirement::check(interface_exists(FormFactoryInterface::class), 'nowo_join_link_kit.web.enabled needs symfony/form.');
        Requirement::check(interface_exists(CsrfTokenManagerInterface::class), 'nowo_join_link_kit.web.enabled needs symfony/security-csrf.');
        Requirement::check(class_exists(AuthPage::class), 'nowo_join_link_kit.web.enabled needs nowo-tech/ui-kit-bundle.');
        Requirement::check(class_exists(FormKitConfig::class), 'nowo_join_link_kit.web.enabled needs nowo-tech/form-kit-bundle.');
        Requirement::check(interface_exists(TokenStorageInterface::class), 'nowo_join_link_kit.web.enabled needs symfony/security-bundle (a signed-in user joins).');

        $container->setDefinition(PendingJoinStore::class, new Definition(PendingJoinStore::class, [$clock, ConfigurationTree::seconds($web['pending_ttl'])]));
        // A null login / register route is filled with AuthKit's by ResourceProviderPass, once every extension is loaded
        // (an extension cannot see the other bundles while it loads).
        $container->setDefinition(WebOptions::class, new Definition(WebOptions::class, [
            $web['layout'],
            $web['login_route'],
            $web['register_route'],
            $config['transaction']['conflict_status'],
        ]));
        $container->setDefinition(JoinPageController::class, (new Definition(JoinPageController::class, [
            new Reference(JoinLinkOperations::class),
            new Reference(PendingJoinStore::class),
            new Reference(JoinClientKeyFactoryInterface::class),
            new Reference(JoinLinkGuard::class),
            new Reference(JoinRegistrationAvailabilityInterface::class),
            new Reference('twig'),
            new Reference('form.factory'),
            new Reference('router'),
            new Reference(WebOptions::class),
            new Reference('security.token_storage', ContainerInterface::NULL_ON_INVALID_REFERENCE),
            new Reference('translator', ContainerInterface::NULL_ON_INVALID_REFERENCE),
            new Reference('logger', ContainerInterface::NULL_ON_INVALID_REFERENCE),
        ]))->setPublic(true)->setAutoconfigured(false)->addTag('controller.service_arguments')->addTag('monolog.logger', ['channel' => 'join_link_kit']));
        $container->setDefinition(JoinAcceptType::class, (new Definition(JoinAcceptType::class))->addTag('form.type'));
        $container->setDefinition(JoinLinkTwigExtension::class, (new Definition(JoinLinkTwigExtension::class, [new Reference('request_stack'), new Reference(PendingJoinStore::class), new Reference('router')]))->addTag('twig.extension'));
    }

    /**
     * The Scheduler bridge: schedule `nowo_join_link_kit` with {@see PurgeJoinLinks}.
     *
     * @param array{enabled: bool, frequency: string} $scheduler
     *
     * @throws InvalidArgumentException when Scheduler is not installed
     */
    private static function scheduler(ContainerBuilder $container, array $scheduler, Reference $logger): void
    {
        if (!$scheduler['enabled']) {
            return;
        }
        Requirement::check(interface_exists(ScheduleProviderInterface::class), 'nowo_join_link_kit.scheduler.enabled needs symfony/scheduler and symfony/messenger.');
        $container->setDefinition(JoinLinkPurgeSchedule::class, (new Definition(JoinLinkPurgeSchedule::class, [$scheduler['frequency']]))
            ->addTag('scheduler.schedule_provider', ['name' => JoinLinkPurgeSchedule::NAME]));
        $container->setDefinition(PurgeJoinLinksHandler::class, (new Definition(PurgeJoinLinksHandler::class, [new Reference(JoinLinkOperations::class), $logger]))
            ->addTag('messenger.message_handler', ['handles' => PurgeJoinLinks::class])
            ->addTag('monolog.logger', ['channel' => 'join_link_kit']));
    }

    /**
     * The Monolog processor that redacts join tokens (QJA-L2): on by default, skipped without Monolog 3.
     */
    private static function logging(ContainerBuilder $container, bool $redact): void
    {
        if (!$redact || !class_exists(LogRecord::class)) {
            return;
        }
        $container->setDefinition(RedactJoinTokensProcessor::class, (new Definition(RedactJoinTokensProcessor::class))->addTag('monolog.processor'));
    }

    /**
     * The console commands.
     */
    private static function commands(ContainerBuilder $container, Reference $clock): void
    {
        $operations = new Reference(JoinLinkOperations::class);
        $container->setDefinition(PurgeCommand::class, (new Definition(PurgeCommand::class, [$operations]))->addTag('console.command', ['command' => 'nowo:join-link-kit:purge']));
        $container->setDefinition(ActorForgetCommand::class, (new Definition(ActorForgetCommand::class, [$operations]))->addTag('console.command', ['command' => 'nowo:join-link-kit:actor:forget']));
        $container->setDefinition(ListCommand::class, (new Definition(ListCommand::class, [$operations, $clock]))->addTag('console.command', ['command' => 'nowo:join-link-kit:list']));
    }
}
