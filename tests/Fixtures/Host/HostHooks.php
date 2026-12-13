<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Tests\Fixtures\Host;

use Closure;

/**
 * Test switches of the board provider: a hook run inside grant() (before the membership row), a forced refusal, and the
 * count of grant() calls.
 */
final class HostHooks
{
    /** @var (Closure(): void)|null */
    public ?Closure $beforeGrant = null;

    public ?string $refuse = null;

    public int $grants = 0;

    public bool $forceAlreadyMember = false;
}
