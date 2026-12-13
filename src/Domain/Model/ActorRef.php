<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Domain\Model;

use Nowo\JoinLinkKitBundle\Domain\Exception\InvalidValueException;
use Stringable;

/**
 * A pseudonymous user reference (issuer, revoker, joiner): 1–190 bytes of exact text (REQ-SEC-006).
 */
final readonly class ActorRef implements Stringable
{
    /**
     * @throws InvalidValueException
     */
    public function __construct(public string $value)
    {
        ExactText::assert($value, 190, 'Invalid actor reference.');
    }

    /**
     * Byte-exact equality.
     */
    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }

    /**
     * The reference.
     */
    public function __toString(): string
    {
        return $this->value;
    }
}
