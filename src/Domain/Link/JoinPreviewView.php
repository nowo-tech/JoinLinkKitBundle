<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Domain\Link;

use DateTimeImmutable;
use Nowo\JoinLinkKitBundle\Domain\Model\JoinLinkId;

/**
 * The answer of a preview: the host's preview of a usable link and what the viewer can do with it.
 */
final readonly class JoinPreviewView
{
    /**
     * @param bool $signedIn whether a viewer was given
     * @param bool $alreadyMember whether the viewer already is a member (show "Open" instead of "Join")
     * @param string|null $landingPath validated same-origin path of the resource (only for members)
     */
    public function __construct(
        public JoinPreview $preview,
        public JoinLinkId $linkId,
        public DateTimeImmutable $expiresAt,
        public bool $signedIn,
        public bool $alreadyMember,
        public ?string $landingPath,
    ) {
    }

    /**
     * Whether the viewer may press Join now.
     */
    public function canAccept(): bool
    {
        return $this->signedIn && !$this->alreadyMember;
    }
}
