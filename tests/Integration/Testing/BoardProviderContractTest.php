<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Tests\Integration\Testing;

use Doctrine\DBAL\Connection;
use Nowo\JoinLinkKitBundle\Domain\Model\ActorRef;
use Nowo\JoinLinkKitBundle\Domain\Model\ResourceRef;
use Nowo\JoinLinkKitBundle\Domain\Port\JoinResourceProviderInterface;
use Nowo\JoinLinkKitBundle\Testing\JoinResourceProviderContractTestCase;
use Nowo\JoinLinkKitBundle\Tests\Fixtures\Host\BoardProvider;
use Nowo\JoinLinkKitBundle\Tests\Support\TestDatabase;

/**
 * The shipped contract test kit run against the DB-backed board fixture, as a host would run it.
 */
class BoardProviderContractTest extends JoinResourceProviderContractTestCase
{
    private Connection $connection;

    protected function setUp(): void
    {
        [$this->connection] = TestDatabase::fresh();
        $this->connection->insert('host_board', ['id' => 'b1', 'title' => 'Saturday ride', 'closed' => 0, 'capacity' => null]);
        $this->connection->insert('host_board_member', ['board_id' => 'b1', 'actor' => 'owner@example.test', 'role' => 'owner']);
    }

    protected function tearDown(): void
    {
        $this->connection->close();
    }

    protected function provider(): JoinResourceProviderInterface
    {
        return new BoardProvider($this->connection);
    }

    protected function resource(): ResourceRef
    {
        return ResourceRef::of('board', 'b1');
    }

    protected function issuer(): ActorRef
    {
        return new ActorRef('owner@example.test');
    }

    protected function newcomer(): ActorRef
    {
        return new ActorRef('newcomer@example.test');
    }

    protected function privateTexts(): array
    {
        return ['owner@example.test'];
    }
}
