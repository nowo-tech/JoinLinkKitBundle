<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Domain\Exception;

/**
 * JOIN_006: a value object refused its input (identifier rules of contract section 5.1). The message is a static
 * description of the rule chosen by the caller, never the refused value.
 */
final class InvalidValueException extends JoinLinkKitException
{
    /**
     * @param string $rule static text naming the broken rule (e.g. "Invalid resource type.")
     */
    public function __construct(string $rule)
    {
        parent::__construct($rule);
    }

    /**
     * {@inheritDoc}
     */
    public function errorCode(): string
    {
        return 'JOIN_006';
    }
}
