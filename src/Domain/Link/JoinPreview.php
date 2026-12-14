<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Domain\Link;

use DateTimeImmutable;
use DateTimeZone;
use Exception;
use Nowo\JoinLinkKitBundle\Domain\Exception\InvalidValueException;

use function count;
use function is_string;
use function mb_strlen;
use function preg_match;

/**
 * What anyone holding a link may see (Q-JL-12): chosen by the host, already safe to show anonymously. The type has no
 * slot for members, counts, e-mails or ids by design; every field is rendered escaped.
 */
final readonly class JoinPreview
{
    /**
     * @param string $title 1–120 characters
     * @param string|null $timezone IANA zone of `$startsAt` for display
     * @param string|null $subtitle up to 160 characters
     * @param string|null $imagePath same-origin absolute path (`/…`, no `//`, no backslash)
     * @param array<string, scalar> $extra up to 8 entries, keys `[a-z][a-z0-9_]{0,31}`, values up to 160 characters
     * @param bool $startsAtDateOnly `$startsAt` is a calendar date (an all-day resource): shown without the time and the
     *                               zone, read in `$timezone` when set, else in the zone of `$startsAt` itself
     *
     * @throws InvalidValueException
     */
    public function __construct(
        public string $title,
        public ?DateTimeImmutable $startsAt = null,
        public ?string $timezone = null,
        public ?string $subtitle = null,
        public ?string $imagePath = null,
        public array $extra = [],
        public bool $startsAtDateOnly = false,
    ) {
        if (!self::text($title, 120) || $title === '') {
            throw new InvalidValueException('Invalid preview title.');
        }
        if ($subtitle !== null && !self::text($subtitle, 160)) {
            throw new InvalidValueException('Invalid preview subtitle.');
        }
        if ($timezone !== null && !self::zone($timezone)) {
            throw new InvalidValueException('Invalid preview timezone.');
        }
        if ($imagePath !== null && preg_match('#\A/(?![/\\\\])[^\\\\\s]{0,254}\z#D', $imagePath) !== 1) {
            throw new InvalidValueException('Invalid preview image path.');
        }
        if (count($extra) > 8) {
            throw new InvalidValueException('Too many preview extras.');
        }
        foreach ($extra as $key => $value) {
            if (!is_string($key) || preg_match('/\A[a-z][a-z0-9_]{0,31}\z/D', $key) !== 1 || !self::text((string) $value, 160)) {
                throw new InvalidValueException('Invalid preview extra.');
            }
        }
    }

    /**
     * Valid UTF-8 without control characters, at most `$max` characters.
     */
    private static function text(string $value, int $max): bool
    {
        return preg_match('//u', $value) === 1 && mb_strlen($value, 'UTF-8') <= $max && preg_match('/[\p{Cc}\p{Cf}]/u', $value) !== 1;
    }

    /**
     * Whether the text is a timezone PHP knows.
     */
    private static function zone(string $zone): bool
    {
        try {
            new DateTimeZone($zone);

            return $zone !== '';
        } catch (Exception) {
            return false;
        }
    }
}
