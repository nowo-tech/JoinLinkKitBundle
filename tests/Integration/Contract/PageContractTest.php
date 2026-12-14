<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Tests\Integration\Contract;

use DateTimeImmutable;
use DateTimeZone;
use Nowo\FormKitBundle\Form\Constraint\ConstraintDefinitionFactory;
use Nowo\FormKitBundle\Form\FormOptionsMerger;
use Nowo\JoinLinkKitBundle\Domain\Exception\JoinRefusedException;
use Nowo\JoinLinkKitBundle\Domain\Link\JoinPreview;
use Nowo\JoinLinkKitBundle\Domain\Link\JoinPreviewView;
use Nowo\JoinLinkKitBundle\Domain\Model\JoinLinkId;
use Nowo\JoinLinkKitBundle\Infrastructure\Symfony\Form\FormProfile;
use Nowo\JoinLinkKitBundle\Infrastructure\Symfony\Form\JoinAcceptType;
use Nowo\JoinLinkKitBundle\Infrastructure\Symfony\Twig\JoinLinkTwigExtension;
use Nowo\JoinLinkKitBundle\Infrastructure\Symfony\Web\PendingJoinStore;
use Nowo\UiKitBundle\Test\PageContractTestCase;
use Nowo\UiKitBundle\Test\PageFixture;
use Nowo\UiKitBundle\View\AuthPage;
use Nowo\UiKitBundle\View\Label;
use Nowo\UiKitBundle\View\Link;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Form\Extension\Csrf\CsrfExtension;
use Symfony\Component\Form\Forms;
use Symfony\Component\Form\FormView;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Twig\Environment;

use function dirname;

/**
 * REQ-UI-003 page contract of the one bundle page, `join.html.twig`, on the UiKit auth scaffold: the preview with the
 * Join form, the preview for a visitor (Sign in / Create account), the member view and the message pages (gone,
 * refused, rate limited).
 */
final class PageContractTest extends PageContractTestCase
{
    private const TEMPLATE = '@NowoJoinLinkKitBundle/join.html.twig';

    private const LINK = '01936f2a-0000-7000-8000-0000000000aa';

    public static function pageFixtures(): iterable
    {
        yield 'preview (join form)' => new PageFixture(self::TEMPLATE, ['page' => new AuthPage(
            'Saturday walk',
            self::acceptForm(),
            'A shared board',
            submitLabel: self::label('page.join'),
            bundle: FormProfile::DOMAIN,
            attributes: ['data-testid' => 'join-link-kit-preview'],
            formAttributes: ['data-testid' => 'join-link-kit-accept-form'],
            documentTitle: self::label('page.document_title'),
        ), 'view' => self::view(false)]);
        yield 'preview (visitor)' => new PageFixture(self::TEMPLATE, ['page' => new AuthPage(
            'Saturday walk',
            intro: 'A shared board',
            links: [new Link(self::label('page.sign_in'), '/login?_target_path=/j'), new Link(self::label('page.create_account'), '/register?_target_path=/j')],
            bundle: FormProfile::DOMAIN,
            documentTitle: self::label('page.document_title'),
        ), 'view' => self::view(false)]);
        yield 'preview (member)' => new PageFixture(self::TEMPLATE, ['page' => new AuthPage(
            'Saturday walk',
            intro: self::label('page.already_member'),
            links: [new Link(self::label('page.open'), '/boards/b1')],
            bundle: FormProfile::DOMAIN,
            documentTitle: self::label('page.document_title'),
        ), 'view' => self::view(true)]);
        yield 'preview (date-only start)' => new PageFixture(self::TEMPLATE, ['page' => new AuthPage(
            'Saturday walk',
            intro: 'A shared board',
            links: [new Link(self::label('page.sign_in'), '/login?_target_path=/j')],
            bundle: FormProfile::DOMAIN,
            documentTitle: self::label('page.document_title'),
        ), 'view' => self::view(false, true)]);
        foreach (['revoked', 'expired', 'used_up'] as $reason) {
            yield 'gone (' . $reason . ')' => new PageFixture(self::TEMPLATE, ['page' => new AuthPage(self::label('page.gone.title'), intro: self::label('page.gone.' . $reason), bundle: FormProfile::DOMAIN), 'view' => null]);
        }
        foreach ([JoinRefusedException::NOT_ELIGIBLE, JoinRefusedException::CAPACITY, JoinRefusedException::REMOVED] as $reason) {
            yield 'refused (' . $reason . ')' => new PageFixture(self::TEMPLATE, ['page' => new AuthPage(self::label('page.refused.title'), intro: self::label('refused.' . $reason), bundle: FormProfile::DOMAIN), 'view' => null]);
        }
        foreach (['not_found', 'rate_limited', 'conflict'] as $message) {
            yield 'message (' . $message . ')' => new PageFixture(self::TEMPLATE, ['page' => new AuthPage(self::label('page.' . $message . '.title'), intro: self::label('page.' . $message . '.intro'), bundle: FormProfile::DOMAIN), 'view' => null]);
        }
    }

    /**
     * The bundle's Twig extension (the `|nowo_join_link_date` filter of the preview).
     */
    protected function configureTwig(Environment $twig): void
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
        $twig->addExtension(new JoinLinkTwigExtension(new RequestStack(), new PendingJoinStore(new MockClock()), $router));
    }

    protected static function templatePaths(): array
    {
        return ['NowoJoinLinkKitBundle' => dirname(__DIR__, 3) . '/src/Resources/views'];
    }

    protected static function translationDirs(): array
    {
        return [dirname(__DIR__, 3) . '/src/Resources/translations'];
    }

    protected static function templatesDocument(): string
    {
        return dirname(__DIR__, 3) . '/docs/TEMPLATES.md';
    }

    protected static function strictMissingTranslations(): bool
    {
        return true;
    }

    /**
     * Preview extra keys are the host's own ids, translated in the host's `messages` catalogue (docs/TEMPLATES.md).
     */
    protected static function ignoredMissingTranslations(): array
    {
        return ['messages:meeting_point'];
    }

    /**
     * A bundle message.
     */
    private static function label(string $key): Label
    {
        return new Label('join_link_kit.' . $key, FormProfile::DOMAIN);
    }

    /**
     * The preview of the fixture link.
     */
    private static function view(bool $member, bool $dateOnly = false): JoinPreviewView
    {
        $utc = new DateTimeZone('UTC');

        return new JoinPreviewView(
            new JoinPreview('Saturday walk', new DateTimeImmutable('2026-12-20 09:30', $utc), 'Europe/Madrid', 'A shared board', '/img/walk.jpg', ['meeting_point' => 'Main square'], $dateOnly),
            new JoinLinkId(self::LINK),
            new DateTimeImmutable('2026-12-21 10:00', $utc),
            true,
            $member,
            $member ? '/boards/b1' : null,
        );
    }

    /**
     * The Join form (CSRF bound to the link) as the pages build it.
     */
    private static function acceptForm(): FormView
    {
        $tokens = new class implements CsrfTokenManagerInterface {
            public function getToken(string $tokenId): CsrfToken
            {
                return new CsrfToken($tokenId, 'csrf-' . $tokenId);
            }

            public function refreshToken(string $tokenId): CsrfToken
            {
                return $this->getToken($tokenId);
            }

            public function removeToken(string $tokenId): ?string
            {
                return null;
            }

            public function isTokenValid(CsrfToken $token): bool
            {
                return true;
            }
        };

        $profile = ['translation_domain' => FormProfile::DOMAIN, 'defaults' => ['attr' => [], 'row_attr' => []], 'field_types' => []];
        $type    = new JoinAcceptType();
        $type->setFormOptionsMerger(new FormOptionsMerger([FormProfile::NAME => $profile, 'default' => $profile], FormProfile::NAME, new ConstraintDefinitionFactory()));

        return Forms::createFormFactoryBuilder()
            ->addExtension(new CsrfExtension($tokens))
            ->addType($type)
            ->getFormFactory()
            ->create(JoinAcceptType::class, null, ['link_id' => self::LINK, 'action' => '/j/accept', 'method' => 'POST'])
            ->createView();
    }
}
