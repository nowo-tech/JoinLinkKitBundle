<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Bridge\Scheduler;

/**
 * Scheduler message: delete links closed (expired or revoked) more than `retention.closed_days` ago.
 */
final readonly class PurgeJoinLinks
{
}
