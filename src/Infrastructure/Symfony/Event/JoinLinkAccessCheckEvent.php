<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Infrastructure\Symfony\Event;

use Nowo\JoinLinkKitBundle\Domain\Model\ResourceRef;
use Symfony\Contracts\EventDispatcher\Event;

/**
 * Lets a listener grant or deny managing the links of a resource (house access pattern): the checker's decision is
 * the default; listeners may change it.
 */
final class JoinLinkAccessCheckEvent extends Event
{
    /**
     * @param object|null $user the security user (null: none)
     * @param bool $granted the checker's decision
     */
    public function __construct(public readonly ?object $user, public readonly ResourceRef $resource, private bool $granted)
    {
    }

    /**
     * The decision.
     */
    public function isGranted(): bool
    {
        return $this->granted;
    }

    /**
     * Grants access.
     */
    public function grant(): void
    {
        // @igor-ignore - one event object per dispatch, never a shared service.
        $this->granted = true;
    }

    /**
     * Denies access.
     */
    public function deny(): void
    {
        // @igor-ignore - one event object per dispatch, never a shared service.
        $this->granted = false;
    }
}
