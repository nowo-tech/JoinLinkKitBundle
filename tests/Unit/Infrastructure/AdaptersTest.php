<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use Nowo\AuditKitBundle\ActionLog\ActionLogRecorderInterface;
use Nowo\JoinLinkKitBundle\Application\ProviderRegistry;
use Nowo\JoinLinkKitBundle\Application\TokenFactory;
use Nowo\JoinLinkKitBundle\Bridge\AuditKit\AuditKitJoinLinkAuditSink;
use Nowo\JoinLinkKitBundle\Bridge\AuthKit\AuthKitRegistrationAvailability;
use Nowo\JoinLinkKitBundle\Bridge\Scheduler\JoinLinkPurgeSchedule;
use Nowo\JoinLinkKitBundle\Domain\Audit\JoinLinkAuditRecord;
use Nowo\JoinLinkKitBundle\Domain\Exception\JoinRateLimitedException;
use Nowo\JoinLinkKitBundle\Domain\Exception\JoinRefusedException;
use Nowo\JoinLinkKitBundle\Domain\Link\JoinGrantResult;
use Nowo\JoinLinkKitBundle\Domain\Link\JoinLinkSnapshot;
use Nowo\JoinLinkKitBundle\Domain\Link\JoinPreview;
use Nowo\JoinLinkKitBundle\Domain\Model\ActorRef;
use Nowo\JoinLinkKitBundle\Domain\Model\GrantRole;
use Nowo\JoinLinkKitBundle\Domain\Model\JoinLinkId;
use Nowo\JoinLinkKitBundle\Domain\Model\ResourceRef;
use Nowo\JoinLinkKitBundle\Domain\Model\ResourceType;
use Nowo\JoinLinkKitBundle\Domain\Model\TokenHash;
use Nowo\JoinLinkKitBundle\Domain\Port\JoinRateLimiterInterface;
use Nowo\JoinLinkKitBundle\Domain\Provider\AbstractJoinResourceProvider;
use Nowo\JoinLinkKitBundle\Infrastructure\Doctrine\Entity\JoinLink;
use Nowo\JoinLinkKitBundle\Infrastructure\Doctrine\Entity\JoinLinkAcceptance;
use Nowo\JoinLinkKitBundle\Infrastructure\Doctrine\Entity\JoinLinkResourceLock;
use Nowo\JoinLinkKitBundle\Infrastructure\Support\NullJoinUrlGenerator;
use Nowo\JoinLinkKitBundle\Infrastructure\Support\PsrLogAuditSink;
use Nowo\JoinLinkKitBundle\Infrastructure\Support\SymfonyJoinRateLimiter;
use Nowo\JoinLinkKitBundle\Infrastructure\Support\UuidV7IdGenerator;
use Nowo\JoinLinkKitBundle\Infrastructure\Symfony\Attribute\AsJoinResourceProvider;
use Nowo\JoinLinkKitBundle\Infrastructure\Symfony\Event\JoinLinkAccessCheckEvent;
use Nowo\JoinLinkKitBundle\Infrastructure\Symfony\Routing\JoinLinkRouteLoader;
use Nowo\JoinLinkKitBundle\Infrastructure\Symfony\Security\AllowAllJoinLinkAccessChecker;
use Nowo\JoinLinkKitBundle\Infrastructure\Symfony\Security\ConfigurableJoinLinkAccessChecker;
use Nowo\JoinLinkKitBundle\Infrastructure\Symfony\Security\JoinLinkGuard;
use Nowo\JoinLinkKitBundle\Infrastructure\Symfony\Security\OpenRegistrationAvailability;
use Nowo\JoinLinkKitBundle\Infrastructure\Symfony\Security\SecurityActorResolver;
use Nowo\JoinLinkKitBundle\Infrastructure\Symfony\Web\ClientKeyFactory;
use Nowo\JoinLinkKitBundle\Infrastructure\Symfony\Web\JoinClientKeyFactoryInterface;
use Nowo\JoinLinkKitBundle\Infrastructure\Symfony\Web\PendingJoinStore;
use Nowo\JoinLinkKitBundle\Tests\Fixtures\Application\RecordingLogger;
use Nowo\JoinLinkKitBundle\Tests\Fixtures\Host\BoardProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\InMemoryStorage;
use Symfony\Component\Security\Core\Role\RoleHierarchy;
use Symfony\Component\Security\Core\User\InMemoryUser;

use function hash;
use function str_repeat;

/**
 * The small adapters: audit sinks, rate limiter, ids, checkers, guard, actor resolver, client keys, the session entry,
 * the route loader, the registration availabilities, the scheduler bridge and the read-only entities.
 */
final class AdaptersTest extends TestCase
{
    #[Test]
    public function auditSinksForwardTheFlatRecord(): void
    {
        $record = new JoinLinkAuditRecord(JoinLinkAuditRecord::ISSUED, new JoinLinkId('01936f2a-0000-7000-8000-000000000001'), ResourceRef::of('board', 'b1'), new ActorRef('alice'), ['hint' => 'AbCd']);
        $logger = new RecordingLogger();
        (new PsrLogAuditSink($logger, 'info'))->record($record);
        self::assertSame([['info', 'Join link audit.', $record->toArray()]], $logger->records);

        $recorder = $this->createMock(ActionLogRecorderInterface::class);
        $recorder->expects(self::once())->method('recordAndFlush')->with('join_link_kit.issued', null, null, $record->toArray(), 'board:b1');
        (new AuditKitJoinLinkAuditSink($recorder))->record($record);
    }

    #[Test]
    public function theRateLimiterHashesKeysAndReportsRetryAfter(): void
    {
        $factory = new RateLimiterFactory(['id' => 'x', 'policy' => 'fixed_window', 'limit' => 1, 'interval' => '1 minute'], new InMemoryStorage());
        $limiter = new SymfonyJoinRateLimiter([JoinRateLimiterInterface::MISS => $factory, JoinRateLimiterInterface::ACCEPT => null]);
        $limiter->consume(JoinRateLimiterInterface::ACCEPT, 'actor:a');
        $limiter->consume(JoinRateLimiterInterface::PREVIEW, 'client:a');
        $limiter->consume(JoinRateLimiterInterface::MISS, 'client:a');
        $limiter->consume(JoinRateLimiterInterface::MISS, 'client:b');
        try {
            $limiter->consume(JoinRateLimiterInterface::MISS, 'client:a');
            self::fail('not limited');
        } catch (JoinRateLimitedException $e) {
            self::assertGreaterThanOrEqual(1, $e->retryAfter);
            self::assertLessThanOrEqual(61, $e->retryAfter);
        }
    }

    #[Test]
    public function idsAreUuidV7AndUrlsAreOptional(): void
    {
        $ids = new UuidV7IdGenerator();
        self::assertMatchesRegularExpression('/\A[0-9a-f]{8}-[0-9a-f]{4}-7/', $ids->linkId()->value);
        self::assertMatchesRegularExpression('/\A[0-9a-f]{8}-[0-9a-f]{4}-7/', $ids->acceptanceId());
        self::assertNull((new NullJoinUrlGenerator())->url(TokenFactory::generate()));
    }

    #[Test]
    public function checkersDenyByDefault(): void
    {
        $board     = ResourceRef::of('board', 'b1');
        $hierarchy = new RoleHierarchy(['ROLE_ADMIN' => ['ROLE_BOARD_OWNER']]);
        $checker   = new ConfigurableJoinLinkAccessChecker(['ROLE_ADMIN'], ['board' => ['ROLE_BOARD_OWNER'], 'plan' => null], $hierarchy);
        self::assertFalse((new ConfigurableJoinLinkAccessChecker())->canManage(new InMemoryUser('a', null, ['ROLE_ADMIN']), $board));
        self::assertTrue($checker->canManage(new InMemoryUser('a', null, ['ROLE_ADMIN']), $board));
        self::assertFalse($checker->canManage(new InMemoryUser('a', null, ['ROLE_USER']), $board));
        self::assertTrue($checker->canManage(new InMemoryUser('a', null, ['ROLE_ADMIN']), ResourceRef::of('plan', 'p')));
        self::assertFalse($checker->canManage(new stdClass(), $board));
        self::assertFalse($checker->canManage(null, $board));
        self::assertTrue((new ConfigurableJoinLinkAccessChecker(['ROLE_ADMIN']))->canManage(new InMemoryUser('a', null, ['ROLE_ADMIN']), $board));
        self::assertTrue($checker->canIssueByRef(new ActorRef('a'), $board));
        $allowAll = new AllowAllJoinLinkAccessChecker();
        self::assertTrue($allowAll->canManage(null, $board));
        self::assertTrue($allowAll->canIssueByRef(new ActorRef('a'), $board));
    }

    #[Test]
    public function theGuardAppliesTheEventAndTheJoinRoles(): void
    {
        $board      = ResourceRef::of('board', 'b1');
        $dispatcher = new EventDispatcher();
        $guard      = new JoinLinkGuard(new AllowAllJoinLinkAccessChecker(), $dispatcher, false, false, ['ROLE_MEMBER'], new RoleHierarchy(['ROLE_ADMIN' => ['ROLE_MEMBER']]));
        self::assertFalse($guard->canManage(null, $board), 'no user, no unauthenticated access');
        self::assertTrue($guard->canManage(new stdClass(), $board));
        self::assertFalse($guard->hidesForbidden());
        self::assertTrue($guard->canIssueByRef(new ActorRef('a'), $board));
        $dispatcher->addListener('nowo_join_link_kit.access_check', static function (JoinLinkAccessCheckEvent $event): void {
            $event->deny();
        });
        self::assertFalse($guard->canManage(new stdClass(), $board));
        self::assertTrue((new JoinLinkGuard(new AllowAllJoinLinkAccessChecker(), new EventDispatcher(), true))->canManage(null, $board));

        self::assertFalse($guard->canJoin(null));
        self::assertTrue($guard->canJoin(new stdClass()));
        self::assertTrue($guard->canJoin(new InMemoryUser('a', null, ['ROLE_ADMIN'])));
        self::assertFalse($guard->canJoin(new InMemoryUser('a', null, ['ROLE_USER'])));
        self::assertTrue((new JoinLinkGuard(new AllowAllJoinLinkAccessChecker(), new EventDispatcher(), false, true, []))->canJoin(new InMemoryUser('a', null, [])));
    }

    #[Test]
    public function theActorIsTheUserIdentifier(): void
    {
        $resolver = new SecurityActorResolver();
        self::assertSame('alice', $resolver->fromUser(new InMemoryUser('alice', null))?->value);
        self::assertNull($resolver->fromUser(new stdClass()));
        self::assertNull($resolver->fromUser(new InMemoryUser(' padded', null)));
    }

    #[Test]
    public function clientKeysHashTheNetwork(): void
    {
        $keys = self::clientKeys('salt');
        $v4   = $keys->fromRequest(Request::create('/', server: ['REMOTE_ADDR' => '203.0.113.7']));
        self::assertSame(hash('sha256', 'salt|203.0.113.7'), $v4->value);
        $a = $keys->fromRequest(Request::create('/', server: ['REMOTE_ADDR' => '2001:db8:1:2:aaaa::1']));
        $b = $keys->fromRequest(Request::create('/', server: ['REMOTE_ADDR' => '2001:db8:1:2:bbbb::9']));
        self::assertSame($a->value, $b->value, 'one /64');
        self::assertSame(hash('sha256', 'salt|2001:db8:1:2::/64'), $a->value);
        self::assertSame(hash('sha256', 'salt|unknown'), $keys->fromRequest(Request::create('/', server: ['REMOTE_ADDR' => 'not-an-ip']))->value);
        self::assertSame($v4->value, $keys->fromRequest(Request::create('/', server: ['REMOTE_ADDR' => '::ffff:203.0.113.7']))->value, 'an IPv4-mapped address buckets by its IPv4');
        self::assertNotSame($v4->value, $keys->fromRequest(Request::create('/', server: ['REMOTE_ADDR' => '::ffff:203.0.113.8']))->value);
        self::assertNotSame($v4->value, (new ClientKeyFactory('other'))->fromRequest(Request::create('/', server: ['REMOTE_ADDR' => '203.0.113.7']))->value);
        self::assertSame($v4->value, $keys->fromIp('203.0.113.7')->value, 'the public helper matches the pages');
        self::assertSame($a->value, $keys->fromIp('2001:db8:1:2:cccc::5')->value);
        self::assertSame(hash('sha256', 'salt|unknown'), $keys->fromIp(null)->value);
    }

    #[Test]
    public function theSessionEntryExpiresAndRefusesTampering(): void
    {
        $clock   = new MockClock('2026-12-13 10:00:00');
        $store   = new PendingJoinStore($clock, 60);
        $request = Request::create('/j');
        self::assertNull($store->get($request), 'no session');
        $store->clear($request);
        $request->setSession(new Session(new MockArraySessionStorage()));
        $hash = new TokenHash(hash('sha256', 'x'));
        $id   = new JoinLinkId('01936f2a-0000-7000-8000-000000000001');
        $store->put($request, $hash, $id);
        self::assertTrue($store->get($request)?->hash->equals($hash));
        self::assertSame(['hash' => $hash->hex, 'link' => $id->value, 'at' => $clock->now()->getTimestamp()], $request->getSession()->get(PendingJoinStore::KEY));
        $clock->sleep(61);
        self::assertNull($store->get($request));
        self::assertFalse($request->getSession()->has(PendingJoinStore::KEY));

        $request->getSession()->set(PendingJoinStore::KEY, ['hash' => 'zz', 'link' => $id->value, 'at' => $clock->now()->getTimestamp()]);
        self::assertNull($store->get($request));
        self::assertFalse($request->getSession()->has(PendingJoinStore::KEY));
        $request->getSession()->set(PendingJoinStore::KEY, 'garbage');
        self::assertNull($store->get($request));
        $store->put($request, $hash, $id);
        $store->clear($request);
        self::assertFalse($request->getSession()->has(PendingJoinStore::KEY));
    }

    #[Test]
    public function theRouteLoaderRegistersNothingWhileOff(): void
    {
        self::assertCount(0, (new JoinLinkRouteLoader())->load('.'));
        $routes = (new JoinLinkRouteLoader('/join'))->load('.');
        self::assertSame(['nowo_join_link_kit_accept', 'nowo_join_link_kit_show', 'nowo_join_link_kit_open'], array_keys($routes->all()));
        self::assertSame('/join/{token}', $routes->get('nowo_join_link_kit_open')?->getPath());
        self::assertSame(['POST'], $routes->get('nowo_join_link_kit_accept')?->getMethods());
        self::assertTrue((new JoinLinkRouteLoader())->supports('.', 'nowo_join_link_kit'));
        self::assertFalse((new JoinLinkRouteLoader())->supports('.', 'annotation'));
    }

    #[Test]
    public function registrationIsOpenOnlyWhenTheHostSaysSo(): void
    {
        self::assertTrue((new OpenRegistrationAvailability())->canSelfRegister());
        self::assertTrue((new AuthKitRegistrationAvailability('always'))->canSelfRegister());
        foreach (['invite_only', 'disabled', 'first_user_only'] as $mode) {
            self::assertFalse((new AuthKitRegistrationAvailability($mode))->canSelfRegister(), $mode);
        }
    }

    #[Test]
    public function theScheduleRunsThePurge(): void
    {
        $messages = (new JoinLinkPurgeSchedule('1 hour'))->getSchedule()->getRecurringMessages();
        self::assertCount(1, $messages);
        self::assertStringContainsString('1 hour', (string) $messages[0]->getTrigger());
    }

    #[Test]
    public function theRegistryChecksTheProviderType(): void
    {
        $connection = $this->createMock(Connection::class);
        $registry   = new ProviderRegistry(new ServiceLocator(['board' => static fn (): BoardProvider => new BoardProvider($connection), 'plan' => static fn (): BoardProvider => new BoardProvider($connection)]), ['board', 'plan']);
        self::assertNotNull($registry->find(new ResourceType('board')));
        self::assertNull($registry->find(new ResourceType('plan')), 'a provider of another type is ignored');
        self::assertNull($registry->find(new ResourceType('room')));
        self::assertSame(['board', 'plan'], $registry->types());
        self::assertSame('board', (new AsJoinResourceProvider('board'))->type);
    }

    #[Test]
    public function theProviderBaseRefusesRolesOutsideTheList(): void
    {
        $provider = new class('room') extends AbstractJoinResourceProvider {
            public function preview(ResourceRef $resource): ?JoinPreview
            {
                return null;
            }

            public function isMember(ResourceRef $resource, ActorRef $joiner): bool
            {
                return false;
            }

            public function grant(ResourceRef $resource, ActorRef $joiner, GrantRole $role, JoinLinkSnapshot $link): JoinGrantResult
            {
                return JoinGrantResult::Granted;
            }
        };
        $room = ResourceRef::of('room', 'r1');
        self::assertSame('/', $provider->landingPath($room));
        $provider->validateGrant($room, new ActorRef('a'), new GrantRole('participant'));
        $this->expectException(JoinRefusedException::class);
        $provider->validateGrant($room, new ActorRef('a'), new GrantRole('owner'));
    }

    #[Test]
    public function theReadOnlyEntitiesHoldTheirColumns(): void
    {
        $now  = new DateTimeImmutable();
        $link = new JoinLink('id', 'board', 'b1', 'participant', null, str_repeat('a', 64), 'AbCd', 'alice', $now, $now, null, 0, null, null, null, null, 0);
        self::assertSame('b1', $link->resourceId);
        self::assertSame($link, (new JoinLinkAcceptance('a1', $link, 'carol', 'joined', $now))->link);
        self::assertSame(3, (new JoinLinkResourceLock('board', 'b1', 3))->version);
    }

    /**
     * The client key factory behind its public interface.
     */
    private static function clientKeys(string $salt): JoinClientKeyFactoryInterface
    {
        return new ClientKeyFactory($salt);
    }
}
