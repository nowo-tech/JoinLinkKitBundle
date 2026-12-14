<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Domain\Exception;

use function preg_match;

/**
 * JOIN_005: the provider refused the grant or the role (`resource_closed`, `capacity`, `not_eligible`, `blocked`, or a
 * host key). The reason is a translation key suffix (`join_link_kit.refused.<reason>` in the bundle domain, or any
 * host key with dots), never free text with personal data.
 */
final class JoinRefusedException extends JoinLinkKitException
{
    /** The joiner is not eligible (no actor for the user, paused or unverified account). */
    public const NOT_ELIGIBLE = 'not_eligible';

    /** The resource no longer accepts members. */
    public const RESOURCE_CLOSED = 'resource_closed';

    /** The resource is full. */
    public const CAPACITY = 'capacity';

    /** The joiner is blocked from the resource. */
    public const BLOCKED = 'blocked';

    /** The issuer may not hand out the role. */
    public const ROLE_REFUSED = 'role_refused';

    /** The joiner already joined through this link and is no longer a member (removed): the link does not let them back. */
    public const REMOVED = 'removed';

    /** The refusal reason (`[a-z][a-z0-9_.]{0,63}`). */
    public readonly string $reason;

    /**
     * @param string $reason `[a-z][a-z0-9_.]{0,63}`; anything else becomes `refused`
     */
    public function __construct(string $reason = self::NOT_ELIGIBLE)
    {
        $this->reason = preg_match('/\A[a-z][a-z0-9_.]{0,63}\z/D', $reason) === 1 ? $reason : 'refused';
        parent::__construct('The join was refused.');
    }

    /**
     * {@inheritDoc}
     */
    public function errorCode(): string
    {
        return 'JOIN_005';
    }
}
