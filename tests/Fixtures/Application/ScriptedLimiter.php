<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Tests\Fixtures\Application;

use Nowo\JoinLinkKitBundle\Domain\Exception\JoinRateLimitedException;
use Nowo\JoinLinkKitBundle\Domain\Port\JoinRateLimiterInterface;

use function in_array;

/**
 * Records every consume; refuses the limiters listed in `refuse`.
 */
final class ScriptedLimiter implements JoinRateLimiterInterface
{
    /** @var list<array{string, string}> */
    public array $calls = [];

    /** @var list<string> */
    public array $refuse = [];

    public function consume(string $limiter, string $key): void
    {
        $this->calls[] = [$limiter, $key];
        if (in_array($limiter, $this->refuse, true)) {
            throw new JoinRateLimitedException(7);
        }
    }
}
