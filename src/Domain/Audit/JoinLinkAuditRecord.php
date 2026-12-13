<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Domain\Audit;

use Nowo\JoinLinkKitBundle\Domain\Model\ActorRef;
use Nowo\JoinLinkKitBundle\Domain\Model\JoinLinkId;
use Nowo\JoinLinkKitBundle\Domain\Model\ResourceRef;

/**
 * One audit entry (contract section 12): ids, the resource reference, the role, the token hint and the outcome; never a
 * token, a hash or a URL.
 */
final readonly class JoinLinkAuditRecord
{
    /** Link issued. */
    public const ISSUED = 'issued';

    /** Link rotated. */
    public const ROTATED = 'rotated';

    /** Link revoked. */
    public const REVOKED = 'revoked';

    /** Accept answered (Joined, AlreadyMember, AlreadyAccepted). */
    public const ACCEPTED = 'accepted';

    /** Accept refused. */
    public const REFUSED = 'refused';

    /** Links purged. */
    public const PURGED = 'purged';

    /**
     * @param string $action one of the constants
     * @param array<string, int|string|null> $context role, hint, outcome, reason, code, counts
     */
    public function __construct(
        public string $action,
        public ?JoinLinkId $linkId = null,
        public ?ResourceRef $resource = null,
        public ?ActorRef $actor = null,
        public array $context = [],
    ) {
    }

    /**
     * The record as a flat array for log and audit sinks.
     *
     * @return array<string, int|string|null>
     */
    public function toArray(): array
    {
        return [
            'action'        => $this->action,
            'link_id'       => $this->linkId?->value,
            'resource_type' => $this->resource?->type->value,
            'resource_id'   => $this->resource?->id->value,
            'actor'         => $this->actor?->value,
        ] + $this->context;
    }
}
