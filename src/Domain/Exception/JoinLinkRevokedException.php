<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Domain\Exception;

/**
 * JOIN_003: revoked by a manager, rotated, its resource purged, or its issuer lost the right to invite (F6).
 */
final class JoinLinkRevokedException extends JoinLinkGoneException
{
    /**
     * Static message.
     */
    public function __construct()
    {
        parent::__construct('The join link has been revoked.');
    }

    /**
     * {@inheritDoc}
     */
    public function errorCode(): string
    {
        return 'JOIN_003';
    }

    /**
     * {@inheritDoc}
     */
    public function reason(): string
    {
        return 'revoked';
    }
}
