<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Domain\Link;

/**
 * What the bundle holds about one actor (GDPR access request, contract section 14): their acceptances and the links
 * they issued.
 */
final readonly class ActorExport
{
    /**
     * @param list<AcceptanceRecord> $acceptances
     * @param list<JoinLinkSnapshot> $issued
     */
    public function __construct(public array $acceptances, public array $issued)
    {
    }
}
