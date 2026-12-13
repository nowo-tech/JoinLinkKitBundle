<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Domain\Exception;

/**
 * A link that existed but can no longer be used (expired, revoked, used up): answered with 410 and the reason
 * (Q-JL-5), so the page can say "ask the organiser for a new link".
 */
abstract class JoinLinkGoneException extends JoinLinkKitException
{
    /**
     * The reason shown to the holder: `expired`, `revoked` or `used_up`.
     */
    abstract public function reason(): string;
}
