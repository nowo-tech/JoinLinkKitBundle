<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Infrastructure\Symfony\Security;

use Nowo\JoinLinkKitBundle\Domain\Exception\InvalidValueException;
use Nowo\JoinLinkKitBundle\Domain\Model\ActorRef;
use Nowo\JoinLinkKitBundle\Domain\Port\JoinActorResolverInterface;
use Symfony\Component\Security\Core\User\UserInterface;

/**
 * The default actor resolver: `getUserIdentifier()` of a Symfony user (null for anything else, or an identifier that
 * is not exact text). Hosts with numeric or opaque ids provide their own.
 */
final readonly class SecurityActorResolver implements JoinActorResolverInterface
{
    /**
     * {@inheritDoc}
     */
    public function fromUser(object $user): ?ActorRef
    {
        if (!$user instanceof UserInterface) {
            return null;
        }

        try {
            return new ActorRef($user->getUserIdentifier());
        } catch (InvalidValueException) {
            return null;
        }
    }
}
