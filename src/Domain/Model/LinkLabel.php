<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Domain\Model;

use Nowo\JoinLinkKitBundle\Domain\Exception\InvalidValueException;
use Stringable;

use function mb_strlen;
use function preg_match;

/**
 * A display label of a link ("Group chat", "Flyer"): 1–80 characters of valid UTF-8, no control or format characters.
 * Shown to managers only, escaped.
 */
final readonly class LinkLabel implements Stringable
{
    /**
     * @throws InvalidValueException
     */
    public function __construct(public string $value)
    {
        if (preg_match('//u', $value) !== 1 || $value === '' || mb_strlen($value, 'UTF-8') > 80 || preg_match('/[\p{Cc}\p{Cf}\x{2028}\x{2029}]/u', $value) === 1) {
            throw new InvalidValueException('Invalid link label.');
        }
    }

    /**
     * The label.
     */
    public function __toString(): string
    {
        return $this->value;
    }
}
