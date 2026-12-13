<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Domain\Port;

use Nowo\JoinLinkKitBundle\Domain\Audit\JoinLinkAuditRecord;

/**
 * Receives one record per issue, rotate, revoke, accept (every outcome, refusals included) and purge, after the
 * commit. Default: PSR-3 channel `join_link_kit`; AuditKit bridge when installed.
 */
interface JoinLinkAuditSinkInterface
{
    /**
     * Records the event. Never receives a token, a hash or a URL.
     */
    public function record(JoinLinkAuditRecord $record): void;
}
