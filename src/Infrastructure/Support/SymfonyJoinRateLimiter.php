<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Infrastructure\Support;

use Nowo\JoinLinkKitBundle\Domain\Exception\JoinRateLimitedException;
use Nowo\JoinLinkKitBundle\Domain\Port\JoinRateLimiterInterface;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

use function hash;
use function time;

/**
 * The rate limits on `symfony/rate-limiter` (contract section 13.2): one factory per limiter name (null = disabled),
 * a limiter created per call (nothing kept between requests), keys hashed again before they reach the cache pool.
 * `Retry-After` is measured against the system time, the time source of the limiters themselves.
 */
final readonly class SymfonyJoinRateLimiter implements JoinRateLimiterInterface
{
    /**
     * @param array<string, RateLimiterFactoryInterface|null> $factories limiter name => factory
     */
    public function __construct(private array $factories)
    {
    }

    /**
     * {@inheritDoc}
     */
    public function consume(string $limiter, string $key): void
    {
        $factory = $this->factories[$limiter] ?? null;
        if (!$factory instanceof RateLimiterFactoryInterface) {
            return;
        }
        $limit = $factory->create($limiter . ':' . hash('sha256', $key))->consume();
        if (!$limit->isAccepted()) {
            throw new JoinRateLimitedException($limit->getRetryAfter()->getTimestamp() - time());
        }
    }
}
