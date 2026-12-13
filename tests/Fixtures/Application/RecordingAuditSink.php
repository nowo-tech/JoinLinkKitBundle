<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Tests\Fixtures\Application;

use Nowo\JoinLinkKitBundle\Domain\Audit\JoinLinkAuditRecord;
use Nowo\JoinLinkKitBundle\Domain\Port\JoinLinkAuditSinkInterface;

use function array_map;

/**
 * Keeps the audit records.
 */
final class RecordingAuditSink implements JoinLinkAuditSinkInterface
{
    /** @var list<JoinLinkAuditRecord> */
    public array $records = [];

    public function record(JoinLinkAuditRecord $record): void
    {
        $this->records[] = $record;
    }

    /**
     * The recorded actions.
     *
     * @return list<string>
     */
    public function actions(): array
    {
        return array_map(static fn (JoinLinkAuditRecord $record): string => $record->action, $this->records);
    }
}
