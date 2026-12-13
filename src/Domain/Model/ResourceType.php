<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Domain\Model;

use Nowo\JoinLinkKitBundle\Domain\Exception\InvalidValueException;
use Stringable;

use function preg_match;

/**
 * The kind of host resource a link joins (`plan`, `expense_group`): `[a-z][a-z0-9_]{0,31}`, one registered provider
 * per type.
 */
final readonly class ResourceType implements Stringable
{
    /**
     * @throws InvalidValueException
     */
    public function __construct(public string $value)
    {
        if (preg_match('/\A[a-z][a-z0-9_]{0,31}\z/D', $value) !== 1) {
            throw new InvalidValueException('Invalid resource type.');
        }
    }

    /**
     * Byte-exact equality.
     */
    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }

    /**
     * The type.
     */
    public function __toString(): string
    {
        return $this->value;
    }
}
