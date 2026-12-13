<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Tests\Integration\DependencyInjection;

use Nowo\JoinLinkKitBundle\Domain\Link\AcceptOutcome;
use Nowo\JoinLinkKitBundle\Domain\Link\IssueRequest;
use Nowo\JoinLinkKitBundle\Domain\Model\PresentedToken;
use Nowo\JoinLinkKitBundle\Domain\Model\ResourceRef;
use Nowo\JoinLinkKitBundle\Tests\Integration\Kernel\KernelTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Security\Core\User\InMemoryUser;

/**
 * The bundle boots on every host kind and the operations work end to end through the container.
 */
final class BundleWiringTest extends KernelTestCase
{
    /**
     * @return iterable<string, array{'ddd'|'first'|'named'|'standard'}>
     */
    public static function hosts(): iterable
    {
        yield 'standard' => ['standard'];
        yield 'ddd' => ['ddd'];
        yield 'named' => ['named'];
        yield 'first' => ['first'];
    }

    /**
     * @param 'ddd'|'first'|'named'|'standard' $host
     */
    #[Test]
    #[DataProvider('hosts')]
    public function issueAndAcceptWorkOnEveryHostKind(string $host): void
    {
        $this->boot([], [], $host);
        $issued = $this->operations()->issue(new InMemoryUser('alice', null, ['ROLE_USER']), new IssueRequest(ResourceRef::of('board', 'b1')));
        self::assertNull($issued->url, 'pages off: no URL');
        $result = $this->operations()->accept(new InMemoryUser('carol', null, ['ROLE_USER']), PresentedToken::fromToken($issued->token->reveal()));
        self::assertSame(AcceptOutcome::Joined, $result->outcome);
        self::assertSame('carol', $this->connection()->fetchOne('SELECT actor FROM host_board_member'));
    }
}
