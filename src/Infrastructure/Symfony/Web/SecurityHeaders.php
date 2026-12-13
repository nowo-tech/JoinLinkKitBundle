<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Infrastructure\Symfony\Web;

use Symfony\Component\HttpFoundation\Response;

/**
 * Headers of every join page response (contract section 11.1): no caching, no referrer (the token never reaches a
 * third party through `Referer`), no indexing, no framing (clickjacking on Join).
 */
final class SecurityHeaders
{
    /**
     * Sets the headers on the response.
     */
    public static function apply(Response $response): Response
    {
        $response->setPrivate();
        $response->headers->addCacheControlDirective('no-store');
        $response->headers->addCacheControlDirective('no-cache');
        $response->headers->set('Referrer-Policy', 'no-referrer');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('Content-Security-Policy', "frame-ancestors 'none'");

        return $response;
    }
}
