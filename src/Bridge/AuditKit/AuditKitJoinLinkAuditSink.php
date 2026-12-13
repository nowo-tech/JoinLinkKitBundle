<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Bridge\AuditKit;

use Nowo\AuditKitBundle\ActionLog\ActionLogRecorderInterface;
use Nowo\JoinLinkKitBundle\Domain\Audit\JoinLinkAuditRecord;
use Nowo\JoinLinkKitBundle\Domain\Port\JoinLinkAuditSinkInterface;

/**
 * Records join link audit entries in AuditKit's action log (`audit.auditkit`, contract section 12): action
 * `join_link_kit.<issued|rotated|revoked|accepted|refused|purged>`, the resource key as AuditKit scope, the record's
 * flat context (ids, refs, role, hint, outcome; never a token, a hash or a URL). Called after the bundle's commit,
 * outside any bundle write unit; AuditKit's recorder persists and flushes its own row.
 */
final readonly class AuditKitJoinLinkAuditSink implements JoinLinkAuditSinkInterface
{
    /**
     * Builds the sink.
     */
    public function __construct(private ActionLogRecorderInterface $recorder)
    {
    }

    /**
     * {@inheritDoc}
     */
    public function record(JoinLinkAuditRecord $record): void
    {
        $this->recorder->recordAndFlush('join_link_kit.' . $record->action, null, null, $record->toArray(), $record->resource?->key());
    }
}
