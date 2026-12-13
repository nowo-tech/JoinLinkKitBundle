<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Domain\Exception;

/**
 * JOIN_007: `limits.max_active_per_resource` reached (counted under the resource lock row, Q-JL-11).
 */
final class TooManyOpenLinksException extends JoinLinkKitException
{
    /**
     * Static message.
     */
    public function __construct()
    {
        parent::__construct('The resource has too many active join links.');
    }

    /**
     * {@inheritDoc}
     */
    public function errorCode(): string
    {
        return 'JOIN_007';
    }
}
