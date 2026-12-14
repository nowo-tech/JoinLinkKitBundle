<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Tests\Integration\DependencyInjection;

use Nowo\JoinLinkKitBundle\Application\JoinLinkSettings;
use Nowo\JoinLinkKitBundle\Bridge\AuditKit\AuditKitJoinLinkAuditSink;
use Nowo\JoinLinkKitBundle\Bridge\AuthKit\AuthKitRegistrationAvailability;
use Nowo\JoinLinkKitBundle\Bridge\Monolog\RedactJoinTokensProcessor;
use Nowo\JoinLinkKitBundle\Bridge\Scheduler\JoinLinkPurgeSchedule;
use Nowo\JoinLinkKitBundle\Domain\Link\GrantMode;
use Nowo\JoinLinkKitBundle\Domain\Model\ResourceType;
use Nowo\JoinLinkKitBundle\Domain\Port\JoinLinkAccessCheckerInterface;
use Nowo\JoinLinkKitBundle\Domain\Port\JoinLinkAuditSinkInterface;
use Nowo\JoinLinkKitBundle\Domain\Port\JoinRegistrationAvailabilityInterface;
use Nowo\JoinLinkKitBundle\Domain\Port\JoinUrlGeneratorInterface;
use Nowo\JoinLinkKitBundle\Infrastructure\Support\NullJoinUrlGenerator;
use Nowo\JoinLinkKitBundle\Infrastructure\Support\PsrLogAuditSink;
use Nowo\JoinLinkKitBundle\Infrastructure\Symfony\DependencyInjection\ConfigurationTree;
use Nowo\JoinLinkKitBundle\Infrastructure\Symfony\DependencyInjection\Requirement;
use Nowo\JoinLinkKitBundle\Infrastructure\Symfony\Security\AllowAllJoinLinkAccessChecker;
use Nowo\JoinLinkKitBundle\Infrastructure\Symfony\Security\ConfigurableJoinLinkAccessChecker;
use Nowo\JoinLinkKitBundle\Infrastructure\Symfony\Security\OpenRegistrationAvailability;
use Nowo\JoinLinkKitBundle\Tests\Fixtures\Application\TaggedProcessors;
use Nowo\JoinLinkKitBundle\Tests\Integration\Kernel\KernelTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\DependencyInjection\Exception\InvalidArgumentException;

/**
 * The strict configuration tree and what it wires: resource types, bounds, the access checker choice, the audit sink,
 * the AuthKit bridge, the scheduler and the invalid values the tree refuses.
 */
final class ConfigurationTest extends KernelTestCase
{
    #[Test]
    public function resourceTypesAndTransactionSettingsAreApplied(): void
    {
        $this->boot([
            'resource_types' => ['board' => ['default_role' => 'editor', 'default_expires_in' => 'P1D', 'min_expires_in' => 'PT10M', 'max_expires_in' => 'P30D', 'max_uses_limit' => 50, 'manage_roles' => ['ROLE_ADMIN']]],
            'transaction'    => ['grant_mode' => 'after_commit'],
            'retention'      => ['closed_days' => 7],
            'rate_limit'     => ['issue' => ['enabled' => false], 'accept' => ['policy' => 'token_bucket']],
            'security'       => ['access_checker' => null],
            'audit'          => ['sink' => null, 'auditkit' => true],
        ], [], 'standard', false);
        $settings = $this->service(JoinLinkSettings::class, JoinLinkSettings::class);
        $type     = $settings->type(new ResourceType('board'));
        self::assertSame('editor', $type->defaultRole->value);
        self::assertSame(86400, $type->defaultExpiresIn);
        self::assertSame(600, $type->minExpiresIn);
        self::assertSame(50, $type->maxUsesLimit);
        self::assertSame(GrantMode::AfterCommit, $settings->grantMode);
        self::assertSame(7, $settings->closedDays);
        self::assertSame('participant', $settings->type(new ResourceType('plan'))->defaultRole->value);
        self::assertInstanceOf(ConfigurableJoinLinkAccessChecker::class, $this->container()->get(JoinLinkAccessCheckerInterface::class));
        self::assertInstanceOf(PsrLogAuditSink::class, $this->container()->get(JoinLinkAuditSinkInterface::class), 'no AuditKit recorder: the log sink');
        self::assertFalse($this->container()->has(AuditKitJoinLinkAuditSink::class));
        self::assertInstanceOf(NullJoinUrlGenerator::class, $this->container()->get(JoinUrlGeneratorInterface::class));
        self::assertInstanceOf(OpenRegistrationAvailability::class, $this->container()->get(JoinRegistrationAvailabilityInterface::class));
    }

    #[Test]
    public function bridgesSwitchOnWhenTheirPackagesArePresent(): void
    {
        $this->boot(['audit' => ['sink' => null, 'auditkit' => true], 'security' => ['access_checker' => 'allow_all', 'allow_unauthenticated' => true], 'scheduler' => ['enabled' => true, 'frequency' => '6 hours'], '_authkit_mode' => 'always'], ['auditkit' => true, 'authkit' => true, 'scheduler' => true], 'standard', false);
        self::assertTrue($this->container()->has(AuditKitJoinLinkAuditSink::class));
        self::assertInstanceOf(AllowAllJoinLinkAccessChecker::class, $this->container()->get(JoinLinkAccessCheckerInterface::class));
        $availability = $this->container()->get(JoinRegistrationAvailabilityInterface::class);
        self::assertInstanceOf(AuthKitRegistrationAvailability::class, $availability);
        self::assertTrue($availability->canSelfRegister());
        self::assertTrue($this->container()->has(JoinLinkPurgeSchedule::class));
    }

    #[Test]
    public function theLogRedactionIsOnByDefaultAndCanBeTurnedOff(): void
    {
        $this->boot();
        $processors = [...$this->service('test.monolog_processors', TaggedProcessors::class)->processors];
        self::assertCount(1, $processors);
        self::assertInstanceOf(RedactJoinTokensProcessor::class, $processors[0]);

        $this->boot(['security' => ['redact_log_tokens' => false]]);
        self::assertSame([], [...$this->service('test.monolog_processors', TaggedProcessors::class)->processors]);
    }

    #[Test]
    public function anExplicitAvailabilityWinsOverAuthKit(): void
    {
        $this->boot(['web' => ['registration_availability' => OpenRegistrationAvailability::class], '_authkit_mode' => 'invite_only'], ['authkit' => true], 'standard', false);
        self::assertInstanceOf(OpenRegistrationAvailability::class, $this->container()->get(JoinRegistrationAvailabilityInterface::class));
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function invalid(): iterable
    {
        yield 'type name' => [['resource_types' => ['Board' => []]]];
        yield 'bounds order' => [['resource_types' => ['board' => ['default_expires_in' => 'P1D', 'max_expires_in' => 'PT12H']]]];
        yield 'required roles' => [['security' => ['access_roles' => null]]];
        yield 'duration syntax' => [['resource_types' => ['board' => ['max_expires_in' => 'P1Y']]]];
        yield 'duration T' => [['resource_types' => ['board' => ['max_expires_in' => 'P1DT']]]];
        yield 'role' => [['resource_types' => ['board' => ['default_role' => 'Owner']]]];
        yield 'prefix' => [['doctrine' => ['table_prefix' => 'Bad-']]];
        yield 'interval' => [['rate_limit' => ['miss' => ['interval' => 'soon']]]];
        yield 'path' => [['web' => ['path_prefix' => 'j']]];
        yield 'pending ttl' => [['web' => ['pending_ttl' => 'PT10S']]];
        yield 'roles' => [['security' => ['access_roles' => ['user']]]];
        yield 'roles type' => [['security' => ['manage_roles' => 'ROLE_ADMIN']]];
        yield 'allow all' => [['security' => ['access_checker' => 'allow_all']]];
        yield 'unknown key' => [['ui' => ['enabled' => true]]];
    }

    /**
     * @param array<string, mixed> $config
     */
    #[Test]
    #[DataProvider('invalid')]
    public function invalidConfigurationIsRefused(array $config): void
    {
        $this->expectException(InvalidConfigurationException::class);
        $this->boot($config, [], 'standard', false);
    }

    #[Test]
    public function durationsParse(): void
    {
        self::assertSame(90061, ConfigurationTree::seconds('P1DT1H1M1S'));
        self::assertNull(ConfigurationTree::seconds('P'));
        self::assertNull(ConfigurationTree::seconds(5));
    }

    #[Test]
    public function anUnmetRequirementThrowsItsMessage(): void
    {
        Requirement::check(true, 'never thrown');
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('needs symfony/scheduler');
        Requirement::check(false, 'nowo_join_link_kit.scheduler.enabled needs symfony/scheduler and symfony/messenger.');
    }
}
