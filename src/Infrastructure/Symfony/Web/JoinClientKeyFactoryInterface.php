<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Infrastructure\Symfony\Web;

use Nowo\JoinLinkKitBundle\Domain\Model\ClientKey;
use Symfony\Component\HttpFoundation\Request;

/**
 * The client key of the rate limiters, as the bundle's join pages derive it (contract section 13.2): SHA-256 of
 * `rate_limit.ip_salt` and the client IP (an IPv4-mapped IPv6 address as IPv4, other IPv6 addresses truncated to their
 * /64). A host that calls `JoinLinkOperations::locate()`, `preview()` or `accept()` from its own controllers autowires
 * this interface, so its requests share the limiter buckets of the bundle pages instead of hashing IPs its own way.
 *
 * The key is opaque: never store it outside the limiter cache, never log it whole.
 */
interface JoinClientKeyFactoryInterface
{
    /**
     * The key of the request's client (`Request::getClientIp()`, so the host's trusted proxies apply).
     */
    public function fromRequest(Request $request): ClientKey;

    /**
     * The key of a client IP (null or not an IP: the shared `unknown` bucket). Pass only an address resolved like
     * `Request::getClientIp()` (the host's trusted proxies applied), never a raw `X-Forwarded-For` header: a client
     * sets that header itself and would pick its own bucket.
     */
    public function fromIp(?string $ip): ClientKey;
}
