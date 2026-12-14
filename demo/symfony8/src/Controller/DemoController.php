<?php

declare(strict_types=1);

namespace App\Controller;

use App\Form\LinkActionType;
use App\Form\LoginType;
use App\Join\Boards;
use LogicException;
use Nowo\JoinLinkKitBundle\Application\JoinLinkOperations;
use Nowo\JoinLinkKitBundle\Domain\Exception\JoinLinkKitException;
use Nowo\JoinLinkKitBundle\Domain\Link\IssueRequest;
use Nowo\JoinLinkKitBundle\Domain\Link\JoinLinkStatus;
use Nowo\JoinLinkKitBundle\Domain\Model\JoinLinkId;
use Nowo\JoinLinkKitBundle\Domain\Model\LinkLabel;
use Nowo\JoinLinkKitBundle\Domain\Model\ResourceRef;
use Nowo\UiKitBundle\View\AuthPage;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\EventListener\AbstractSessionListener;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;

use function is_string;
use function preg_match;

/**
 * Demo pages: the boards, one board page (members; for the owner: create, rotate and revoke join links through
 * {@see JoinLinkOperations}) and the form login. The join pages themselves (/j) are the bundle's.
 */
final class DemoController extends AbstractController
{
    public function __construct(private readonly Boards $boards, private readonly JoinLinkOperations $links)
    {
    }

    #[Route('/', name: 'demo_home', methods: ['GET'])]
    public function home(Request $request): Response
    {
        $user   = $this->getUser();
        $boards = [];
        foreach ($this->boards->all() as $board) {
            $boards[] = $board + ['member' => $user instanceof UserInterface && $this->boards->isMember($board['id'], $user->getUserIdentifier())];
        }

        return $this->render('demo/home.html.twig', [
            'boards' => $boards,
            'worker' => $request->server->has('FRANKENPHP_WORKER'),
        ]);
    }

    #[Route('/boards/{id}', name: 'demo_board', requirements: ['id' => '[a-z0-9-]{1,32}'], methods: ['GET'])]
    public function board(string $id): Response
    {
        return $this->boardPage($id, null);
    }

    /**
     * The board page; after an issue or a rotate it carries the new link once, in the POST response itself (no-store:
     * never in the session, a cache or the history).
     */
    private function boardPage(string $id, ?string $newUrl): Response
    {
        $user  = $this->user();
        $board = $this->boards->find($id) ?? throw new NotFoundHttpException();
        if (!$this->boards->isMember($id, $user->getUserIdentifier())) {
            throw new NotFoundHttpException();
        }
        $owner   = $board['owner'] === $user->getUserIdentifier();
        $links   = $owner ? $this->links->list($user, ResourceRef::of('board', $id), JoinLinkStatus::Active)->items : [];
        $actions = [];
        foreach ($links as $link) {
            foreach (['rotate', 'revoke'] as $action) {
                $actions[$link->id->value][$action] = $this->actionForm($id, $link->id->value, $action)->createView();
            }
        }

        $response = $this->render('demo/board.html.twig', [
            'board'   => $board,
            'members' => $this->boards->members($id),
            'owner'   => $owner,
            'links'   => $links,
            'issue'   => $owner ? $this->issueForm($id)->createView() : null,
            'actions' => $actions,
            'new_url' => $newUrl,
        ]);
        if ($newUrl !== null) {
            $response->headers->set(AbstractSessionListener::NO_AUTO_CACHE_CONTROL_HEADER, 'true');
            $response->headers->set('Cache-Control', 'no-store, private');
            $response->headers->set('Referrer-Policy', 'no-referrer');
        }

        return $response;
    }

    #[Route('/boards/{id}/links', name: 'demo_board_issue', requirements: ['id' => '[a-z0-9-]{1,32}'], methods: ['POST'])]
    public function issue(Request $request, string $id): Response
    {
        $user = $this->user();
        $this->submitted($this->issueForm($id), $request);
        try {
            $issued = $this->links->issue($user, new IssueRequest(ResourceRef::of('board', $id), label: new LinkLabel('Group chat')));

            // Shown once, in this response (the bundle stores only a hash of the token).
            return $this->boardPage($id, (string) $issued->url);
        } catch (JoinLinkKitException $e) {
            $this->addFlash('error', 'The link was not created (' . $e->errorCode() . ').');
        }

        return $this->redirectToRoute('demo_board', ['id' => $id], Response::HTTP_SEE_OTHER);
    }

    #[Route('/boards/{id}/links/{link}/{action}', name: 'demo_board_link', requirements: ['id' => '[a-z0-9-]{1,32}', 'link' => '[0-9a-f-]{36}', 'action' => 'rotate|revoke'], methods: ['POST'])]
    public function link(Request $request, string $id, string $link, string $action): Response
    {
        $user = $this->user();
        $this->submitted($this->actionForm($id, $link, $action), $request);
        $resource = ResourceRef::of('board', $id);
        try {
            if ($action === 'rotate') {
                return $this->boardPage($id, (string) $this->links->rotate($user, new JoinLinkId($link), $resource)->url);
            }
            $this->links->revoke($user, new JoinLinkId($link), $resource);
            $this->addFlash('success', 'The link was revoked.');
        } catch (JoinLinkKitException $e) {
            $this->addFlash('error', 'Not done (' . $e->errorCode() . ').');
        }

        return $this->redirectToRoute('demo_board', ['id' => $id], Response::HTTP_SEE_OTHER);
    }

    #[Route('/login', name: 'demo_login', methods: ['GET', 'POST'])]
    public function login(Request $request, AuthenticationUtils $auth): Response
    {
        // Back to the join page after signing in (the bundle links here with ?_target_path=/j); same-origin paths only.
        $target = $request->query->get('_target_path');
        $form   = $this->createForm(LoginType::class, null, [
            'action'        => $this->generateUrl('demo_login'),
            'last_username' => $auth->getLastUsername(),
            'target_path'   => is_string($target) && preg_match('#\A/(?![/\\\\])[^\\s]*\z#', $target) === 1 ? $target : $this->generateUrl('demo_home'),
        ]);
        $error = $auth->getLastAuthenticationError();

        return $this->render('@NowoUiKit/page/auth.html.twig', ['page' => new AuthPage(
            'Sign in',
            $form->createView(),
            'Demo users: alice (owns Saturday ride), bob (owns Sunday ride) and carol. Run "make users" for the password.',
            'Join Link Kit demo',
            $error !== null ? 'The username or password is incorrect.' : null,
            'Sign in',
            formAttributes: ['data-turbo' => 'false', 'data-testid' => 'login-form'],
            documentTitle: 'Sign in',
        )], new Response(status: $error !== null ? 401 : 200));
    }

    #[Route('/logout', name: 'demo_logout', methods: ['GET'])]
    public function logout(): never
    {
        throw new LogicException('Handled by the firewall.');
    }

    private function user(): UserInterface
    {
        $user = $this->getUser();
        if (!$user instanceof UserInterface) {
            throw $this->createAccessDeniedException();
        }

        return $user;
    }

    /**
     * @return FormInterface<mixed>
     */
    private function issueForm(string $board): FormInterface
    {
        return $this->container->get('form.factory')->createNamed('demo_issue', LinkActionType::class, null, [
            'action'        => $this->generateUrl('demo_board_issue', ['id' => $board]),
            'csrf_token_id' => 'demo_issue_' . $board,
            'button'        => 'Create a join link (7 days)',
            'button_class'  => 'nowo-ui-btn nowo-ui-btn--primary',
            'testid'        => 'demo-issue',
        ]);
    }

    /**
     * @return FormInterface<mixed>
     */
    private function actionForm(string $board, string $link, string $action): FormInterface
    {
        return $this->container->get('form.factory')->createNamed('demo_' . $action, LinkActionType::class, null, [
            'action'        => $this->generateUrl('demo_board_link', ['id' => $board, 'link' => $link, 'action' => $action]),
            'csrf_token_id' => 'demo_link_' . $action . '_' . $link,
            'button'        => $action === 'rotate' ? 'Rotate' : 'Revoke',
            'button_class'  => 'nowo-ui-btn nowo-ui-btn--sm ' . ($action === 'rotate' ? 'nowo-ui-btn--outline' : 'nowo-ui-btn--danger'),
            'testid'        => 'demo-' . $action,
        ]);
    }

    /**
     * Fails closed (403) unless the form was posted with a valid CSRF token.
     *
     * @param FormInterface<mixed> $form
     */
    private function submitted(FormInterface $form, Request $request): void
    {
        $form->handleRequest($request);
        if (!$form->isSubmitted() || !$form->isValid()) {
            throw $this->createAccessDeniedException();
        }
    }
}
