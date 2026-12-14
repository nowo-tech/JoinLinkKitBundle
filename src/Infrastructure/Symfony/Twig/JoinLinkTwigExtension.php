<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Infrastructure\Symfony\Twig;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use IntlDateFormatter;
use IntlException;
use Nowo\JoinLinkKitBundle\Infrastructure\Symfony\Routing\JoinLinkRouteLoader;
use Nowo\JoinLinkKitBundle\Infrastructure\Symfony\Web\PendingJoin;
use Nowo\JoinLinkKitBundle\Infrastructure\Symfony\Web\PendingJoinStore;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;
use Twig\TwigFunction;
use ValueError;

use function extension_loaded;
use function is_string;

/**
 * `nowo_join_link_pending_path()`: the path of the join page while the session holds a join in progress, else null.
 * A host shows a "continue joining" banner on its landing page with it (sign-ins that ignore the saved target, contract
 * section 2). `|nowo_join_link_date(timezone, date_only)`: a date of the join page in the request locale (ext-intl's
 * medium date, plus the short time unless `date_only`), `Y-m-d` / `Y-m-d H:i` without ext-intl or for a locale ICU
 * refuses. A date-only value is a calendar day: printed as given, never moved into another zone. Reads the current
 * request on every call.
 */
final class JoinLinkTwigExtension extends AbstractExtension
{
    /** Locale when there is no request. */
    private const DEFAULT_LOCALE = 'en';

    /** Whether ext-intl formats the dates. */
    private readonly bool $intl;

    /**
     * Builds the extension.
     *
     * @param bool|null $intl null: `extension_loaded('intl')`
     */
    public function __construct(
        private readonly RequestStack $requests,
        private readonly PendingJoinStore $pending,
        private readonly UrlGeneratorInterface $router,
        ?bool $intl = null,
    ) {
        $this->intl = $intl ?? extension_loaded('intl');
    }

    /**
     * {@inheritDoc}
     */
    public function getFunctions(): array
    {
        return [new TwigFunction('nowo_join_link_pending_path', $this->pendingPath(...))];
    }

    /**
     * {@inheritDoc}
     */
    public function getFilters(): array
    {
        return [new TwigFilter('nowo_join_link_date', $this->formatDate(...))];
    }

    /**
     * The join page path, or null.
     */
    public function pendingPath(): ?string
    {
        $request = $this->requests->getCurrentRequest();
        if (!$request instanceof Request || !$this->pending->get($request) instanceof PendingJoin) {
            return null;
        }

        return $this->router->generate(JoinLinkRouteLoader::SHOW);
    }

    /**
     * The date localized for the request: medium date and short time in `$timezone` (else its own zone), or, when
     * `$dateOnly`, the calendar day of `$at` as given (its own zone, `$timezone` ignored: a day does not move).
     *
     * @param string|null $timezone IANA zone (a `JoinPreview` validated it)
     */
    public function formatDate(DateTimeInterface $at, ?string $timezone = null, bool $dateOnly = false): string
    {
        $zone  = $timezone !== null && !$dateOnly ? new DateTimeZone($timezone) : $at->getTimezone();
        $local = DateTimeImmutable::createFromInterface($at)->setTimezone($zone);
        $plain = $local->format($dateOnly ? 'Y-m-d' : 'Y-m-d H:i');
        if (!$this->intl) {
            return $plain;
        }

        try {
            $formatter = new IntlDateFormatter($this->locale(), IntlDateFormatter::MEDIUM, $dateOnly ? IntlDateFormatter::NONE : IntlDateFormatter::SHORT, $zone);
        } catch (IntlException|ValueError) {
            return $plain;
        }
        $text = $formatter->format($local);

        return is_string($text) ? $text : $plain;
    }

    /**
     * The locale of the current request.
     */
    private function locale(): string
    {
        return $this->requests->getCurrentRequest()?->getLocale() ?? self::DEFAULT_LOCALE;
    }
}
