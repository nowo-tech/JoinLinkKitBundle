<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Infrastructure\Support;

use Nowo\JoinLinkKitBundle\Domain\Audit\JoinLinkAuditRecord;
use Nowo\JoinLinkKitBundle\Domain\Port\JoinLinkAuditSinkInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * The default audit sink: one log record per audit entry on the `join_link_kit` channel, at `audit.log_level`. The
 * message is constant; the context carries ids, refs, role, hint and outcome only.
 */
final readonly class PsrLogAuditSink implements JoinLinkAuditSinkInterface
{
    /**
     * @param string $level a PSR-3 level (`notice` by default)
     */
    public function __construct(private LoggerInterface $logger = new NullLogger(), private string $level = 'notice')
    {
    }

    /**
     * {@inheritDoc}
     */
    public function record(JoinLinkAuditRecord $record): void
    {
        $this->logger->log($this->level, 'Join link audit.', $record->toArray());
    }
}
