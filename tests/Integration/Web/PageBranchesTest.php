<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Tests\Integration\Web;

use Nowo\JoinLinkKitBundle\Domain\Model\ResourceRef;
use Nowo\JoinLinkKitBundle\Infrastructure\Symfony\Twig\JoinLinkTwigExtension;
use Nowo\JoinLinkKitBundle\Infrastructure\Symfony\Web\PendingJoinStore;
use Nowo\JoinLinkKitBundle\Infrastructure\Symfony\Web\WebOptions;
use Nowo\JoinLinkKitBundle\Tests\Fixtures\Application\RecordingLogger;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

use function array_filter;
use function str_contains;
use function sys_get_temp_dir;

/**
 * The less travelled branches of the pages: no sign-in route, AuthKit's routes whatever the bundle order, a guest without the join role, a link purged while the
 * form was open, rate limits on the preview and the accept, and the "continue joining" Twig function.
 */
final class PageBranchesTest extends WebTestCase
{
    #[Test]
    public function withoutSignInRoutesTheVisitorIsToldToSignIn(): void
    {
        $this->web(['web' => ['login_route' => null, 'register_route' => null]]);
        $link = $this->issue();
        $this->browser->request('GET', '/j/' . $link->token->reveal());
        $this->login('carol');
        $crawler = $this->browser->request('GET', '/j');
        $form    = $crawler->filter('[data-testid="join-link-kit-accept-form"]')->form();
        $session = $this->browser->getRequest()->getSession();
        $session->remove('_security_main');
        $session->save();
        $this->browser->request('GET', '/j');
        self::assertSame(200, $this->code());
        self::assertFalse(str_contains($this->body(), 'join-link-kit-sign-in'));
        self::assertStringContainsString('Sign in to join.', $this->body());
        $this->browser->submit($form);
        self::assertSame(401, $this->code());
        self::assertStringContainsString('data-message="login"', $this->body());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function authKitOrders(): iterable
    {
        yield 'AuthKit registered before the bundle' => ['authkit_first'];
        yield 'AuthKit registered after the bundle' => ['authkit_last'];
    }

    #[Test]
    #[DataProvider('authKitOrders')]
    public function authKitSignInAndSignUpAreFoundWhateverTheBundleOrder(string $order): void
    {
        $this->web(['web' => ['login_route' => null, 'register_route' => null]], [$order => true]);
        $options = $this->service(WebOptions::class, WebOptions::class);
        self::assertSame('nowo_auth_kit_login', $options->loginRoute);
        self::assertSame('host_sign_up', $options->registerRoute, 'the name of the default profile');
        $link = $this->issue();
        $this->browser->request('GET', '/j/' . $link->token->reveal());
        $crawler = $this->browser->request('GET', '/j');
        self::assertSame(200, $this->code());
        self::assertSame('/auth/login?_target_path=/j', $crawler->filter('[data-testid="join-link-kit-sign-in"]')->attr('href'));
        self::assertSame('/auth/sign-up?_target_path=/j', $crawler->filter('[data-testid="join-link-kit-register"]')->attr('href'));
        self::assertFalse(str_contains($this->body(), 'Sign in to join.'));
    }

    #[Test]
    public function authKitWithoutItsRoutesHidesTheButtonsInsteadOfFailing(): void
    {
        $this->web(['web' => ['login_route' => null, 'register_route' => null], '_authkit_mode' => 'always'], ['authkit' => true]);
        $link = $this->issue();
        $this->browser->request('GET', '/j/' . $link->token->reveal());
        $this->login('carol');
        $form    = $this->browser->request('GET', '/j')->filter('[data-testid="join-link-kit-accept-form"]')->form();
        $session = $this->browser->getRequest()->getSession();
        $session->remove('_security_main');
        $session->save();
        $this->browser->request('GET', '/j');
        self::assertSame(200, $this->code());
        self::assertFalse(str_contains($this->body(), 'join-link-kit-sign-in'));
        self::assertFalse(str_contains($this->body(), 'join-link-kit-register'));
        self::assertStringContainsString('Sign in to join.', $this->body());
        $this->browser->submit($form);
        self::assertSame(401, $this->code());
        $warnings = array_filter($this->service('logger', RecordingLogger::class)->records, static fn (array $r): bool => $r[0] === 'warning' && ($r[2]['route'] ?? null) === 'nowo_auth_kit_login');
        self::assertNotSame([], $warnings);
    }

    #[Test]
    public function configuredRoutesWinOverAuthKit(): void
    {
        $this->web([], ['authkit_last' => true]);
        $options = $this->service(WebOptions::class, WebOptions::class);
        self::assertSame('app_login', $options->loginRoute);
        self::assertSame('app_register', $options->registerRoute);
    }

    #[Test]
    public function aGuestWithoutTheJoinRoleIsRefused(): void
    {
        $this->web();
        $link = $this->issue();
        $this->browser->request('GET', '/j/' . $link->token->reveal());
        $this->login('carol');
        $form = $this->browser->request('GET', '/j')->filter('[data-testid="join-link-kit-accept-form"]')->form();
        $this->login('guest', ['ROLE_GUEST']);
        $this->browser->request('GET', '/j');
        self::assertSame(200, $this->code());
        self::assertFalse(str_contains($this->body(), 'join-link-kit-accept-form'));
        self::assertStringContainsString('Your account cannot join right now.', $this->body());
        $this->browser->submit($form);
        self::assertSame(403, $this->code());
        self::assertStringContainsString('data-reason="not_eligible"', $this->body());
    }

    #[Test]
    public function aLinkPurgedWhileTheFormWasOpenIsNotFound(): void
    {
        $this->web();
        $link = $this->issue();
        $this->browser->request('GET', '/j/' . $link->token->reveal());
        $this->login('carol');
        $form = $this->browser->request('GET', '/j')->filter('[data-testid="join-link-kit-accept-form"]')->form();
        $this->operations()->purgeResource(ResourceRef::of('board', 'b1'));
        $this->browser->submit($form);
        self::assertSame(404, $this->code());
        self::assertStringContainsString('data-message="not_found"', $this->body());
    }

    #[Test]
    public function previewAndAcceptAreRateLimited(): void
    {
        $this->web(['rate_limit' => ['preview' => ['limit' => 2], 'accept' => ['limit' => 1]]]);
        $link = $this->issue();
        $this->browser->request('GET', '/j/' . $link->token->reveal());
        $this->login('carol');
        $form = $this->browser->request('GET', '/j')->filter('[data-testid="join-link-kit-accept-form"]')->form();
        $this->browser->request('GET', '/j');
        self::assertSame(429, $this->code());
        $this->browser->submit($form);
        self::assertSame(303, $this->code());
        $this->browser->request('GET', '/j/' . $link->token->reveal());
        self::assertSame(429, $this->code());
    }

    #[Test]
    public function acceptIsRateLimitedPerActor(): void
    {
        $this->web(['rate_limit' => ['accept' => ['limit' => 1]]]);
        $link = $this->issue();
        $this->browser->request('GET', '/j/' . $link->token->reveal());
        $this->login('carol');
        $form                  = $this->browser->request('GET', '/j')->filter('[data-testid="join-link-kit-accept-form"]')->form();
        $this->hooks()->refuse = 'capacity';
        $this->browser->submit($form);
        self::assertSame(403, $this->code());
        $this->browser->submit($form);
        self::assertSame(429, $this->code());
        self::assertNotNull($this->browser->getResponse()->headers->get('Retry-After'));
    }

    #[Test]
    public function theTwigFunctionPointsBackToTheJoinPage(): void
    {
        $this->web();
        $extension = $this->service(JoinLinkTwigExtension::class, JoinLinkTwigExtension::class);
        $requests  = $this->service('request_stack', RequestStack::class);
        self::assertNull($extension->pendingPath(), 'no request');
        $request = Request::create('/');
        $request->setSession(new Session(new MockArraySessionStorage()));
        $requests->push($request);
        self::assertNull($extension->pendingPath());
        $link = $this->issue();
        $this->service(PendingJoinStore::class, PendingJoinStore::class)->put($request, $link->token->hash(), $link->link->id);
        self::assertSame('/j', $extension->pendingPath());
        self::assertSame('nowo_join_link_pending_path', $extension->getFunctions()[0]->getName());
        $requests->pop();
    }

    #[Test]
    public function aHostTemplateOverridesTheBundleOne(): void
    {
        $dir = sys_get_temp_dir() . '/nowo-join-link-kit-project/templates/bundles/NowoJoinLinkKitBundle';
        (new Filesystem())->dumpFile($dir . '/join.html.twig', '<p data-testid="host-join">{{ page.title.key }}</p>');
        try {
            $this->web([], ['host_templates' => true]);
            $this->browser->request('GET', '/j');
            self::assertSame(404, $this->code());
            self::assertStringContainsString('data-testid="host-join"', $this->body());
        } finally {
            (new Filesystem())->remove(sys_get_temp_dir() . '/nowo-join-link-kit-project');
        }
    }
}
