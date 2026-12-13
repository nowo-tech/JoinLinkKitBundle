<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Infrastructure\Doctrine\Entity;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use Nowo\JoinLinkKitBundle\Infrastructure\Dbal\DbalJoinLinkStore;

/**
 * Read-only mapping of `<prefix>join_link` (one row per link; the token is stored only as its SHA-256 hex). Written
 * through DBAL only ({@see DbalJoinLinkStore}); XML twin in `Resources/config/doctrine`.
 */
#[ORM\Entity(readOnly: true)]
#[ORM\Table(name: 'join_link')]
#[ORM\UniqueConstraint(name: 'join_link_token_uniq', columns: ['token_hash'])]
#[ORM\Index(name: 'join_link_resource_idx', columns: ['resource_type', 'resource_id', 'revoked_at', 'expires_at'])]
#[ORM\Index(name: 'join_link_expires_idx', columns: ['expires_at'])]
#[ORM\Index(name: 'join_link_revoked_idx', columns: ['revoked_at'])]
#[ORM\Index(name: 'join_link_issuer_idx', columns: ['issued_by'])]
class JoinLink
{
    /**
     * Mapping only; rows come from DBAL.
     */
    public function __construct(
        #[ORM\Id]
        #[ORM\Column(name: 'id', type: 'string', length: 36)]
        public readonly string $id,
        #[ORM\Column(name: 'resource_type', type: 'string', length: 32)]
        public readonly string $resourceType,
        #[ORM\Column(name: 'resource_id', type: 'string', length: 128)]
        public readonly string $resourceId,
        #[ORM\Column(name: 'role', type: 'string', length: 32)]
        public readonly string $role,
        #[ORM\Column(name: 'label', type: 'string', length: 80, nullable: true)]
        public readonly ?string $label,
        #[ORM\Column(name: 'token_hash', type: 'string', length: 64, options: ['fixed' => true])]
        public readonly string $tokenHash,
        #[ORM\Column(name: 'token_hint', type: 'string', length: 4, options: ['fixed' => true])]
        public readonly string $tokenHint,
        #[ORM\Column(name: 'issued_by', type: 'string', length: 190, nullable: true)]
        public readonly ?string $issuedBy,
        #[ORM\Column(name: 'issued_at', type: 'datetime_immutable')]
        public readonly DateTimeImmutable $issuedAt,
        #[ORM\Column(name: 'expires_at', type: 'datetime_immutable')]
        public readonly DateTimeImmutable $expiresAt,
        #[ORM\Column(name: 'max_uses', type: 'integer', nullable: true)]
        public readonly ?int $maxUses,
        #[ORM\Column(name: 'uses', type: 'integer', options: ['default' => 0])]
        public readonly int $uses,
        #[ORM\Column(name: 'revoked_at', type: 'datetime_immutable', nullable: true)]
        public readonly ?DateTimeImmutable $revokedAt,
        #[ORM\Column(name: 'revoked_by', type: 'string', length: 190, nullable: true)]
        public readonly ?string $revokedBy,
        #[ORM\Column(name: 'revoke_reason', type: 'string', length: 32, nullable: true)]
        public readonly ?string $revokeReason,
        #[ORM\Column(name: 'rotated_from', type: 'string', length: 36, nullable: true)]
        public readonly ?string $rotatedFrom,
        #[ORM\Column(name: 'version', type: 'integer', options: ['default' => 0])]
        public readonly int $version,
    ) {
    }
}
