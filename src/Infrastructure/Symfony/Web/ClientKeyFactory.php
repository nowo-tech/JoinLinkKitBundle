<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Infrastructure\Symfony\Web;

use Nowo\JoinLinkKitBundle\Domain\Model\ClientKey;
use SensitiveParameter;
use Symfony\Component\HttpFoundation\Request;

use function filter_var;
use function hash;
use function inet_ntop;
use function inet_pton;
use function is_string;
use function str_pad;
use function str_starts_with;
use function strlen;
use function substr;

use const FILTER_VALIDATE_IP;

/**
 * The client key of a request for the rate limiters (contract section 13.2): SHA-256 of the server-side salt and the
 * client IP (IPv6 truncated to its /64). Never stored outside the limiter cache.
 *
 * @internal hosts depend on {@see JoinClientKeyFactoryInterface} (autowirable); this implementation may change
 */
final readonly class ClientKeyFactory implements JoinClientKeyFactoryInterface
{
    /** The first 12 bytes of an IPv4-mapped IPv6 address. */
    private const MAPPED = "\0\0\0\0\0\0\0\0\0\0\xff\xff";

    /**
     * @param string $salt `rate_limit.ip_salt` (default `%kernel.secret%`)
     */
    public function __construct(#[SensitiveParameter] private string $salt)
    {
    }

    /**
     * {@inheritDoc}
     */
    public function fromRequest(Request $request): ClientKey
    {
        return $this->fromIp($request->getClientIp());
    }

    /**
     * {@inheritDoc}
     */
    public function fromIp(?string $ip): ClientKey
    {
        return new ClientKey(hash('sha256', $this->salt . '|' . self::network($ip)));
    }

    /**
     * The IPv4 address (also of an IPv4-mapped IPv6 address, `::ffff:a.b.c.d`), the /64 of an IPv6 address, or `unknown`.
     */
    private static function network(?string $ip): string
    {
        $packed = is_string($ip) && filter_var($ip, FILTER_VALIDATE_IP) !== false ? inet_pton($ip) : false;
        if (!is_string($packed)) {
            return 'unknown';
        }
        if (strlen($packed) === 16 && str_starts_with($packed, self::MAPPED)) {
            $packed = substr($packed, 12);
        }
        if (strlen($packed) === 16) {
            $network = inet_ntop(str_pad(substr($packed, 0, 8), 16, "\0"));

            return is_string($network) ? $network . '/64' : 'unknown';
        }

        $address = inet_ntop($packed);

        return is_string($address) ? $address : 'unknown';
    }
}
