<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Domain\Model;

use Nowo\JoinLinkKitBundle\Domain\Exception\InvalidValueException;
use Stringable;

use function preg_match;

/**
 * The public id of a link (UUID, lowercase canonical form; v7 when the bundle generates it). Used in lists, events,
 * audit and the CSRF token id; never derived from the token.
 */
final readonly class JoinLinkId implements Stringable
{
    /**
     * @throws InvalidValueException
     */
    public function __construct(public string $value)
    {
        if (preg_match('/\A[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\z/D', $value) !== 1) {
            throw new InvalidValueException('Invalid join link id.');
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
     * The id.
     */
    public function __toString(): string
    {
        return $this->value;
    }
}
