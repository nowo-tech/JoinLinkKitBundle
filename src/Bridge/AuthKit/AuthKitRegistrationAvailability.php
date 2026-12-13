<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Bridge\AuthKit;

use Nowo\JoinLinkKitBundle\Domain\Port\JoinRegistrationAvailabilityInterface;

/**
 * Self-registration as AuthKit configures it (no code dependency: the container parameter
 * `nowo_auth_kit.registration_mode`): open only in mode `always`. In `invite_only`, `first_user_only` or `disabled` the
 * join page hides "Create account": a join link never opens registration (Q-JL-8).
 */
final readonly class AuthKitRegistrationAvailability implements JoinRegistrationAvailabilityInterface
{
    /**
     * @param string $mode AuthKit's registration mode of the default profile
     */
    public function __construct(private string $mode)
    {
    }

    /**
     * {@inheritDoc}
     */
    public function canSelfRegister(): bool
    {
        return $this->mode === 'always';
    }
}
