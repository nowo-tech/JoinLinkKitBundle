<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Domain\Model;

use Nowo\JoinLinkKitBundle\Domain\Exception\InvalidValueException;
use Stringable;

use function preg_match;

/**
 * The last 4 characters of a token (about 24 of its 256 bits), shown in lists so an owner can tell links apart.
 */
final readonly class TokenHint implements Stringable
{
    /**
     * @throws InvalidValueException
     */
    public function __construct(public string $value)
    {
        if (preg_match('/\A[A-Za-z0-9_-]{4}\z/D', $value) !== 1) {
            throw new InvalidValueException('Invalid token hint.');
        }
    }

    /**
     * The hint as displayed (`…AbCd`).
     */
    public function __toString(): string
    {
        return '…' . $this->value;
    }
}
