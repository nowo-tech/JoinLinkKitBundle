<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Domain\Link;

use Nowo\JoinLinkKitBundle\Domain\Model\TokenHash;

/**
 * A link row read by its hash or locked for an accept: the snapshot plus the stored hash (for the in-PHP `hash_equals`
 * re-check). Never leaves the application layer.
 */
final readonly class StoredJoinLink
{
    /**
     * Builds the row.
     */
    public function __construct(public JoinLinkSnapshot $link, public TokenHash $hash)
    {
    }
}
