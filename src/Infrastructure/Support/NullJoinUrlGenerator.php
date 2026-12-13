<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Infrastructure\Support;

use Nowo\JoinLinkKitBundle\Domain\Model\JoinToken;
use Nowo\JoinLinkKitBundle\Domain\Port\JoinUrlGeneratorInterface;
use SensitiveParameter;

/**
 * No URL (pages off and no host generator): the host builds the link from the token of the issue result.
 */
final readonly class NullJoinUrlGenerator implements JoinUrlGeneratorInterface
{
    /**
     * {@inheritDoc}
     */
    public function url(#[SensitiveParameter] JoinToken $token): ?string
    {
        return null;
    }
}
