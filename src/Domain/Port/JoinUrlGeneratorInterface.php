<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Domain\Port;

use Nowo\JoinLinkKitBundle\Domain\Model\JoinToken;
use SensitiveParameter;

/**
 * Builds the absolute URL of a fresh token (default: the bundle's `/j/{token}` route when the pages are on). A host
 * with its own front end (a mobile app link, another domain) provides its own (`links.url_generator`).
 */
interface JoinUrlGeneratorInterface
{
    /**
     * The absolute URL, or null when none can be built.
     */
    public function url(#[SensitiveParameter] JoinToken $token): ?string;
}
