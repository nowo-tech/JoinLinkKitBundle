<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Domain\Model;

use Nowo\JoinLinkKitBundle\Domain\Exception\InvalidValueException;

use function preg_match;

/**
 * An opaque, already hashed client key for the rate limiters (the HTTP edge derives it from the IP: SHA-256 of a
 * server-side salt and the IP truncated to /64 for IPv6). Never stored outside the limiter cache.
 */
final readonly class ClientKey
{
    /**
     * @param string $value 16–64 lowercase hex characters
     *
     * @throws InvalidValueException
     */
    public function __construct(public string $value)
    {
        if (preg_match('/\A[0-9a-f]{16,64}\z/D', $value) !== 1) {
            throw new InvalidValueException('Invalid client key.');
        }
    }
}
