<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Infrastructure\Symfony\Web;

/**
 * Options of the join pages (`web.*`, `transaction.conflict_status`).
 */
final readonly class WebOptions
{
    /**
     * @param string|null $layout Twig layout (null: UiKit's guest layout)
     * @param string|null $loginRoute sign-in route (null: no Sign in button; POST without a user answers 401)
     * @param string|null $registerRoute sign-up route (null: no Create account button)
     * @param int $conflictStatus 409 or 503
     */
    public function __construct(
        public ?string $layout = null,
        public ?string $loginRoute = null,
        public ?string $registerRoute = null,
        public int $conflictStatus = 409,
    ) {
    }
}
