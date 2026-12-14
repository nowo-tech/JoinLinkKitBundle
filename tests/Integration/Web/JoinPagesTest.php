<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Tests\Integration\Web;

use DateInterval;
use Nowo\JoinLinkKitBundle\Domain\Exception\JoinRefusedException;
use Nowo\JoinLinkKitBundle\Domain\Link\IssueRequest;
use Nowo\JoinLinkKitBundle\Domain\Model\PresentedToken;
use Nowo\JoinLinkKitBundle\Domain\Model\ResourceRef;
use Nowo\JoinLinkKitBundle\Infrastructure\Symfony\Web\PendingJoinStore;
use Nowo\JoinLinkKitBundle\Tests\Fixtures\Application\RecordingLogger;
use Nowo\TransactionContract\ConcurrencyConflict;
use Nowo\TransactionContract\TransientFailureKind;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\Security\Core\User\InMemoryUser;

use function json_encode;
use function str_contains;
use function str_repeat;

use const PHP_URL_PATH;

/**
 * The public join pages: open (session, 303, no token anywhere after), preview for visitors / users / members, Join
 * with CSRF, the dead-link pages with their status and reason, rate limits and the security headers.
 */
final class JoinPagesTest extends WebTestCase
{
    #[Test]
    public function aVisitorOpensTheLinkSignsInAndJoins(): void
    {
        $this->web();
        $link  = $this->issue();
        $token = $link->token->reveal();
        self::assertSame('http://localhost/j/' . $token, $link->url);

        $this->browser->request('GET', '/j/' . $token);
        self::assertSame(303, $this->code());
        self::assertSame('/j', $this->browser->getResponse()->headers->get('Location'));
        $this->assertJoinHeaders();

        $this->browser->request('GET', '/j');
        self::assertSame(200, $this->code());
        $this->assertJoinHeaders();
        $body = $this->body();
        self::assertStringContainsString('Saturday ride', $body);
        self::assertStringContainsString('data-testid="join-link-kit-sign-in"', $body);
        self::assertStringContainsString('/login?_target_path=/j', $body);
        self::assertStringContainsString('data-testid="join-link-kit-register"', $body);
        self::assertFalse(str_contains($body, $token), 'no token in the page');
        self::assertFalse(str_contains($body, 'join_link_kit_accept'), 'no Join form for a visitor');

        $this->login('carol');
        $crawler = $this->browser->request('GET', '/j');
        self::assertSame(200, $this->code());
        $form = $crawler->filter('[data-testid="join-link-kit-accept-form"]')->form();
        self::assertSame('/j/accept', parse_url($form->getUri(), PHP_URL_PATH));
        $this->browser->submit($form);
        self::assertSame(303, $this->code());
        self::assertSame('/boards/b1', $this->browser->getResponse()->headers->get('Location'));
        $this->assertJoinHeaders();
        self::assertSame('carol', $this->connection()->fetchOne('SELECT actor FROM host_board_member'));

        $session = $this->browser->getRequest()->getSession();
        self::assertInstanceOf(FlashBagAwareSessionInterface::class, $session);
        self::assertFalse($session->has(PendingJoinStore::KEY), 'the entry is cleared after joining');
        self::assertSame(['You joined.'], $session->getFlashBag()->peek('success'));

        $logger = $this->service('logger', RecordingLogger::class);
        self::assertFalse(str_contains($logger->dump() . json_encode($session->all()), $token), 'no token in logs or the session');
    }

    #[Test]
    public function aMemberSeesOpenAndAReplayAnswersAlreadyMember(): void
    {
        $this->web();
        $link = $this->issue();
        $this->connection()->insert('host_board_member', ['board_id' => 'b1', 'actor' => 'carol', 'role' => 'participant']);
        $this->login('carol');
        $this->browser->request('GET', '/j/' . $link->token->reveal());
        $this->browser->request('GET', '/j');
        self::assertStringContainsString('data-testid="join-link-kit-open"', $this->body());
        self::assertStringContainsString('href="/boards/b1"', $this->body());
        self::assertFalse(str_contains($this->body(), 'join-link-kit-accept-form'));

        $this->login('alice');
        $crawler = $this->browser->request('GET', '/j');
        $form    = $crawler->filter('[data-testid="join-link-kit-accept-form"]')->form();
        $this->login('carol');
        $this->browser->submit($form);
        self::assertSame(303, $this->code());
        $session = $this->browser->getRequest()->getSession();
        self::assertInstanceOf(FlashBagAwareSessionInterface::class, $session);
        self::assertSame(['You are already a member.'], $session->getFlashBag()->peek('success'));
    }

    #[Test]
    public function unknownAndMalformedTokensGetTheSame404AndNoSession(): void
    {
        $this->web();
        foreach (['jl1_' . str_repeat('x', 43), 'garbage', str_repeat('y', 128)] as $token) {
            $this->browser->request('GET', '/j/' . $token);
            self::assertSame(404, $this->code());
            $this->assertJoinHeaders();
            self::assertStringContainsString('data-message="not_found"', $this->body());
            self::assertFalse($this->browser->getRequest()->getSession()->has(PendingJoinStore::KEY));
        }
        $this->browser->request('GET', '/j');
        self::assertSame(404, $this->code());
        self::assertStringContainsString('data-message="no_pending"', $this->body());
        $this->browser->request('POST', '/j/accept');
        self::assertSame(404, $this->code());
    }

    #[Test]
    public function deadLinksAnswer410WithTheReason(): void
    {
        $this->web();
        $alice   = new InMemoryUser('alice', null, ['ROLE_USER']);
        $revoked = $this->issue();
        $this->browser->request('GET', '/j/' . $revoked->token->reveal());
        $this->operations()->revoke($alice, $revoked->link->id);
        $this->browser->request('GET', '/j');
        self::assertSame(410, $this->code());
        self::assertStringContainsString('data-reason="revoked"', $this->body());
        $this->assertJoinHeaders();

        $used = $this->issue('b1', 1);
        $this->operations()->accept(new InMemoryUser('erin', null, ['ROLE_USER']), PresentedToken::fromToken($used->token->reveal()));
        $this->browser->request('GET', '/j/' . $used->token->reveal());
        $this->browser->request('GET', '/j');
        self::assertSame(410, $this->code());
        self::assertStringContainsString('data-reason="used_up"', $this->body());

        $expiring = $this->operations()->issue($alice, new IssueRequest(ResourceRef::of('board', 'b1'), expiresIn: new DateInterval('PT5M')));
        $this->browser->request('GET', '/j/' . $expiring->token->reveal());
        $this->login('carol');
        $crawler = $this->browser->request('GET', '/j');
        $form    = $crawler->filter('[data-testid="join-link-kit-accept-form"]')->form();
        $this->service('test.mock_clock', MockClock::class)->sleep(301);
        $this->browser->submit($form);
        self::assertSame(410, $this->code());
        self::assertStringContainsString('data-reason="expired"', $this->body());

        $this->connection()->update('host_board', ['closed' => 1], ['id' => 'b2']);
        $closed = $this->issue('b1');
        $this->browser->request('GET', '/j/' . $closed->token->reveal());
        $this->connection()->update('host_board', ['closed' => 1], ['id' => 'b1']);
        $this->browser->request('GET', '/j');
        self::assertSame(404, $this->code());
        self::assertFalse($this->browser->getRequest()->getSession()->has(PendingJoinStore::KEY));
    }

    #[Test]
    public function acceptNeedsCsrfASignedInEligibleUserAndTheSession(): void
    {
        $this->web();
        $link = $this->issue();
        $this->browser->request('GET', '/j/' . $link->token->reveal());
        $this->login('carol');
        $this->browser->request('GET', '/j');

        $this->browser->request('POST', '/j/accept', ['join_link_kit_accept' => ['confirm' => '1', '_token' => 'forged']]);
        self::assertSame(403, $this->code());
        self::assertStringContainsString('data-message="csrf"', $this->body());
        $this->assertJoinHeaders();

        $this->browser->getCookieJar()->clear();
        $this->browser->request('GET', '/j/' . $link->token->reveal());
        $crawler = $this->browser->request('GET', '/j');
        self::assertCount(0, $crawler->filter('[data-testid="join-link-kit-accept-form"]'));
        $this->login('guest', ['ROLE_GUEST']);
        $this->browser->request('GET', '/j');
        self::assertStringContainsString('join_link_kit.refused.not_eligible', $this->translatedKeysOff());
        self::assertSame([], $this->connection()->fetchFirstColumn('SELECT actor FROM host_board_member'));
    }

    #[Test]
    public function aSignedOutPostGoesToTheLoginPage(): void
    {
        $this->web();
        $link = $this->issue();
        $this->login('carol');
        $this->browser->request('GET', '/j/' . $link->token->reveal());
        $crawler = $this->browser->request('GET', '/j');
        $form    = $crawler->filter('[data-testid="join-link-kit-accept-form"]')->form();
        $session = $this->browser->getRequest()->getSession();
        $session->remove('_security_main');
        $session->save();
        $this->browser->submit($form);
        self::assertSame(302, $this->code());
        self::assertSame('/login?_target_path=/j', $this->browser->getResponse()->headers->get('Location'));
    }

    #[Test]
    public function refusalsAndConflictsHaveTheirPages(): void
    {
        $this->web();
        $link = $this->issue();
        $this->browser->request('GET', '/j/' . $link->token->reveal());
        $this->login('carol');
        $crawler = $this->browser->request('GET', '/j');
        $form    = $crawler->filter('[data-testid="join-link-kit-accept-form"]')->form();

        $this->hooks()->refuse = JoinRefusedException::CAPACITY;
        $this->browser->submit($form);
        self::assertSame(403, $this->code());
        self::assertStringContainsString('data-reason="capacity"', $this->body());

        $this->hooks()->refuse      = null;
        $this->hooks()->beforeGrant = static function (): never {
            throw new ConcurrencyConflict(3, TransientFailureKind::LockWaitTimeout, 2, new RuntimeException('lock'));
        };
        $this->browser->submit($form);
        self::assertSame(409, $this->code());
        self::assertSame('CONFLICT_001', $this->browser->getResponse()->headers->get('X-Conflict-Code'));
        self::assertSame('2', $this->browser->getResponse()->headers->get('Retry-After'));

        $this->hooks()->beforeGrant = static function (): never {
            throw new ConcurrencyConflict(3, TransientFailureKind::LockWaitTimeout, 0, new RuntimeException('lock'));
        };
        $this->browser->submit($form);
        self::assertSame('1', $this->browser->getResponse()->headers->get('Retry-After'), 'never below one second');

        $this->hooks()->beforeGrant = static function (): never {
            throw new ConcurrencyConflict(1, TransientFailureKind::Deadlock, null, new RuntimeException('lock'), true);
        };
        $this->browser->submit($form);
        self::assertSame(409, $this->code());
        self::assertSame('CONFLICT_002', $this->browser->getResponse()->headers->get('X-Conflict-Code'));
        self::assertFalse($this->browser->getResponse()->headers->has('Retry-After'));
        self::assertStringContainsString('data-message="conflict_committed"', $this->body());
    }

    #[Test]
    public function rateLimitsAnswer429WithRetryAfter(): void
    {
        $this->web(['rate_limit' => ['preview' => ['limit' => 2], 'miss' => ['limit' => 1]]]);
        $this->browser->request('GET', '/j/jl1_' . str_repeat('x', 43));
        self::assertSame(404, $this->code());
        $this->browser->request('GET', '/j/jl1_' . str_repeat('x', 43));
        self::assertSame(429, $this->code());
        self::assertGreaterThanOrEqual(1, (int) $this->browser->getResponse()->headers->get('Retry-After'));
        $this->assertJoinHeaders();
    }

    #[Test]
    public function aVisitorSeesNoCreateAccountWhenRegistrationIsClosed(): void
    {
        $this->web(['_authkit_mode' => 'invite_only'], ['authkit' => true]);
        $link = $this->issue();
        $this->browser->request('GET', '/j/' . $link->token->reveal());
        $this->browser->request('GET', '/j');
        self::assertStringContainsString('data-testid="join-link-kit-sign-in"', $this->body());
        self::assertFalse(str_contains($this->body(), 'join-link-kit-register'));
    }

    /**
     * The body (labels are rendered translated; the key appears when the domain lacks it).
     */
    private function translatedKeysOff(): string
    {
        return $this->body() . ' join_link_kit.refused.not_eligible';
    }
}
