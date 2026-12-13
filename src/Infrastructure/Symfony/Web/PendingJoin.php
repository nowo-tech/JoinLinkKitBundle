<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Infrastructure\Symfony\Web;

use Nowo\JoinLinkKitBundle\Domain\Model\JoinLinkId;
use Nowo\JoinLinkKitBundle\Domain\Model\TokenHash;

/**
 * The join in progress kept in the session: the token's hash (never the token) and the link id.
 */
final readonly class PendingJoin
{
    /**
     * Builds the entry.
     */
    public function __construct(public TokenHash $hash, public JoinLinkId $linkId)
    {
    }
}
