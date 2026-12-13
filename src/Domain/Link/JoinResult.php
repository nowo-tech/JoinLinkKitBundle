<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Domain\Link;

use Nowo\JoinLinkKitBundle\Domain\Model\JoinLinkId;
use Nowo\JoinLinkKitBundle\Domain\Model\ResourceRef;

/**
 * The answer of an accept.
 */
final readonly class JoinResult
{
    /**
     * @param string|null $landingPath same-origin path where the joiner lands (validated), null when the provider's
     *                                 path was refused
     */
    public function __construct(
        public AcceptOutcome $outcome,
        public JoinLinkId $linkId,
        public ResourceRef $resource,
        public ?string $landingPath,
    ) {
    }
}
