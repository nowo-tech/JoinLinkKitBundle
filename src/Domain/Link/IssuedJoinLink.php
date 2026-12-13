<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Domain\Link;

use Nowo\JoinLinkKitBundle\Domain\Model\JoinToken;

/**
 * The result of an issue or a rotate: the only object that ever carries the token, returned once (Q-JL-3). Show
 * `$url` (or the token) to the owner now; it cannot be read again later ("copy again" = rotate).
 */
final readonly class IssuedJoinLink
{
    /**
     * @param string|null $url absolute join URL (`/j/{token}` of the bundle's pages, or the host's generator), null
     *                         when no URL generator is available (the host builds it from the token)
     */
    public function __construct(public JoinLinkSnapshot $link, public JoinToken $token, public ?string $url)
    {
    }
}
