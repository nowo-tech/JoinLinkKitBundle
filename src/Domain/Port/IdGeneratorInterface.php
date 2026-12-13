<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Domain\Port;

use Nowo\JoinLinkKitBundle\Domain\Model\JoinLinkId;

/**
 * Ids of new links and acceptances (UUID v7 by default).
 */
interface IdGeneratorInterface
{
    /**
     * A new link id.
     */
    public function linkId(): JoinLinkId;

    /**
     * A new acceptance id (UUID text).
     */
    public function acceptanceId(): string;
}
