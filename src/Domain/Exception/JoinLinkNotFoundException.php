<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Domain\Exception;

/**
 * JOIN_001: unknown or malformed token, a resource that is gone (the provider's preview is null) or a resource type
 * that is no longer registered. Answered with the same neutral 404 in every case.
 */
final class JoinLinkNotFoundException extends JoinLinkKitException
{
    /**
     * Static message.
     */
    public function __construct()
    {
        parent::__construct('The join link does not exist.');
    }

    /**
     * {@inheritDoc}
     */
    public function errorCode(): string
    {
        return 'JOIN_001';
    }
}
