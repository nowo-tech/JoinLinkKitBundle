<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use DateTimeZone;
use Nowo\JoinLinkKitBundle\Infrastructure\Symfony\Twig\JoinLinkTwigExtension;
use Nowo\JoinLinkKitBundle\Infrastructure\Symfony\Web\PendingJoinStore;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\RequestContext;

/**
 * `|nowo_join_link_date`: localized with ext-intl in the request locale, `Y-m-d` / `Y-m-d H:i` without it; date-only
 * starts never show a time; the zone of the preview (else the date's own) decides the day.
 */
final class JoinDateFormatTest extends TestCase
{
    #[Test]
    public function withoutIntlTheDatesAreIsoLike(): void
    {
        $extension = $this->extension(new RequestStack(), false);
        $start     = new DateTimeImmutable('2026-12-20 08:30', new DateTimeZone('UTC'));
        self::assertSame('2026-12-20 09:30', $extension->formatDate($start, 'Europe/Madrid'));
        self::assertSame('2026-12-20 08:30', $extension->formatDate($start));
        self::assertSame('2026-12-20', $extension->formatDate(new DateTimeImmutable('2026-12-20 00:00', new DateTimeZone('Europe/Madrid')), null, true), 'a date-only start keeps its day, no 00:00');
        self::assertSame('2026-12-20', $extension->formatDate(new DateTimeImmutable('2026-12-20 00:00', new DateTimeZone('Europe/Madrid')), 'Europe/Madrid', true));
        self::assertSame('nowo_join_link_date', $extension->getFilters()[0]->getName());
    }

    #[Test]
    #[RequiresPhpExtension('intl')]
    public function withIntlTheDatesFollowTheRequestLocale(): void
    {
        $requests  = new RequestStack();
        $extension = $this->extension($requests);
        $start     = new DateTimeImmutable('2026-12-20 08:30', new DateTimeZone('UTC'));
        $english   = $extension->formatDate($start, 'Europe/Madrid');
        self::assertStringContainsString('Dec', $english, 'no request: English');
        self::assertStringContainsString('9:30', $english);

        $request = Request::create('/j');
        $request->setLocale('es');
        $requests->push($request);
        $spanish = $extension->formatDate($start, 'Europe/Madrid');
        self::assertStringContainsString('dic', $spanish);
        self::assertStringContainsString('9:30', $spanish);
        $day = $extension->formatDate(new DateTimeImmutable('2026-12-20', new DateTimeZone('Europe/Madrid')), 'Europe/Madrid', true);
        self::assertStringContainsString('20', $day);
        self::assertStringContainsString('dic', $day);
        self::assertStringNotContainsString(':', $day, 'a date-only start has no time');
        $requests->pop();
    }

    private function extension(RequestStack $requests, ?bool $intl = null): JoinLinkTwigExtension
    {
        $router = new class implements UrlGeneratorInterface {
            public function setContext(RequestContext $context): void
            {
            }

            public function getContext(): RequestContext
            {
                return new RequestContext();
            }

            /**
             * @param array<string, mixed> $parameters
             */
            public function generate(string $name, array $parameters = [], int $referenceType = self::ABSOLUTE_PATH): string
            {
                return '/j';
            }
        };

        return new JoinLinkTwigExtension($requests, new PendingJoinStore(new MockClock()), $router, $intl);
    }
}
