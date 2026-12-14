# Templates and pages

## Table of contents

- [Pages](#pages)
- [Wrapping the pages in your layout](#wrapping-the-pages-in-your-layout)
- [Template and data blocks](#template-and-data-blocks)
- [Forms](#forms)
- [Translations](#translations)
- [Theme](#theme)
- [Overriding the template](#overriding-the-template)

## Pages

The public join pages (`web.enabled`, on by default) are three routes under `web.path_prefix` (default `/j`):

| Route | Path | Page | UiKit scaffold |
| --- | --- | --- | --- |
| `nowo_join_link_kit_open` | `GET /j/{token}` | No page: `303` to `/j` (or the neutral 404 page) | `page/auth` |
| `nowo_join_link_kit_show` | `GET /j` | The preview (title, start date in the resource's time zone, host extras, link expiry) with Join, Open, or Sign in / Create account; the 410 page for a dead link; the 404 page without a session entry | `page/auth` |
| `nowo_join_link_kit_accept` | `POST /j/accept` | No page on success (`303` to the landing path); the 403 page for a bad CSRF token or a refusal, the 429, 409 / 503 and 404 pages | `page/auth` |

Every page is the same Twig template rendering one UiKit `AuthPage`. Message pages carry `data-testid="join-link-kit-message"`
and `data-message` (`not_found`, `no_pending`, `csrf`, `login`, `rate_limited`, `conflict`, `conflict_committed`); the
410 page carries `data-testid="join-link-kit-gone"` and `data-reason` (`expired`, `revoked`, `used_up`); the 403 page
`data-testid="join-link-kit-refused"` and `data-reason`. The preview has `join-link-kit-preview`, the form
`join-link-kit-accept-form`, the buttons `join-link-kit-sign-in`, `join-link-kit-register` and `join-link-kit-open`.

## Wrapping the pages in your layout

The template extends UiKit's `@NowoUiKitBundle/page/auth.html.twig`, which uses UiKit's guest layout. Set `web.layout` to
your own layout (a template that renders UiKit's canonical blocks) and the pages sit in your shell with no template
override.

## Template and data blocks

Namespace `@NowoJoinLinkKitBundle` (REQ-TWIG-002), file in `src/Resources/views/`:

| Template | Extends | Block filled | Variables |
| --- | --- | --- | --- |
| `join.html.twig` | `@NowoUiKitBundle/page/auth.html.twig` | `nowo_ui_auth_body`: the preview details above the scaffold's own body | `page` (the UiKit `AuthPage`: title, intro, error, form, links), `view` (`JoinPreviewView` on the preview page, null on message pages) |

`view.preview` is the host's `JoinPreview`: `title`, `startsAt`, `timezone`, `subtitle`, `imagePath`, `extra`,
`startsAtDateOnly`; `view.expiresAt` is the link's expiry. Dates go through the filter
`|nowo_join_link_date(timezone, date_only = false)`: in the preview's `timezone` (else the date's own zone), localized in
the request locale with ext-intl (`IntlDateFormatter` medium date, plus the short time unless `date_only`), `Y-m-d` /
`Y-m-d H:i` without ext-intl or for a locale ICU refuses. A date-only start (`startsAtDateOnly`) is a calendar day: its
`Y-m-d` as given, never converted into `timezone`, shown without time or zone, `<time datetime="Y-m-d">`; a dated start
keeps the zone in brackets. Every field is rendered escaped; extra keys go through `|trans` in the default
translation domain (the host's `messages` catalogue holds them). The template emits no OpenGraph tags and no inline
script or style; markup uses UiKit theme classes and `data-testid` hooks.

The page contract (REQ-UI-003) is checked by `tests/Integration/Contract/PageContractTest.php` on UiKit's
`PageContractTestCase`, for the preview with the Join form, the visitor and member previews, a date-only start and every message page
(gone, refused, not found, rate limited, conflict), with strict missing-translation checks; the only accepted missing
id is the fixture's preview extra key, which is host data.

## Forms

The Join button is the FormKit form `JoinAcceptType` (CSRF only, token id `nowo_join_link_kit_accept/<linkId>`), rendered
with the FormKit profile `join_link_kit`. The bundle prepends the profile (alias `join_link_kit`, translation domain
`NowoJoinLinkKitBundle`) unless your configuration declares one with that name. A host that does not enable form CSRF
protection cannot compile the container with the pages on.

## Translations

Translation domain `NowoJoinLinkKitBundle`, 10 locales (`en`, `es`, `it`, `fr`, `pt`, `de`, `nl`, `ca`, `eu`, `gl`).
Page texts are `join_link_kit.page.*`, host refusal reasons `join_link_kit.refused.<reason>`, flashes
`join_link_kit.flash.*`. See [CONFIGURATION.md](CONFIGURATION.md#translations) to override messages.

## Theme

Pages carry `bundle: NowoJoinLinkKitBundle`, so `nowo_ui_kit.theme.bundles.NowoJoinLinkKitBundle` applies per-bundle
exceptions. The Twig namespace `NowoJoinLinkKitBundle` is registered with the host's `templates/bundles/NowoJoinLinkKitBundle/`
first, then the bundle copy.

## Overriding the template

Put `join.html.twig` in `templates/bundles/NowoJoinLinkKitBundle/`; it wins over the bundle's file. The directory must
exist when the container is built (the bundle registers it as the first Twig path for the namespace), so clear the cache
after creating it. Start from a copy of the bundle's template and keep the `nowo_ui_auth_body` block, the `view` guard
and the escaped output of the preview fields. Prefer `web.layout` over a full copy when you only need your shell.

The host banner on your own pages uses the Twig function `nowo_join_link_pending_path()`
([USAGE.md](USAGE.md#host-banner)).
