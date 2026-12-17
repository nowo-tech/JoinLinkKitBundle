<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Bridge\Scheduler;

use Nowo\JoinLinkKitBundle\Application\JoinLinkOperations;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Runs the purge of {@see PurgeJoinLinks}: what `nowo:join-link-kit:purge` does. Idempotent (a second run finds
 * nothing); a failure is rethrown for the transport and the next tick tries again.
 */
#[AsMessageHandler(handles: PurgeJoinLinks::class)]
final readonly class PurgeJoinLinksHandler
{
    /**
     * Builds the handler.
     */
    public function __construct(private JoinLinkOperations $operations, private LoggerInterface $logger = new NullLogger())
    {
    }

    /**
     * Handles the message.
     */
    public function __invoke(): void
    {
        $deleted = $this->operations->purgeClosed();
        $this->logger->info('Join links purged.', ['links' => $deleted]);
    }
}
