<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Domain\Model;

use Nowo\JoinLinkKitBundle\Domain\Exception\InvalidValueException;

use function hash_equals;
use function preg_match;

/**
 * SHA-256 of the full token string (prefix included), as 64 lowercase hex characters: the only form of a token the
 * bundle stores (database, session). A hash of a 256-bit random value cannot be reversed.
 */
final readonly class TokenHash
{
    /**
     * @param string $hex 64 lowercase hex characters
     *
     * @throws InvalidValueException
     */
    public function __construct(public string $hex)
    {
        if (preg_match('/\A[0-9a-f]{64}\z/D', $hex) !== 1) {
            throw new InvalidValueException('Invalid token hash.');
        }
    }

    /**
     * Constant-time equality (REQ-SEC-006 rule 2 re-check after the indexed lookup).
     */
    public function equals(self $other): bool
    {
        return hash_equals($this->hex, $other->hex);
    }
}
