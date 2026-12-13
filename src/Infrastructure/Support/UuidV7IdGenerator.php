<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Infrastructure\Support;

use Nowo\JoinLinkKitBundle\Domain\Model\JoinLinkId;
use Nowo\JoinLinkKitBundle\Domain\Port\IdGeneratorInterface;
use Symfony\Component\Uid\Uuid;

/**
 * UUID v7 ids (time-ordered: the keyset lists page by id).
 */
final readonly class UuidV7IdGenerator implements IdGeneratorInterface
{
    /**
     * {@inheritDoc}
     */
    public function linkId(): JoinLinkId
    {
        return new JoinLinkId(Uuid::v7()->toRfc4122());
    }

    /**
     * {@inheritDoc}
     */
    public function acceptanceId(): string
    {
        return Uuid::v7()->toRfc4122();
    }
}
