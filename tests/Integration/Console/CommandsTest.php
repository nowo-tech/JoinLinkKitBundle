<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Tests\Integration\Console;

use Nowo\JoinLinkKitBundle\Bridge\Scheduler\PurgeJoinLinksHandler;
use Nowo\JoinLinkKitBundle\Domain\Link\IssueRequest;
use Nowo\JoinLinkKitBundle\Domain\Model\PresentedToken;
use Nowo\JoinLinkKitBundle\Domain\Model\ResourceRef;
use Nowo\JoinLinkKitBundle\Tests\Integration\Kernel\KernelTestCase;
use Nowo\JoinLinkKitBundle\Tests\Support\TestDatabase;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Security\Core\User\InMemoryUser;

use function json_decode;
use function str_contains;

/**
 * The console commands (purge, actor:forget with --export, list) and the scheduled purge handler. Never a token in the
 * output.
 */
final class CommandsTest extends KernelTestCase
{
    #[Test]
    public function listShowsHintsNeverTokens(): void
    {
        $this->boot(['limits' => ['list_page_size' => 1]]);
        $alice = new InMemoryUser('alice', null, ['ROLE_USER']);
        $first = $this->operations()->issue($alice, new IssueRequest(ResourceRef::of('board', 'b1'), maxUses: 4));
        $this->operations()->issue($alice, new IssueRequest(ResourceRef::of('board', 'b1')));
        $tester = $this->command('nowo:join-link-kit:list', ['type' => 'board', 'id' => 'b1']);
        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        $output = $tester->getDisplay();
        self::assertStringContainsString('Next page: --after=', $output);
        self::assertFalse(str_contains($output, $first->token->reveal()));

        $tester = $this->command('nowo:join-link-kit:list', ['type' => 'board', 'id' => 'b1', '--status' => 'active', '--after' => (string) preg_replace('/.*--after=(\S+).*/s', '$1', $output)]);
        self::assertStringContainsString('0 / 4', $tester->getDisplay());
        self::assertStringContainsString((string) $first->link->hint, $tester->getDisplay());

        self::assertSame(Command::INVALID, $this->command('nowo:join-link-kit:list', ['type' => 'Board', 'id' => 'b1'])->getStatusCode());
        self::assertSame(Command::INVALID, $this->command('nowo:join-link-kit:list', ['type' => 'board', 'id' => 'b1', '--status' => 'gone'])->getStatusCode());
    }

    #[Test]
    public function purgeRemovesClosedLinksOrOneResource(): void
    {
        $this->boot(['scheduler' => ['enabled' => true]], ['scheduler' => true]);
        $alice = new InMemoryUser('alice', null, ['ROLE_USER']);
        $this->operations()->issue($alice, new IssueRequest(ResourceRef::of('board', 'b1')));
        $this->operations()->issue($alice, new IssueRequest(ResourceRef::of('board', 'b2')));
        $tester = $this->command('nowo:join-link-kit:purge');
        self::assertStringContainsString('Purged 0 closed join link(s).', $tester->getDisplay());
        $tester = $this->command('nowo:join-link-kit:purge', ['--resource-type' => 'board', '--resource-id' => 'b1']);
        self::assertStringContainsString('Purged 1 join link(s) of the resource.', $tester->getDisplay());
        self::assertSame(Command::INVALID, $this->command('nowo:join-link-kit:purge', ['--resource-type' => 'board'])->getStatusCode());
        self::assertSame(Command::INVALID, $this->command('nowo:join-link-kit:purge', ['--resource-type' => 'Board', '--resource-id' => 'b1'])->getStatusCode());

        $this->service('test.mock_clock', MockClock::class)->sleep(40 * 86400);
        $handler = $this->service(PurgeJoinLinksHandler::class, PurgeJoinLinksHandler::class);
        $handler();
        self::assertSame(0, TestDatabase::int($this->connection()->fetchOne('SELECT COUNT(*) FROM nowo_join_link')));
    }

    #[Test]
    public function actorForgetErasesOrExports(): void
    {
        $this->boot();
        $alice  = new InMemoryUser('alice', null, ['ROLE_USER']);
        $issued = $this->operations()->issue($alice, new IssueRequest(ResourceRef::of('board', 'b1')));
        $this->operations()->accept(new InMemoryUser('carol', null, ['ROLE_USER']), PresentedToken::fromToken($issued->token->reveal()));

        $export = $this->command('nowo:join-link-kit:actor:forget', ['ref' => 'alice', '--export' => true]);
        $data   = json_decode($export->getDisplay(), true);
        self::assertIsArray($data);
        self::assertIsArray($data['issued']);
        self::assertCount(1, $data['issued']);
        self::assertFalse(str_contains($export->getDisplay(), $issued->token->reveal()));
        $carol = json_decode($this->command('nowo:join-link-kit:actor:forget', ['ref' => 'carol', '--export' => true])->getDisplay(), true);
        self::assertIsArray($carol);
        self::assertIsArray($carol['acceptances']);
        self::assertIsArray($carol['acceptances'][0]);
        self::assertSame('joined', $carol['acceptances'][0]['outcome']);

        self::assertStringContainsString('1 row(s) changed', $this->command('nowo:join-link-kit:actor:forget', ['ref' => 'carol'])->getDisplay());
        self::assertSame(Command::INVALID, $this->command('nowo:join-link-kit:actor:forget', ['ref' => ' bad'])->getStatusCode());
    }
}
