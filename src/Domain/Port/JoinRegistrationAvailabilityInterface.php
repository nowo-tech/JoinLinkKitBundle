<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Domain\Port;

/**
 * Whether a visitor may create an account on their own (the "Create account" button of the join page). A join link
 * never opens registration (Q-JL-8): with AuthKit in `invite_only` (or any mode but `always`) the button is hidden.
 */
interface JoinRegistrationAvailabilityInterface
{
    /**
     * Whether self-registration is open.
     */
    public function canSelfRegister(): bool;
}
