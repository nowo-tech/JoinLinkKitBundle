<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Infrastructure\Symfony\Security;

use Nowo\JoinLinkKitBundle\Domain\Port\JoinRegistrationAvailabilityInterface;

/**
 * Registration open (no AuthKit, a register route configured): the join page shows "Create account". The button is
 * hidden anyway when no `web.register_route` is set.
 */
final readonly class OpenRegistrationAvailability implements JoinRegistrationAvailabilityInterface
{
    /**
     * {@inheritDoc}
     */
    public function canSelfRegister(): bool
    {
        return true;
    }
}
