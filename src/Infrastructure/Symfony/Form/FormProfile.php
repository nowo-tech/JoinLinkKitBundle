<?php

declare(strict_types=1);

namespace Nowo\JoinLinkKitBundle\Infrastructure\Symfony\Form;

/**
 * FormKit profile of the bundle's forms (REQ-TWIG-005 rule 11, REQ-DEMO-015), prepended by the bundle when the host
 * does not declare it (labels in the `NowoJoinLinkKitBundle` domain).
 */
final class FormProfile
{
    /** The profile name. */
    public const NAME = 'join_link_kit';

    /** CSRF token id prefix of the Join form (`nowo_join_link_kit_accept/<linkId>`). */
    public const CSRF_ACCEPT = 'nowo_join_link_kit_accept/';

    /** Translation domain of the labels. */
    public const DOMAIN = 'NowoJoinLinkKitBundle';
}
