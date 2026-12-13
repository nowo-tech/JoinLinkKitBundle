<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Tests\Integration\Web;

use Nowo\JoinLinkKitBundle\Domain\Link\IssuedJoinLink;
use Nowo\JoinLinkKitBundle\Domain\Link\IssueRequest;
use Nowo\JoinLinkKitBundle\Domain\Model\ResourceRef;
use Nowo\JoinLinkKitBundle\Tests\Integration\Kernel\KernelTestCase;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\Security\Core\User\InMemoryUser;

/**
 * Boots the kernel with the join pages and drives them with a browser.
 */
abstract class WebTestCase extends KernelTestCase
{
    protected KernelBrowser $browser;

    /**
     * @param array<string, mixed> $config
     * @param array<string, bool> $features
     */
    protected function web(array $config = [], array $features = []): KernelBrowser
    {
        $this->boot($config, ['web' => true] + $features);
        self::assertNotNull($this->kernel);
        $this->browser = new KernelBrowser($this->kernel);
        $this->browser->disableReboot();

        return $this->browser;
    }

    /**
     * Signs a user in.
     *
     * @param list<string> $roles
     */
    protected function login(string $identifier, array $roles = ['ROLE_USER']): void
    {
        $this->browser->loginUser(new InMemoryUser($identifier, 'x', $roles), 'main');
    }

    /**
     * Issues a link on a board as alice.
     */
    protected function issue(string $board = 'b1', ?int $maxUses = null): IssuedJoinLink
    {
        return $this->operations()->issue(new InMemoryUser('alice', null, ['ROLE_USER']), new IssueRequest(ResourceRef::of('board', $board), maxUses: $maxUses));
    }

    protected function code(): int
    {
        return $this->browser->getResponse()->getStatusCode();
    }

    protected function body(): string
    {
        return (string) $this->browser->getResponse()->getContent();
    }

    /**
     * Asserts the join page headers on the last response.
     */
    protected function assertJoinHeaders(): void
    {
        $headers = $this->browser->getResponse()->headers;
        self::assertSame('no-referrer', $headers->get('Referrer-Policy'));
        self::assertStringContainsString('no-store', (string) $headers->get('Cache-Control'));
        self::assertStringContainsString('private', (string) $headers->get('Cache-Control'));
        self::assertSame('noindex, nofollow', $headers->get('X-Robots-Tag'));
        self::assertSame('DENY', $headers->get('X-Frame-Options'));
        self::assertSame("frame-ancestors 'none'", $headers->get('Content-Security-Policy'));
    }
}
