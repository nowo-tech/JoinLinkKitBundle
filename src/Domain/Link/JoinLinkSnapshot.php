<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Domain\Link;

use DateTimeImmutable;
use Nowo\JoinLinkKitBundle\Domain\Model\ActorRef;
use Nowo\JoinLinkKitBundle\Domain\Model\GrantRole;
use Nowo\JoinLinkKitBundle\Domain\Model\JoinLinkId;
use Nowo\JoinLinkKitBundle\Domain\Model\LinkLabel;
use Nowo\JoinLinkKitBundle\Domain\Model\ResourceRef;
use Nowo\JoinLinkKitBundle\Domain\Model\TokenHint;

use function max;

/**
 * A link as stored, without its token or hash (contract section 5.2): safe for lists, events and audit.
 */
final readonly class JoinLinkSnapshot
{
    /**
     * Builds the snapshot.
     */
    public function __construct(
        public JoinLinkId $id,
        public ResourceRef $resource,
        public GrantRole $role,
        public ?LinkLabel $label,
        public TokenHint $hint,
        public ?ActorRef $issuedBy,
        public DateTimeImmutable $issuedAt,
        public DateTimeImmutable $expiresAt,
        public ?int $maxUses,
        public int $uses = 0,
        public ?DateTimeImmutable $revokedAt = null,
        public ?ActorRef $revokedBy = null,
        public ?RevokeReason $revokeReason = null,
        public ?JoinLinkId $rotatedFrom = null,
    ) {
    }

    /**
     * The status at `$now`: revoked first, then expired (`expiresAt <= now`), then used up, else active.
     */
    public function status(DateTimeImmutable $now): JoinLinkStatus
    {
        return match (true) {
            $this->revokedAt instanceof DateTimeImmutable => JoinLinkStatus::Revoked,
            $this->expiresAt <= $now                      => JoinLinkStatus::Expired,
            $this->isExhausted()                          => JoinLinkStatus::Exhausted,
            default                                       => JoinLinkStatus::Active,
        };
    }

    /**
     * Whether no use is left for a new joiner.
     */
    public function isExhausted(): bool
    {
        return $this->maxUses !== null && $this->uses >= $this->maxUses;
    }

    /**
     * The uses left (null: no cap).
     */
    public function usesLeft(): ?int
    {
        return $this->maxUses === null ? null : max(0, $this->maxUses - $this->uses);
    }
}
