<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Tests\Integration\Worker;

use Nowo\JoinLinkKitBundle\Domain\Link\IssueRequest;
use Nowo\JoinLinkKitBundle\Domain\Model\ResourceRef;
use Nowo\JoinLinkKitBundle\Tests\Integration\Web\WebTestCase;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Component\Security\Core\User\InMemoryUser;

use function gc_collect_cycles;
use function memory_get_usage;
use function sprintf;

/**
 * FrankenPHP worker mode (REQ-RUNTIME-003, kernel kept between requests, no reset): one kernel serves 300 mixed
 * requests of two clients (open, preview, join on their own links) and a member preview, with no state leaking from one
 * client to the other (each sees only its own pending join) and bounded memory.
 */
final class WorkerModeTest extends WebTestCase
{
    private const ITERATIONS = 300;

    private const WARM_UP = 60;

    #[Test]
    public function oneKernelServesManyRequestsWithoutLeaks(): void
    {
        $this->web(['rate_limit' => ['preview' => ['enabled' => false], 'accept' => ['enabled' => false], 'issue' => ['enabled' => false]]], ['quiet' => true, 'no_debug' => true]);
        self::assertNotNull($this->kernel);
        $carol = new KernelBrowser($this->kernel);
        $carol->disableReboot();
        $carol->loginUser(new InMemoryUser('carol', 'x', ['ROLE_USER']), 'main');
        $visitor = new KernelBrowser($this->kernel);
        $visitor->disableReboot();
        $alice    = new InMemoryUser('alice', null, ['ROLE_USER']);
        $baseline = 0;

        for ($i = 0; $i < self::ITERATIONS; ++$i) {
            if ($i === self::WARM_UP) {
                gc_collect_cycles();
                $baseline = memory_get_usage();
            }
            $board = $i % 2 === 0 ? 'b1' : 'b2';
            $link  = $this->operations()->issue($alice, new IssueRequest(ResourceRef::of('board', $board)));
            $visitor->request('GET', '/j/' . $link->token->reveal());
            self::assertSame(303, $visitor->getResponse()->getStatusCode());
            $visitor->request('GET', '/j');
            self::assertStringContainsString($board === 'b1' ? 'Saturday ride' : 'Sunday ride', (string) $visitor->getResponse()->getContent(), 'iteration ' . $i);

            $carol->request('GET', '/j');
            if ($i === 0) {
                self::assertSame(404, $carol->getResponse()->getStatusCode(), 'carol never sees the visitor\'s pending join');
            }
            if ($i % 10 === 0) {
                $carol->request('GET', '/j/' . $link->token->reveal());
                $form = $carol->request('GET', '/j')->filter('[data-testid="join-link-kit-accept-form"], [data-testid="join-link-kit-open"]');
                self::assertCount(1, $form, 'iteration ' . $i);
            }
            $this->operations()->revoke($alice, $link->link->id);
            if ($i % 50 === 49) {
                $this->operations()->purgeResource(ResourceRef::of('board', $board));
            }
        }
        gc_collect_cycles();
        $growth = memory_get_usage() - $baseline;
        self::assertLessThan(2 * 1024 * 1024, $growth, sprintf('memory grew by %d bytes over %d iterations', $growth, self::ITERATIONS - self::WARM_UP));
    }
}
