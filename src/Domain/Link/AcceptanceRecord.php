<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Domain\Link;

use DateTimeImmutable;
use Nowo\JoinLinkKitBundle\Domain\Model\ActorRef;
use Nowo\JoinLinkKitBundle\Domain\Model\JoinLinkId;

/**
 * One acceptance row (unique per link and joiner).
 */
final readonly class AcceptanceRecord
{
    /**
     * @param AcceptOutcome $outcome Joined or AlreadyMember (never AlreadyAccepted: that is an answer, not a row)
     * @param AcceptanceState $state PendingGrant until the host grant is confirmed
     */
    public function __construct(
        public string $id,
        public JoinLinkId $linkId,
        public ActorRef $joiner,
        public AcceptOutcome $outcome,
        public DateTimeImmutable $acceptedAt,
        public AcceptanceState $state = AcceptanceState::Joined,
    ) {
    }
}
