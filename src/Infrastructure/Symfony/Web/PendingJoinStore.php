<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Infrastructure\Symfony\Web;

use Nowo\JoinLinkKitBundle\Domain\Exception\InvalidValueException;
use Nowo\JoinLinkKitBundle\Domain\Model\JoinLinkId;
use Nowo\JoinLinkKitBundle\Domain\Model\TokenHash;
use Psr\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Request;

use function is_array;
use function is_int;
use function is_string;

/**
 * The session entry of the web flow (contract section 11.1): `GET /j/{token}` stores `{hash, link, at}` under
 * `nowo_join_link_kit.pending` (one entry; a new link replaces it), `/j` and `POST /j/accept` read it while it is
 * younger than `web.pending_ttl`. The session holds the hash, never the token. Reads the session of the request it is
 * given: nothing is kept on the service.
 */
final readonly class PendingJoinStore
{
    /** Session key. */
    public const KEY = 'nowo_join_link_kit.pending';

    /**
     * @param int $ttl seconds an entry stays valid
     */
    public function __construct(private ClockInterface $clock, private int $ttl = 3600)
    {
    }

    /**
     * Stores the entry.
     */
    public function put(Request $request, TokenHash $hash, JoinLinkId $linkId): void
    {
        $request->getSession()->set(self::KEY, ['hash' => $hash->hex, 'link' => $linkId->value, 'at' => $this->clock->now()->getTimestamp()]);
    }

    /**
     * The entry, or null when there is none or it is too old (an old entry is removed).
     */
    public function get(Request $request): ?PendingJoin
    {
        if (!$request->hasSession()) {
            return null;
        }
        $session = $request->getSession();
        $entry   = $session->get(self::KEY);
        if (!is_array($entry) || !is_string($entry['hash'] ?? null) || !is_string($entry['link'] ?? null) || !is_int($entry['at'] ?? null)) {
            return null;
        }
        if ($this->clock->now()->getTimestamp() > $entry['at'] + $this->ttl) {
            $session->remove(self::KEY);

            return null;
        }

        try {
            return new PendingJoin(new TokenHash($entry['hash']), new JoinLinkId($entry['link']));
        } catch (InvalidValueException) {
            $session->remove(self::KEY);

            return null;
        }
    }

    /**
     * Removes the entry.
     */
    public function clear(Request $request): void
    {
        if ($request->hasSession()) {
            $request->getSession()->remove(self::KEY);
        }
    }
}
