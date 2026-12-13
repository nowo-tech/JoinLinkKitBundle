<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Domain\Exception;

use function max;

/**
 * RATE_001: a rate limiter refused the call (preview, miss, accept or issue). Answered with 429 and `Retry-After`.
 */
final class JoinRateLimitedException extends JoinLinkKitException
{
    /** Seconds until the limiter accepts again (at least 1). */
    public readonly int $retryAfter;

    /**
     * @param int $retryAfter seconds until the limiter accepts again
     */
    public function __construct(int $retryAfter)
    {
        $this->retryAfter = max(1, $retryAfter);
        parent::__construct('Too many requests.');
    }

    /**
     * {@inheritDoc}
     */
    public function errorCode(): string
    {
        return 'RATE_001';
    }
}
