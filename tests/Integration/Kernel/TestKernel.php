<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Tests\Integration\Kernel;

use Doctrine\Bundle\DoctrineBundle\DoctrineBundle;
use Nowo\AuditKitBundle\ActionLog\ActionLogRecorderInterface;
use Nowo\FormKitBundle\NowoFormKitBundle;
use Nowo\JoinLinkKitBundle\NowoJoinLinkKitBundle;
use Nowo\JoinLinkKitBundle\Tests\Fixtures\Application\RecordingAuditSink;
use Nowo\JoinLinkKitBundle\Tests\Fixtures\Application\RecordingLogger;
use Nowo\JoinLinkKitBundle\Tests\Fixtures\Application\TaggedProcessors;
use Nowo\JoinLinkKitBundle\Tests\Fixtures\AuthKit\FakeAuthKitBundle;
use Nowo\JoinLinkKitBundle\Tests\Fixtures\Host\BoardProvider;
use Nowo\JoinLinkKitBundle\Tests\Fixtures\Host\HostHooks;
use Nowo\JoinLinkKitBundle\Tests\Fixtures\Host\OwnerAccessChecker;
use Nowo\JoinLinkKitBundle\Tests\Support\TestDatabase;
use Nowo\UiKitBundle\NowoUiKitBundle;
use Psr\Log\NullLogger;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Bundle\SecurityBundle\SecurityBundle;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\DependencyInjection\Argument\TaggedIteratorArgument;
use Symfony\Component\DependencyInjection\Compiler\PassConfig;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\DependencyInjection\Reference;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;
use Twig\Extra\TwigExtraBundle\TwigExtraBundle;

use function array_replace_recursive;
use function dirname;
use function getmypid;
use function is_string;
use function md5;
use function serialize;
use function sys_get_temp_dir;

/**
 * Kernel of the integration tests: FrameworkBundle, DoctrineBundle, SecurityBundle, the bundle and the DB-backed
 * `board` provider; with `web`, TwigBundle, UiKit and FormKit too, sessions, CSRF and the pages' routes plus a host
 * `/login` and `/register`. The clock is a MockClock (2026-12-13 10:00 UTC), the logger a {@see RecordingLogger}.
 *
 * Host kinds (REQ-ARCH-001): `standard` = default entity manager, attribute mapping, provider by
 * `#[AsJoinResourceProvider]`, the host checker `test.access_checker`; `ddd` = a second connection and entity manager
 * `join`, XML mapping, provider by explicit tag on that connection, own actor resolver; `named` = the default entity
 * manager is `main`; `first` = no default entity manager declared.
 */
final class TestKernel extends Kernel
{
    use MicroKernelTrait;

    /**
     * @param array<string, mixed> $bundleConfig `nowo_join_link_kit` configuration (merged over the host defaults)
     * @param array<string, bool> $features web (pages), host_templates (project dir with templates/bundles/NowoJoinLinkKitBundle), no_csrf (with web: form CSRF off), auditkit (synthetic recorder), authkit (parameter nowo_auth_kit.registration_mode), authkit_first / authkit_last (a stand-in AuthKit bundle registered before / after this bundle, with its sign-in and sign-up routes), scheduler, no_security, quiet, no_debug
     * @param 'ddd'|'first'|'named'|'standard' $host
     */
    public function __construct(
        private readonly array $bundleConfig = [],
        private readonly array $features = [],
        private readonly string $host = 'standard',
    ) {
        parent::__construct('test', !($features['no_debug'] ?? false));
    }

    public function registerBundles(): iterable
    {
        yield new FrameworkBundle();
        yield new DoctrineBundle();
        if (!$this->feature('no_security')) {
            yield new SecurityBundle();
        }
        if ($this->feature('authkit_first')) {
            yield new FakeAuthKitBundle();
        }
        if ($this->feature('web')) {
            yield new TwigBundle();
            yield new TwigExtraBundle();
            yield new NowoUiKitBundle();
            yield new NowoFormKitBundle();
        }
        yield new NowoJoinLinkKitBundle();
        if ($this->feature('authkit_last')) {
            yield new FakeAuthKitBundle();
        }
    }

    public function getProjectDir(): string
    {
        return $this->feature('host_templates') ? sys_get_temp_dir() . '/nowo-join-link-kit-project' : dirname(__DIR__, 3);
    }

    public function getCacheDir(): string
    {
        return self::cacheRoot() . '/' . $this->id() . '/cache';
    }

    public function getLogDir(): string
    {
        return self::cacheRoot() . '/' . $this->id() . '/log';
    }

    /**
     * Compiled containers of this test process (a fresh compile per run, so the extension and passes really run).
     */
    public static function cacheRoot(): string
    {
        return sys_get_temp_dir() . '/nowo-join-link-kit-kernel/' . getmypid();
    }

    /**
     * The host sign-in / sign-up pages of the tests.
     */
    public function hostPage(): Response
    {
        return new Response('host page');
    }

    protected function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->import('.', 'nowo_join_link_kit');
        $routes->add('app_login', '/login')->controller('kernel::hostPage');
        $routes->add('app_register', '/register')->controller('kernel::hostPage');
        if ($this->feature('authkit_first') || $this->feature('authkit_last')) {
            $routes->add('nowo_auth_kit_login', '/auth/login')->controller('kernel::hostPage');
            $routes->add('host_sign_up', '/auth/sign-up')->controller('kernel::hostPage');
        }
    }

    protected function build(ContainerBuilder $container): void
    {
        $container->register('test.mock_clock', MockClock::class)->setArguments(['2026-12-13 10:00:00', 'UTC'])->setPublic(true);
        $container->register('logger', $this->feature('quiet') ? NullLogger::class : RecordingLogger::class)->setPublic(true);
        $container->register('test.audit', RecordingAuditSink::class)->setPublic(true);
        $container->register('test.monolog_processors', TaggedProcessors::class)->setArguments([new TaggedIteratorArgument('monolog.processor')])->setPublic(true);
        $container->register('test.hooks', HostHooks::class)->setPublic(true);
        $container->register('test.access_checker', OwnerAccessChecker::class)->setPublic(true);
        $connection = new Reference($this->host === 'ddd' ? 'doctrine.dbal.join_connection' : 'doctrine.dbal.default_connection');
        $provider   = $container->register(BoardProvider::class, BoardProvider::class)->setArguments([$connection, new Reference('test.hooks')])->setPublic(true);
        if ($this->host === 'ddd') {
            $provider->addTag('nowo_join_link_kit.resource_provider', ['type' => 'board']);
        } else {
            $provider->setAutoconfigured(true);
        }
        if ($this->feature('auditkit')) {
            $container->register(ActionLogRecorderInterface::class)->setSynthetic(true)->setPublic(true);
        }
        if ($this->feature('authkit')) {
            $mode = $this->bundleConfig['_authkit_mode'] ?? null;
            $container->setParameter('nowo_auth_kit.registration_mode', is_string($mode) ? $mode : 'invite_only');
        }
        $container->addCompilerPass(new TestOverridesPass(), PassConfig::TYPE_BEFORE_OPTIMIZATION, -1000);
    }

    protected function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', [
            'test'                  => true,
            'secret'                => 'join-link-kit-test',
            'http_method_override'  => false,
            'handle_all_throwables' => true,
            'php_errors'            => ['log' => true],
            'translator'            => ['fallbacks' => ['en']],
            // The limiter state survives the services reset between browser requests, like a real shared pool.
            'cache'        => ['app' => 'cache.adapter.array', 'pools' => ['test.limiter_pool' => ['adapter' => 'cache.adapter.filesystem', 'public' => true]]],
            'rate_limiter' => [],
            'scheduler'    => $this->feature('scheduler'),
            'messenger'    => $this->feature('scheduler') ? [] : false,
        ]);
        $url = TestDatabase::url();
        $container->extension('doctrine', match ($this->host) {
            'ddd' => [
                'dbal' => ['default_connection' => 'default', 'connections' => ['default' => ['url' => $url], 'join' => ['url' => $url]]],
                'orm'  => ['default_entity_manager' => 'default', 'entity_managers' => [
                    'default' => ['connection' => 'default'],
                    'join'    => ['connection' => 'join'],
                ]],
            ],
            'named' => ['dbal' => ['url' => $url], 'orm' => ['default_entity_manager' => 'main', 'entity_managers' => ['main' => ['connection' => 'default']]]],
            'first' => ['dbal' => ['url' => $url], 'orm' => ['entity_managers' => ['primary' => ['connection' => 'default'], 'secondary' => ['connection' => 'default']]]],
            default => ['dbal' => ['url' => $url], 'orm' => ['entity_managers' => ['default' => ['connection' => 'default']]]],
        });
        if (!$this->feature('no_security')) {
            $container->extension('security', [
                'providers' => ['memory' => ['memory' => ['users' => [
                    'alice' => ['password' => 'x', 'roles' => ['ROLE_USER']],
                    'carol' => ['password' => 'x', 'roles' => ['ROLE_USER']],
                    'guest' => ['password' => 'x', 'roles' => ['ROLE_GUEST']],
                ]]]],
                'role_hierarchy' => ['ROLE_ADMIN' => ['ROLE_USER']],
                'firewalls'      => ['main' => ['lazy' => true, 'provider' => 'memory']],
            ]);
        }
        if ($this->feature('web')) {
            $container->extension('framework', [
                'router'          => ['utf8' => true],
                'session'         => ['storage_factory_id' => 'session.storage.factory.mock_file'],
                'csrf_protection' => true,
                'form'            => $this->feature('no_csrf') ? ['csrf_protection' => false] : true,
                'validation'      => true,
                'property_access' => true,
            ]);
            $container->extension('twig', ['strict_variables' => true]);
        }
        $defaults = ['audit' => ['auditkit' => false, 'sink' => 'test.audit'], 'rate_limit' => ['cache_pool' => 'test.limiter_pool']];
        if (!$this->feature('web')) {
            $defaults['web'] = ['enabled' => false];
        } else {
            $defaults['web'] = ['login_route' => 'app_login', 'register_route' => 'app_register'];
        }
        $defaults += $this->host === 'ddd'
            ? ['doctrine' => ['entity_manager' => 'join', 'mapping' => 'xml'], 'security' => ['access_checker' => 'test.access_checker']]
            : ['doctrine' => ['mapping' => $this->host === 'standard' ? 'attribute' : 'xml'], 'security' => ['access_checker' => 'test.access_checker']];
        $config = array_replace_recursive($defaults, $this->bundleConfig);
        unset($config['_authkit_mode']);
        $container->extension('nowo_join_link_kit', $config);
    }

    private function feature(string $name): bool
    {
        return $this->features[$name] ?? false;
    }

    private function id(): string
    {
        return md5(serialize([$this->bundleConfig, $this->features, $this->host, TestDatabase::url()]));
    }
}
