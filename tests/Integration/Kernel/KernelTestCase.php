<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Tests\Integration\Kernel;

use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Nowo\JoinLinkKitBundle\Application\JoinLinkOperations;
use Nowo\JoinLinkKitBundle\Tests\Fixtures\Host\HostHooks;
use Nowo\JoinLinkKitBundle\Tests\Fixtures\Host\OwnerAccessChecker;
use Nowo\JoinLinkKitBundle\Tests\Support\TestDatabase;
use PHPUnit\Framework\TestCase;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\Filesystem\Filesystem;

use function glob;
use function sys_get_temp_dir;

use const GLOB_ONLYDIR;

/**
 * Boots {@see TestKernel} with a configuration, creates the bundle's and the host's tables (boards b1, b2; alice
 * manages both) and runs commands. The compiled containers live in a directory per test process, so the
 * extension, the configuration tree and the compiler passes really run (coverage).
 */
abstract class KernelTestCase extends TestCase
{
    protected ?TestKernel $kernel = null;

    /**
     * Removes the compiled containers of earlier test processes (this process compiles into its own directory).
     */
    public static function setUpBeforeClass(): void
    {
        $files = new Filesystem();
        foreach (glob(sys_get_temp_dir() . '/nowo-join-link-kit-kernel/*', GLOB_ONLYDIR) ?: [] as $dir) {
            if ($dir !== TestKernel::cacheRoot()) {
                $files->remove($dir);
            }
        }
    }

    protected function tearDown(): void
    {
        $this->kernel?->shutdown();
        $this->kernel = null;
    }

    /**
     * @param array<string, mixed> $config
     * @param array<string, bool> $features
     * @param 'ddd'|'first'|'named'|'standard' $host
     */
    protected function boot(array $config = [], array $features = [], string $host = 'standard', bool $schema = true): ContainerInterface
    {
        $this->kernel?->shutdown();
        $this->kernel = new TestKernel($config, $features, $host);
        $this->kernel->boot();
        $pool = $this->container()->get('test.limiter_pool');
        self::assertInstanceOf(CacheItemPoolInterface::class, $pool);
        $pool->clear();
        if ($schema) {
            $manager = $this->container()->get('nowo_join_link_kit.entity_manager');
            self::assertInstanceOf(EntityManagerInterface::class, $manager);
            $tool    = new SchemaTool($manager);
            $classes = $manager->getMetadataFactory()->getAllMetadata();
            $tool->dropSchema($classes);
            $tool->createSchema($classes);
            TestDatabase::createHostTables($this->connection());
            $this->connection()->insert('host_board', ['id' => 'b1', 'title' => 'Saturday ride', 'closed' => 0, 'capacity' => null]);
            $this->connection()->insert('host_board', ['id' => 'b2', 'title' => 'Sunday ride', 'closed' => 0, 'capacity' => null]);
        }

        return $this->container();
    }

    /**
     * The test container of the booted kernel.
     *
     * @phpstan-impure
     */
    protected function container(): ContainerInterface
    {
        self::assertNotNull($this->kernel);
        $container = $this->kernel->getContainer()->get('test.service_container');
        self::assertInstanceOf(ContainerInterface::class, $container);

        return $container;
    }

    /**
     * A service of the expected class.
     *
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    protected function service(string $id, string $class): object
    {
        $service = $this->container()->get($id);
        self::assertInstanceOf($class, $service);

        return $service;
    }

    /**
     * The bundle's connection (also the provider's one).
     */
    protected function connection(): Connection
    {
        return $this->service('nowo_join_link_kit.connection', Connection::class);
    }

    protected function operations(): JoinLinkOperations
    {
        return $this->service(JoinLinkOperations::class, JoinLinkOperations::class);
    }

    protected function hooks(): HostHooks
    {
        return $this->service('test.hooks', HostHooks::class);
    }

    protected function checker(): OwnerAccessChecker
    {
        return $this->service('test.access_checker', OwnerAccessChecker::class);
    }

    /**
     * Runs a command.
     *
     * @param array<string, mixed> $input
     */
    protected function command(string $name, array $input = []): CommandTester
    {
        self::assertNotNull($this->kernel);
        $tester = new CommandTester((new Application($this->kernel))->find($name));
        $tester->execute($input, ['interactive' => false]);

        return $tester;
    }
}
