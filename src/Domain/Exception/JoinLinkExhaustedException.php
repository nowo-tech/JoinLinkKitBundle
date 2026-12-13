<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Domain\Exception;

/**
 * JOIN_004: `uses >= maxUses` for a new joiner.
 */
final class JoinLinkExhaustedException extends JoinLinkGoneException
{
    /**
     * Static message.
     */
    public function __construct()
    {
        parent::__construct('The join link has no uses left.');
    }

    /**
     * {@inheritDoc}
     */
    public function errorCode(): string
    {
        return 'JOIN_004';
    }

    /**
     * {@inheritDoc}
     */
    public function reason(): string
    {
        return 'used_up';
    }
}
