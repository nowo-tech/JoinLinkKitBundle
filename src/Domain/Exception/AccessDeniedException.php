<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Domain\Exception;

/**
 * ACCESS_001 (the resource is hidden: 404) or ACCESS_002 (forbidden: 403): the viewer may not manage the join links of
 * the resource (`security.hide_forbidden_resources`, default hidden).
 */
final class AccessDeniedException extends JoinLinkKitException
{
    /**
     * @param bool $hidden true: answer as if the resource did not exist (ACCESS_001)
     */
    public function __construct(public readonly bool $hidden = true)
    {
        parent::__construct('Access denied.');
    }

    /**
     * {@inheritDoc}
     */
    public function errorCode(): string
    {
        return $this->hidden ? 'ACCESS_001' : 'ACCESS_002';
    }
}
