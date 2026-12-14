<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Domain\Model;

use Nowo\JoinLinkKitBundle\Domain\Exception\InvalidValueException;
use SensitiveParameter;

/**
 * What a visitor presents: the hash of a token (from the URL or JSON body through {@see fromToken()}, or from the
 * session entry through {@see fromHash()}). The application never sees the clear token of a visitor.
 */
final readonly class PresentedToken
{
    /**
     * @param bool $wellFormed false: the text had no token syntax (looked up as a miss without touching the database)
     */
    private function __construct(public ?TokenHash $hash, public bool $wellFormed)
    {
    }

    /**
     * From the text a visitor sent (URL path or JSON body); malformed text gives a token that never matches.
     */
    public static function fromToken(#[SensitiveParameter] string $token): self
    {
        try {
            return new self((new JoinToken($token))->hash(), true);
        } catch (InvalidValueException) {
            return new self(null, false);
        }
    }

    /**
     * From a hash kept in the session by the bundle's join pages. Never build it from request data (a query, a body, a
     * header or a cookie): a caller who could choose the hash would skip the token syntax check and the miss limiter.
     * Use {@see fromToken()} for anything a visitor sends.
     *
     * @internal the join pages' session entry only; not covered by the backward-compatibility promise
     */
    public static function fromHash(TokenHash $hash): self
    {
        return new self($hash, true);
    }
}
