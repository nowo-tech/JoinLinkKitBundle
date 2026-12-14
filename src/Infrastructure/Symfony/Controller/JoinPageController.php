<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Infrastructure\Symfony\Controller;

use Nowo\JoinLinkKitBundle\Application\JoinLinkOperations;
use Nowo\JoinLinkKitBundle\Domain\Exception\JoinLinkGoneException;
use Nowo\JoinLinkKitBundle\Domain\Exception\JoinLinkNotFoundException;
use Nowo\JoinLinkKitBundle\Domain\Exception\JoinRateLimitedException;
use Nowo\JoinLinkKitBundle\Domain\Exception\JoinRefusedException;
use Nowo\JoinLinkKitBundle\Domain\Link\AcceptOutcome;
use Nowo\JoinLinkKitBundle\Domain\Link\JoinPreviewView;
use Nowo\JoinLinkKitBundle\Domain\Model\PresentedToken;
use Nowo\JoinLinkKitBundle\Domain\Model\TokenHash;
use Nowo\JoinLinkKitBundle\Domain\Port\JoinRegistrationAvailabilityInterface;
use Nowo\JoinLinkKitBundle\Infrastructure\Symfony\Form\FormProfile;
use Nowo\JoinLinkKitBundle\Infrastructure\Symfony\Form\JoinAcceptType;
use Nowo\JoinLinkKitBundle\Infrastructure\Symfony\Routing\JoinLinkRouteLoader;
use Nowo\JoinLinkKitBundle\Infrastructure\Symfony\Security\JoinLinkGuard;
use Nowo\JoinLinkKitBundle\Infrastructure\Symfony\Web\JoinClientKeyFactoryInterface;
use Nowo\JoinLinkKitBundle\Infrastructure\Symfony\Web\PendingJoin;
use Nowo\JoinLinkKitBundle\Infrastructure\Symfony\Web\PendingJoinStore;
use Nowo\JoinLinkKitBundle\Infrastructure\Symfony\Web\SecurityHeaders;
use Nowo\JoinLinkKitBundle\Infrastructure\Symfony\Web\WebOptions;
use Nowo\TransactionContract\ConcurrencyConflict;
use Nowo\TransactionContract\ConflictCode;
use Nowo\UiKitBundle\View\AuthPage;
use Nowo\UiKitBundle\View\Label;
use Nowo\UiKitBundle\View\Link;
use Psr\Log\LoggerInterface;
use SensitiveParameter;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\Routing\Exception\RouteNotFoundException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;

/**
 * The public join pages (contract section 11.1):
 *
 * - `GET /j/{token}`: resolves the token without writing anything, moves its hash into the session and answers 303 to
 *   the token-less `/j` (no token in history, `Referer` or later logs); an unknown token gets the neutral 404 page and
 *   no session write;
 * - `GET /j`: the host's preview, then Join (FormKit form, CSRF bound to the link) for a signed-in user, Open for a
 *   member, Sign in / Create account (hidden when registration is not open) for a visitor; 410 for a dead link;
 * - `POST /j/accept`: CSRF first (fail closed 403), a signed-in user (else 302 to the login page back to `/j`), the
 *   session hash (never a token from the form), then 303 to the provider's landing path.
 *
 * Every response carries {@see SecurityHeaders}. GET never mutates, so link-unfurl bots can neither join nor consume.
 * Stateless: the request and the session are read on every call (FrankenPHP worker mode).
 */
final readonly class JoinPageController
{
    /** Template of every page. */
    private const TEMPLATE = '@NowoJoinLinkKitBundle/join.html.twig';

    /**
     * Builds the controller.
     */
    public function __construct(
        private JoinLinkOperations $operations,
        private PendingJoinStore $pending,
        private JoinClientKeyFactoryInterface $clients,
        private JoinLinkGuard $guard,
        private JoinRegistrationAvailabilityInterface $registration,
        private Environment $twig,
        private FormFactoryInterface $forms,
        private UrlGeneratorInterface $router,
        private WebOptions $options,
        private ?TokenStorageInterface $tokens = null,
        private ?TranslatorInterface $translator = null,
        private ?LoggerInterface $logger = null,
    ) {
    }

    /**
     * `GET /j/{token}`.
     */
    public function open(Request $request, #[SensitiveParameter] string $token): Response
    {
        $presented = PresentedToken::fromToken($token);

        try {
            $linkId = $this->operations->locate($presented, $this->clients->fromRequest($request));
        } catch (JoinLinkNotFoundException) {
            return $this->message('not_found', Response::HTTP_NOT_FOUND);
        } catch (JoinRateLimitedException $e) {
            return $this->rateLimited($e);
        }
        if ($presented->hash instanceof TokenHash) {
            $this->pending->put($request, $presented->hash, $linkId);
        }

        return SecurityHeaders::apply(new RedirectResponse($this->router->generate(JoinLinkRouteLoader::SHOW), Response::HTTP_SEE_OTHER));
    }

    /**
     * `GET /j`.
     */
    public function show(Request $request): Response
    {
        $pending = $this->pending->get($request);
        if (!$pending instanceof PendingJoin) {
            return $this->message('no_pending', Response::HTTP_NOT_FOUND);
        }
        $user = $this->user();

        try {
            $view = $this->operations->preview(PresentedToken::fromHash($pending->hash), $user, $this->clients->fromRequest($request));
        } catch (JoinLinkNotFoundException) {
            // @igor-ignore - clears the request's session entry; the store keeps nothing.
            $this->pending->clear($request);

            return $this->message('not_found', Response::HTTP_NOT_FOUND);
        } catch (JoinLinkGoneException $e) {
            return $this->gone($e);
        } catch (JoinRateLimitedException $e) {
            return $this->rateLimited($e);
        }

        return $this->previewPage($view, $user);
    }

    /**
     * `POST /j/accept`.
     */
    public function accept(Request $request): Response
    {
        $pending = $this->pending->get($request);
        if (!$pending instanceof PendingJoin) {
            return $this->message('no_pending', Response::HTTP_NOT_FOUND);
        }
        $form = $this->forms->create(JoinAcceptType::class, null, ['link_id' => $pending->linkId->value]);
        $form->handleRequest($request);
        if (!$form->isSubmitted() || !$form->isValid()) {
            return $this->message('csrf', Response::HTTP_FORBIDDEN);
        }
        $user = $this->user();
        if ($user === null) {
            return $this->toLogin();
        }
        if (!$this->guard->canJoin($user)) {
            return $this->refused(JoinRefusedException::NOT_ELIGIBLE);
        }

        try {
            $result = $this->operations->accept($user, PresentedToken::fromHash($pending->hash), $this->clients->fromRequest($request));
        } catch (JoinRefusedException $e) {
            return $this->refused($e->reason);
        } catch (JoinLinkNotFoundException) {
            // @igor-ignore - clears the request's session entry; the store keeps nothing.
            $this->pending->clear($request);

            return $this->message('not_found', Response::HTTP_NOT_FOUND);
        } catch (JoinLinkGoneException $e) {
            return $this->gone($e);
        } catch (JoinRateLimitedException $e) {
            return $this->rateLimited($e);
        } catch (ConcurrencyConflict $e) {
            return $this->conflict($e);
        }
        // @igor-ignore - clears the request's session entry; the store keeps nothing.
        $this->pending->clear($request);
        $session = $request->getSession();
        if ($session instanceof FlashBagAwareSessionInterface) {
            $key = $result->outcome === AcceptOutcome::Joined ? 'join_link_kit.flash.joined' : 'join_link_kit.flash.already_member';
            // Translated now: a host layout prints flashes as text (without a translator the key is the message).
            $session->getFlashBag()->add('success', $this->translator instanceof TranslatorInterface ? $this->translator->trans($key, [], FormProfile::DOMAIN) : $key);
        }

        return SecurityHeaders::apply(new RedirectResponse($result->landingPath ?? '/', Response::HTTP_SEE_OTHER));
    }

    /**
     * The preview page: Join, Open, or Sign in / Create account.
     */
    private function previewPage(JoinPreviewView $view, ?object $user): Response
    {
        $form   = null;
        $links  = [];
        $error  = null;
        $intro  = $view->preview->subtitle;
        $submit = null;
        if ($view->alreadyMember) {
            $intro = $this->label('page.already_member');
            if ($view->landingPath !== null) {
                $links[] = new Link($this->label('page.open'), $view->landingPath, ['data-testid' => 'join-link-kit-open']);
            }
        } elseif ($user === null) {
            $links = $this->visitorLinks();
            if ($links === []) {
                $error = $this->label('page.sign_in_to_join');
            }
        } elseif (!$this->guard->canJoin($user)) {
            $error = $this->label('refused.' . JoinRefusedException::NOT_ELIGIBLE);
        } else {
            $form = $this->forms->create(JoinAcceptType::class, null, [
                'link_id' => $view->linkId->value,
                'action'  => $this->router->generate(JoinLinkRouteLoader::ACCEPT),
                'method'  => 'POST',
            ])->createView();
            $submit = $this->label('page.join');
        }

        return $this->render(new AuthPage(
            $view->preview->title,
            $form,
            $intro,
            null,
            $error,
            $submit,
            $links,
            FormProfile::DOMAIN,
            $this->options->layout,
            ['data-testid' => 'join-link-kit-preview'],
            true,
            [],
            ['data-testid' => 'join-link-kit-accept-form'],
            $this->label('page.document_title'),
        ), Response::HTTP_OK, $view);
    }

    /**
     * Sign in (always, when a login route exists) and Create account (when registration is open and a route exists),
     * both back to `/j` after sign-in.
     *
     * @return list<Link>
     */
    private function visitorLinks(): array
    {
        $links  = [];
        $login  = $this->signInPath($this->options->loginRoute);
        $signUp = $this->registration->canSelfRegister() ? $this->signInPath($this->options->registerRoute) : null;
        if ($login !== null) {
            $links[] = new Link($this->label('page.sign_in'), $login, ['data-testid' => 'join-link-kit-sign-in']);
        }
        if ($signUp !== null) {
            $links[] = new Link($this->label('page.create_account'), $signUp, ['data-testid' => 'join-link-kit-register']);
        }

        return $links;
    }

    /**
     * 302 to the login page, back to `/j` after sign-in; 401 page without a login route.
     */
    private function toLogin(): Response
    {
        $login = $this->signInPath($this->options->loginRoute);
        if ($login === null) {
            return $this->message('login', Response::HTTP_UNAUTHORIZED);
        }

        return SecurityHeaders::apply(new RedirectResponse($login));
    }

    /**
     * The path of a sign-in / sign-up route back to `/j`; null without a route or when the route does not exist (AuthKit
     * detected but its routes not imported): the button is hidden and a warning logged instead of a 500.
     */
    private function signInPath(?string $route): ?string
    {
        if ($route === null) {
            return null;
        }

        try {
            return $this->router->generate($route, ['_target_path' => $this->router->generate(JoinLinkRouteLoader::SHOW)]);
        } catch (RouteNotFoundException) {
            $this->logger?->warning('Join page: the sign-in / sign-up route "{route}" does not exist; set nowo_join_link_kit.web.login_route / register_route or import the routes.', ['route' => $route]);

            return null;
        }
    }

    /**
     * 410 with the reason (Q-JL-5).
     */
    private function gone(JoinLinkGoneException $e): Response
    {
        return $this->render(new AuthPage(
            $this->label('page.gone.title'),
            intro: $this->label('page.gone.' . $e->reason()),
            bundle: FormProfile::DOMAIN,
            layout: $this->options->layout,
            attributes: ['data-testid' => 'join-link-kit-gone', 'data-reason' => $e->reason()],
            documentTitle: $this->label('page.document_title'),
        ), Response::HTTP_GONE);
    }

    /**
     * 403 with the translated refusal reason (`join_link_kit.refused.<reason>`).
     */
    private function refused(string $reason): Response
    {
        return $this->render(new AuthPage(
            $this->label('page.refused.title'),
            intro: $this->label('refused.' . $reason),
            bundle: FormProfile::DOMAIN,
            layout: $this->options->layout,
            attributes: ['data-testid' => 'join-link-kit-refused', 'data-reason' => $reason],
            documentTitle: $this->label('page.document_title'),
        ), Response::HTTP_FORBIDDEN);
    }

    /**
     * 429 + `Retry-After`.
     */
    private function rateLimited(JoinRateLimitedException $e): Response
    {
        $response = $this->message('rate_limited', Response::HTTP_TOO_MANY_REQUESTS);
        $response->headers->set('Retry-After', (string) $e->retryAfter);

        return $response;
    }

    /**
     * 409 (or the configured 503) + `X-Conflict-Code`; `Retry-After` only when nothing was committed (REQ-RUNTIME-003
     * rule 6).
     */
    private function conflict(ConcurrencyConflict $e): Response
    {
        $code     = $e->committed ? ConflictCode::Committed : ConflictCode::RetrySafe;
        $response = $this->message($e->committed ? 'conflict_committed' : 'conflict', $this->options->conflictStatus);
        $response->headers->set('X-Conflict-Code', $code->value);
        if ($code->retrySafe()) {
            $response->headers->set('Retry-After', (string) max(1, $e->retryAfterSeconds() ?? 1));
        }

        return $response;
    }

    /**
     * A message page (`join_link_kit.page.<key>.title` / `.intro`).
     */
    private function message(string $key, int $status): Response
    {
        return $this->render(new AuthPage(
            $this->label('page.' . $key . '.title'),
            intro: $this->label('page.' . $key . '.intro'),
            bundle: FormProfile::DOMAIN,
            layout: $this->options->layout,
            attributes: ['data-testid' => 'join-link-kit-message', 'data-message' => $key],
            documentTitle: $this->label('page.document_title'),
        ), $status);
    }

    /**
     * Renders the page with the security headers.
     */
    private function render(AuthPage $page, int $status, ?JoinPreviewView $view = null): Response
    {
        return SecurityHeaders::apply(new Response($this->twig->render(self::TEMPLATE, ['page' => $page, 'view' => $view]), $status));
    }

    /**
     * A label in the bundle domain.
     */
    private function label(string $key): Label
    {
        return new Label('join_link_kit.' . $key, FormProfile::DOMAIN);
    }

    /**
     * The security user of the request, if any.
     */
    private function user(): ?object
    {
        return $this->tokens?->getToken()?->getUser();
    }
}
