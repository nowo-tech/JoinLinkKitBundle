<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Infrastructure\Symfony\DependencyInjection;

use DateInterval;
use Symfony\Component\Config\Definition\Builder\ArrayNodeDefinition;
use Symfony\Component\Config\Definition\Builder\NodeBuilder;
use Symfony\Component\Config\Definition\Builder\VariableNodeDefinition;

use function array_is_list;
use function is_array;
use function is_string;
use function preg_match;
use function sprintf;
use function str_ends_with;

/**
 * The strict configuration tree of `nowo_join_link_kit` (contract section 15, REQ-SF-006). Unknown keys are refused;
 * ranges and cross-field rules fail the container build. The package checks (SecurityBundle, UiKit, FormKit, Twig,
 * Scheduler) run in {@see ServiceDefinitions}. 0.2 adds `ui`, `api` and `qr`.
 */
final class ConfigurationTree
{
    /** Rate limiter names. */
    public const LIMITERS = ['preview' => [60, '1 minute'], 'miss' => [20, '15 minutes'], 'accept' => [20, '1 hour'], 'issue' => [30, '1 hour']];

    /**
     * Defines the tree under the root node.
     */
    public static function define(ArrayNodeDefinition $root): void
    {
        $children = $root->children();
        self::resourceTypes($children);
        self::storage($children);
        self::limits($children);
        self::web($children);
        self::features($children);
        self::security($children);
        $children->end();

        $root
            ->validate()
                ->ifTrue(static function (mixed $config): bool {
                    $security = is_array($config) && is_array($config['security'] ?? null) ? $config['security'] : [];

                    return ($security['access_checker'] ?? null) === 'allow_all' && ($security['allow_unauthenticated'] ?? false) !== true;
                })
                ->thenInvalid('nowo_join_link_kit.security.access_checker: allow_all needs allow_unauthenticated: true (demos only).')
            ->end();
    }

    /**
     * An ISO 8601 duration of days / hours / minutes / seconds (`P7D`, `PT5M`, `P1DT12H`) in seconds, or null.
     */
    public static function seconds(mixed $duration): ?int
    {
        if (!is_string($duration) || preg_match('/\AP(\d+D)?(T(\d+H)?(\d+M)?(\d+S)?)?\z/D', $duration) !== 1 || $duration === 'P' || str_ends_with($duration, 'T')) {
            return null;
        }
        $interval = new DateInterval($duration);

        return ((int) $interval->d * 86400) + ((int) $interval->h * 3600) + ((int) $interval->i * 60) + (int) $interval->s;
    }

    /**
     * `resource_types.<type>` (Q-JL-9: every link expires; bounds 5 minutes … 90 days by default).
     */
    private static function resourceTypes(NodeBuilder $children): void
    {
        $children
            ->arrayNode('resource_types')
                ->info('Per resource type (a registered provider type): default role, lifetime bounds, max uses, manage roles.')
                ->useAttributeAsKey('type')
                ->validate()
                    ->ifTrue(static function (mixed $types): bool {
                        foreach (is_array($types) ? $types : [] as $type => $definition) {
                            if (preg_match('/\A[a-z][a-z0-9_]{0,31}\z/D', (string) $type) !== 1) {
                                return true;
                            }
                        }

                        return false;
                    })
                    ->thenInvalid('nowo_join_link_kit.resource_types: every type must match [a-z][a-z0-9_]{0,31}; got %s.')
                ->end()
                ->validate()
                    ->ifTrue(static function (mixed $types): bool {
                        foreach (is_array($types) ? $types : [] as $definition) {
                            $min = self::seconds(is_array($definition) ? ($definition['min_expires_in'] ?? null) : null);
                            $max = self::seconds(is_array($definition) ? ($definition['max_expires_in'] ?? null) : null);
                            $def = self::seconds(is_array($definition) ? ($definition['default_expires_in'] ?? null) : null);
                            if ($min === null || $max === null || $def === null || $min > $def || $def > $max) {
                                return true;
                            }
                        }

                        return false;
                    })
                    ->thenInvalid('nowo_join_link_kit.resource_types: min_expires_in <= default_expires_in <= max_expires_in is required.')
                ->end()
                ->arrayPrototype()
                    ->children()
                        ->scalarNode('default_role')
                            ->defaultValue('participant')
                            ->validate()
                                ->ifTrue(static fn (mixed $role): bool => !is_string($role) || preg_match('/\A[a-z][a-z0-9_]{0,31}\z/D', $role) !== 1)
                                ->thenInvalid('nowo_join_link_kit.resource_types.*.default_role must match [a-z][a-z0-9_]{0,31}; got %s.')
                            ->end()
                        ->end()
                        ->append(self::duration('default_expires_in', 'P7D', 300, 7776000 * 4))
                        ->append(self::duration('min_expires_in', 'PT5M', 60, 7776000 * 4))
                        ->append(self::duration('max_expires_in', 'P90D', 300, 7776000 * 4))
                        ->integerNode('max_uses_limit')->defaultValue(10000)->min(1)->max(1000000)->end()
                        ->append(self::roles('manage_roles', null, 'Roles that may manage this type (null: security.manage_roles).'))
                    ->end()
                ->end()
            ->end()
            ->scalarNode('actor_resolver')
                ->info('Service id of a JoinActorResolverInterface (default: the security user identifier).')
                ->defaultNull()
            ->end();
    }

    /**
     * `doctrine.*`, `transaction.*`.
     */
    private static function storage(NodeBuilder $children): void
    {
        $children
            ->arrayNode('doctrine')
                ->addDefaultsIfNotSet()
                ->children()
                    ->scalarNode('entity_manager')
                        ->info('Entity manager whose connection holds the bundle tables and runs the write units (null: the default one). Use the connection of the host memberships for one transaction.')
                        ->defaultNull()
                    ->end()
                    ->scalarNode('table_prefix')
                        ->defaultValue('nowo_')
                        ->validate()
                            ->ifTrue(static fn (mixed $prefix): bool => !is_string($prefix) || preg_match('/\A([a-z][a-z0-9_]{0,15})?\z/D', $prefix) !== 1)
                            ->thenInvalid('nowo_join_link_kit.doctrine.table_prefix must match [a-z][a-z0-9_]{0,15} or be empty; got %s.')
                        ->end()
                    ->end()
                    ->enumNode('mapping')->values(['xml', 'attribute'])->defaultValue('xml')->end()
                ->end()
            ->end()
            ->arrayNode('transaction')
                ->addDefaultsIfNotSet()
                ->children()
                    ->integerNode('max_replays')->info('Attempts of a write unit after lock conflicts (1 = no replay).')->defaultValue(3)->min(1)->max(5)->end()
                    ->enumNode('grant_mode')
                        ->info('in_transaction: claim + host grant in one unit (exactly once). after_commit: grant after the commit with compensation (membership on another connection; grant() must be idempotent).')
                        ->values(['in_transaction', 'after_commit'])
                        ->defaultValue('in_transaction')
                    ->end()
                    ->enumNode('conflict_status')->info('HTTP status of a lock conflict (409, or 503 per host).')->values([409, 503])->defaultValue(409)->end()
                ->end()
            ->end();
    }

    /**
     * `limits.*`, `rate_limit.*`, `retention.*`.
     */
    private static function limits(NodeBuilder $children): void
    {
        $children
            ->arrayNode('limits')
                ->addDefaultsIfNotSet()
                ->children()
                    ->integerNode('max_active_per_resource')->info('Open links per resource (Q-JL-11).')->defaultValue(20)->min(1)->max(1000)->end()
                    ->integerNode('list_page_size')->defaultValue(50)->min(1)->max(200)->end()
                ->end()
            ->end();

        $rate = $children->arrayNode('rate_limit')->addDefaultsIfNotSet()->children();
        foreach (self::LIMITERS as $name => [$limit, $interval]) {
            $rate
                ->arrayNode($name)
                    ->addDefaultsIfNotSet()
                    ->children()
                        ->booleanNode('enabled')->defaultTrue()->end()
                        ->enumNode('policy')->values(['sliding_window', 'fixed_window', 'token_bucket'])->defaultValue('sliding_window')->end()
                        ->integerNode('limit')->defaultValue($limit)->min(1)->max(100000)->end()
                        ->scalarNode('interval')
                            ->defaultValue($interval)
                            ->validate()
                                ->ifTrue(static fn (mixed $value): bool => !is_string($value) || preg_match('/\A\d+ (second|minute|hour|day)s?\z/D', $value) !== 1)
                                ->thenInvalid(sprintf('nowo_join_link_kit.rate_limit.%s.interval must look like "15 minutes"; got %%s.', $name))
                            ->end()
                        ->end()
                    ->end()
                ->end();
        }
        $rate
            ->scalarNode('cache_pool')->info('Cache pool of the limiter state.')->defaultValue('cache.rate_limiter')->end()
            ->scalarNode('ip_salt')->info('Server-side salt of the IP hashes (never stored outside the cache).')->defaultValue('%kernel.secret%')->end()
        ->end()->end();

        $children
            ->arrayNode('retention')
                ->addDefaultsIfNotSet()
                ->children()
                    ->integerNode('closed_days')->info('Days an expired or revoked link (and its acceptances) is kept before the purge.')->defaultValue(30)->min(0)->max(3650)->end()
                ->end()
            ->end();
    }

    /**
     * `web.*`, `links.*`.
     */
    private static function web(NodeBuilder $children): void
    {
        $children
            ->arrayNode('web')
                ->info('Public join pages (/j/{token} → session → /j → POST /j/accept).')
                ->addDefaultsIfNotSet()
                ->children()
                    ->booleanNode('enabled')->defaultTrue()->end()
                    ->scalarNode('path_prefix')
                        ->defaultValue('/j')
                        ->validate()
                            ->ifTrue(static fn (mixed $path): bool => !is_string($path) || preg_match('#\A(/[a-z0-9][a-z0-9_-]{0,31}){1,4}\z#D', $path) !== 1)
                            ->thenInvalid('nowo_join_link_kit.web.path_prefix must be a path like /j or /join; got %s.')
                        ->end()
                    ->end()
                    ->append(self::duration('pending_ttl', 'PT1H', 60, 86400))
                    ->scalarNode('login_route')->info('Route of the sign-in page (default: AuthKit\'s when installed).')->defaultNull()->end()
                    ->scalarNode('register_route')->info('Route of the sign-up page (default: AuthKit\'s when installed).')->defaultNull()->end()
                    ->scalarNode('layout')->info('Twig layout of the pages (null: UiKit\'s guest layout).')->defaultNull()->end()
                    ->scalarNode('registration_availability')->info('Service id of a JoinRegistrationAvailabilityInterface (default: AuthKit\'s registration mode, else open).')->defaultNull()->end()
                ->end()
            ->end()
            ->arrayNode('links')
                ->addDefaultsIfNotSet()
                ->children()
                    ->scalarNode('url_generator')->info('Service id of a JoinUrlGeneratorInterface (default: the /j/{token} route when the pages are on).')->defaultNull()->end()
                ->end()
            ->end();
    }

    /**
     * `audit.*`, `scheduler.*`.
     */
    private static function features(NodeBuilder $children): void
    {
        $children
            ->arrayNode('audit')
                ->addDefaultsIfNotSet()
                ->children()
                    ->booleanNode('auditkit')->info('Use AuditKit\'s action log when its recorder exists.')->defaultTrue()->end()
                    ->scalarNode('sink')->info('Service id of a JoinLinkAuditSinkInterface (wins over auditkit).')->defaultNull()->end()
                    ->enumNode('log_level')->values(['debug', 'info', 'notice', 'warning'])->defaultValue('notice')->end()
                ->end()
            ->end()
            ->arrayNode('scheduler')
                ->addDefaultsIfNotSet()
                ->children()
                    ->booleanNode('enabled')->info('Schedule nowo_join_link_kit: purge closed links (needs symfony/scheduler).')->defaultFalse()->end()
                    ->scalarNode('frequency')->defaultValue('1 day')->end()
                ->end()
            ->end();
    }

    /**
     * `security.*` (house access pattern, deny by default).
     */
    private static function security(NodeBuilder $children): void
    {
        $children
            ->arrayNode('security')
                ->addDefaultsIfNotSet()
                ->children()
                    ->append(self::roles('access_roles', ['ROLE_USER'], 'Roles a signed-in user needs to join through the pages.'))
                    ->scalarNode('access_checker')
                        ->info('Service id of a JoinLinkAccessCheckerInterface, or allow_all (demos, with allow_unauthenticated).')
                        ->defaultNull()
                    ->end()
                    ->booleanNode('allow_unauthenticated')->info('Demos only: managing without a security user.')->defaultFalse()->end()
                    ->append(self::roles('manage_roles', [], 'Roles that may manage links of every type (deny by default: map ownership through a checker or the access_check event).'))
                    ->booleanNode('recheck_issuer')->info('Re-check canIssueByRef() of the issuer at preview and accept (Q-JL-7).')->defaultTrue()->end()
                    ->booleanNode('hide_forbidden_resources')->info('Answer a denied manage call as not found (ACCESS_001) rather than forbidden (ACCESS_002).')->defaultTrue()->end()
                    ->booleanNode('redact_log_tokens')->info('Register a Monolog processor that replaces join tokens in every log record (needs monolog/monolog 3; opt out only when the logs never leave a trusted place).')->defaultTrue()->end()
                ->end()
            ->end();
    }

    /**
     * An ISO 8601 duration node with bounds in seconds.
     */
    private static function duration(string $name, string $default, int $min, int $max): VariableNodeDefinition
    {
        $node = new VariableNodeDefinition($name);
        $node
            ->defaultValue($default)
            ->validate()
                ->ifTrue(static function (mixed $value) use ($min, $max): bool {
                    $seconds = self::seconds($value);

                    return $seconds === null || $seconds < $min || $seconds > $max;
                })
                ->thenInvalid(sprintf('nowo_join_link_kit: %s must be an ISO 8601 duration (days to seconds) between %d and %d seconds; got %%s.', $name, $min, $max))
            ->end();

        return $node;
    }

    /**
     * A role list (`ROLE_*`), or null when allowed.
     *
     * @param list<string>|null $default
     */
    private static function roles(string $name, ?array $default, string $info): VariableNodeDefinition
    {
        $node = new VariableNodeDefinition($name);
        $node
            ->info($info)
            ->defaultValue($default)
            ->validate()
                ->ifTrue(static function (mixed $roles) use ($default): bool {
                    if ($roles === null) {
                        return $default !== null;
                    }
                    if (!is_array($roles) || !array_is_list($roles)) {
                        return true;
                    }
                    foreach ($roles as $role) {
                        if (!is_string($role) || preg_match('/\AROLE_[A-Z0-9_]{1,64}\z/D', $role) !== 1) {
                            return true;
                        }
                    }

                    return false;
                })
                ->thenInvalid(sprintf('nowo_join_link_kit: %s must be a list of ROLE_* names; got %%s.', $name))
            ->end();

        return $node;
    }
}
