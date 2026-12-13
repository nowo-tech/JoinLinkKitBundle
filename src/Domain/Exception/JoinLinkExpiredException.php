<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Domain\Exception;

/**
 * JOIN_002: `expiresAt <= now`.
 */
final class JoinLinkExpiredException extends JoinLinkGoneException
{
    /**
     * Static message.
     */
    public function __construct()
    {
        parent::__construct('The join link has expired.');
    }

    /**
     * {@inheritDoc}
     */
    public function errorCode(): string
    {
        return 'JOIN_002';
    }

    /**
     * {@inheritDoc}
     */
    public function reason(): string
    {
        return 'expired';
    }
}
