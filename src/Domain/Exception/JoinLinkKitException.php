<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Domain\Exception;

use RuntimeException;

/**
 * Base of every JoinLinkKit failure (contract section 5.3). The message is static English text and never carries a
 * token, a hash, a resource id or an actor reference; {@see errorCode()} is the stable code (`JOIN_00x`, `RATE_001`,
 * `ACCESS_00x`) and {@see messageKey()} the translation key in the `NowoJoinLinkKitBundle` domain.
 */
abstract class JoinLinkKitException extends RuntimeException
{
    /**
     * The stable error code.
     */
    abstract public function errorCode(): string;

    /**
     * The translation key of the static message.
     */
    public function messageKey(): string
    {
        return 'join_link_kit.error.' . $this->errorCode();
    }
}
