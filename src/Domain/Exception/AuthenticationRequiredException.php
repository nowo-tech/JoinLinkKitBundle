<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Domain\Exception;

/**
 * JOIN_008: accept without a signed-in user (web: redirect to the login page; API: 401).
 */
final class AuthenticationRequiredException extends JoinLinkKitException
{
    /**
     * Static message.
     */
    public function __construct()
    {
        parent::__construct('Sign in to join.');
    }

    /**
     * {@inheritDoc}
     */
    public function errorCode(): string
    {
        return 'JOIN_008';
    }
}
