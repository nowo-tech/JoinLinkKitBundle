<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Tests\Integration\Testing;

use Nowo\JoinLinkKitBundle\Domain\Model\GrantRole;

/**
 * The kit with the escalation check switched off (a host whose links may grant every role it knows).
 */
final class LaxProviderContractTest extends BoardProviderContractTest
{
    protected function forbiddenRole(): ?GrantRole
    {
        return null;
    }
}
