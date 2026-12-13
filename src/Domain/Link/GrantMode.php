<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Domain\Link;

/**
 * Where the host grant runs (Q-JL-6).
 */
enum GrantMode: string
{
    /** Claim, acceptance and grant in one write unit (exactly-once use counting; default). */
    case InTransaction = 'in_transaction';

    /** Claim committed first, grant after the commit, compensation on refusal (membership on another connection). */
    case AfterCommit = 'after_commit';
}
