<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Domain\Model;

use Nowo\JoinLinkKitBundle\Domain\Exception\InvalidValueException;
use Stringable;

/**
 * The host's id of a resource: 1–128 bytes of exact text (REQ-SEC-006), compared with `===`.
 */
final readonly class ResourceId implements Stringable
{
    /**
     * @throws InvalidValueException
     */
    public function __construct(public string $value)
    {
        ExactText::assert($value, 128, 'Invalid resource id.');
    }

    /**
     * Byte-exact equality.
     */
    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }

    /**
     * The id.
     */
    public function __toString(): string
    {
        return $this->value;
    }
}
