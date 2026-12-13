<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Infrastructure\Symfony\Event;

/**
 * Event names of the bundle (the domain events are dispatched under their class name).
 */
final class JoinLinkEvents
{
    /** {@see JoinLinkAccessCheckEvent}: grant or deny a manage decision. */
    public const ACCESS_CHECK = 'nowo_join_link_kit.access_check';
}
