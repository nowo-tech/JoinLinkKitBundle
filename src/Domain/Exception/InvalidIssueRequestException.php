<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Domain\Exception;

/**
 * JOIN_006: expiry outside the bounds of the resource type, max uses out of range, an unknown resource type, or an invalid label or role.
 */
final class InvalidIssueRequestException extends JoinLinkKitException
{
    /**
     * Static message.
     */
    public function __construct()
    {
        parent::__construct('The issue request is invalid.');
    }

    /**
     * {@inheritDoc}
     */
    public function errorCode(): string
    {
        return 'JOIN_006';
    }
}
