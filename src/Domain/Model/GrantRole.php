<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Domain\Model;

use Nowo\JoinLinkKitBundle\Domain\Exception\InvalidValueException;
use Stringable;

use function preg_match;

/**
 * The role a link grants (`participant`, `viewer`): `[a-z][a-z0-9_]{0,31}`, host-defined, validated by the provider at
 * issue (no escalation by link) and handed to `grant()`.
 */
final readonly class GrantRole implements Stringable
{
    /**
     * @throws InvalidValueException
     */
    public function __construct(public string $value)
    {
        if (preg_match('/\A[a-z][a-z0-9_]{0,31}\z/D', $value) !== 1) {
            throw new InvalidValueException('Invalid grant role.');
        }
    }

    /**
     * The role.
     */
    public function __toString(): string
    {
        return $this->value;
    }
}
