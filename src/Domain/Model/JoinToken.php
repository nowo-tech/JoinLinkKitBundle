<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Domain\Model;

use JsonSerializable;
use LogicException;
use Nowo\JoinLinkKitBundle\Domain\Exception\InvalidValueException;
use SensitiveParameter;
use Stringable;

use function hash;
use function preg_match;
use function substr;

/**
 * A join link token: `jl1_` + 43 base64url characters (32 random bytes, Q-JL-2). A bearer secret: it is never stored,
 * logged, serialised or put in events; string conversion, JSON and debug output are redacted. Only
 * {@see reveal()} returns the secret, for the issue / rotate result shown once.
 */
final class JoinToken implements JsonSerializable, Stringable
{
    /** Format version prefix (secret-scanner friendly). */
    public const PREFIX = 'jl1_';

    /** The token pattern. */
    public const PATTERN = '/\Ajl1_[A-Za-z0-9_-]{43}\z/D';

    /** What every string form of the token shows. */
    public const REDACTED = 'jl1_[redacted]';

    private readonly string $secret;

    /**
     * @throws InvalidValueException when the text is not a token
     */
    public function __construct(#[SensitiveParameter] string $token)
    {
        if (preg_match(self::PATTERN, $token) !== 1) {
            throw new InvalidValueException('Invalid join token.');
        }
        $this->secret = $token;
    }

    /**
     * Whether the text has the token syntax (cheap check before any lookup).
     */
    public static function isWellFormed(#[SensitiveParameter] string $token): bool
    {
        return preg_match(self::PATTERN, $token) === 1;
    }

    /**
     * The secret token, for the one-time issue / rotate result.
     */
    public function reveal(): string
    {
        return $this->secret;
    }

    /**
     * SHA-256 of the full token string.
     */
    public function hash(): TokenHash
    {
        return new TokenHash(hash('sha256', $this->secret));
    }

    /**
     * The last 4 characters.
     */
    public function hint(): TokenHint
    {
        return new TokenHint(substr($this->secret, -4));
    }

    /**
     * Redacted.
     */
    public function __toString(): string
    {
        return self::REDACTED;
    }

    /**
     * Redacted.
     */
    public function jsonSerialize(): string
    {
        return self::REDACTED;
    }

    /**
     * Redacted (var_dump, print_r).
     *
     * @return array{token: string}
     */
    public function __debugInfo(): array
    {
        return ['token' => self::REDACTED];
    }

    /**
     * Never serialised.
     *
     * @throws LogicException
     *
     * @return array<string, mixed>
     */
    public function __serialize(): array
    {
        throw new LogicException('A join token is never serialised.');
    }
}
