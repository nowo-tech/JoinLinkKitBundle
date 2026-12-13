<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Domain\Port;

use Nowo\JoinLinkKitBundle\Domain\Exception\JoinRateLimitedException;

/**
 * The rate limits of contract section 13.2 (`preview`, `miss`, `accept`, `issue`). Keys are already pseudonymous (an
 * IP hash or an actor reference); the adapter hashes them again before they reach the cache.
 */
interface JoinRateLimiterInterface
{
    /** Preview of a link, per client. */
    public const PREVIEW = 'preview';

    /** Unknown or malformed token, per client. */
    public const MISS = 'miss';

    /** Accept, per joiner and per client. */
    public const ACCEPT = 'accept';

    /** Issue and rotate, per issuer. */
    public const ISSUE = 'issue';

    /**
     * Consumes one token of the limiter for the key; a disabled limiter accepts everything.
     *
     * @param string $limiter one of the constants
     *
     * @throws JoinRateLimitedException
     */
    public function consume(string $limiter, string $key): void;
}
