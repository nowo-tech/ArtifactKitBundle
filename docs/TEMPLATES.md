# Templates and pages

## Table of contents

- [Pages](#pages)
- [What is not a template](#what-is-not-a-template)
- [Templates and blocks](#templates-and-blocks)
- [Test hooks](#test-hooks)
- [Forms](#forms)
- [Assets](#assets)
- [Translations](#translations)
- [Theme and layout](#theme-and-layout)
- [Overriding a template](#overriding-a-template)

## Pages

| Page | Route | Template | UiKit scaffold |
| --- | --- | --- | --- |
| Scope list | `nowo_artifact_kit_list` | `list.html.twig` | `@NowoUiKitBundle/page/list.html.twig` |
| Trash | `nowo_artifact_kit_trash` | `trash.html.twig` | `page/list` |
| Administrators' list | `nowo_artifact_kit_admin` | `admin.html.twig` | `page/list` |
| Publish (new and version) | `nowo_artifact_kit_publish_new`, `nowo_artifact_kit_publish_version` | `publish.html.twig` | `page/form` |
| Rename | `nowo_artifact_kit_rename` | `rename.html.twig` | `page/form` |
| Viewer | `nowo_artifact_kit_view` | `view.html.twig` (+ `_versions.html.twig`) | The host's admin layout (`nowo_ui_layout.admin`) |
| Own window | `nowo_artifact_kit_view` with `?window=1` | `window.html.twig` | `@NowoUiKitBundle/layout/document.html.twig` (no navigation, no field) |

The content route and its error answers are not Twig pages: they are fixed HTML built in PHP
(`Infrastructure/Symfony/Http/FixedPages.php`), without scripts, in the language of `Accept-Language`.

## What is not a template

The frame, the bar and the fixed warning are rendered by the Twig function `nowo_artifact_kit_frame(frame)`
(`ArtifactFrameExtension`, PHP), so a host template cannot change the `sandbox`, `allow`, `referrerpolicy`, `inert` or
the warning (contract 4.4). The version shown, its author and date, "Enter the content", "Open the content in its own
window", "Does it not load?" and the service-worker hint are part of it. Override the pages around it, never this output.

## Templates and blocks

Namespace `@NowoArtifactKitBundle` (REQ-TWIG-002), files in `src/Resources/views/`:

| Template | Blocks filled | Variables |
| --- | --- | --- |
| `list.html.twig` | `nowo_ui_head`, `nowo_ui_list_row` | `page` (UiKit list page) |
| `trash.html.twig` | `nowo_ui_list_row` | `page` |
| `admin.html.twig` | `nowo_ui_list_row` | `page` |
| `publish.html.twig` | `nowo_ui_head`, `nowo_ui_form_body` | `page` (UiKit form page), `conflict` (the choices on a 409, else null), `max_bytes` |
| `rename.html.twig` | — | `page` |
| `view.html.twig` | `nowo_ui_document_title`, `nowo_ui_head`, `nowo_ui_page_header`, `nowo_ui_content` | `frame` (`FrameView`), `view` (`ArtifactView`), `page` (header, versions), `scope` |
| `window.html.twig` | `nowo_ui_document_title`, `nowo_ui_head`, `nowo_ui_body` | `frame`, `view`, `page`, `scope` |
| `_versions.html.twig` | — | `versions` (number, author, date, download and restore actions) |
| `_assets.html.twig` | — | The kit's style and script, included in `nowo_ui_head` before the other scripts |

The viewer sets `<meta name="turbo-visit-control" content="reload">` and `<meta name="referrer" content="no-referrer">`
and wraps its content in `data-turbo="false"`. It has no text field.

## Test hooks

`data-testid` values (REQ-UI-003): `artifact-kit-frame-region`, `artifact-kit-bar`, `artifact-kit-warning`,
`artifact-kit-fields`, `artifact-kit-enter`, `artifact-kit-iframe`, `artifact-kit-cannot-show`,
`artifact-kit-service-worker`, `artifact-kit-versions-panel`, `artifact-kit-versions`, `artifact-kit-row-title`,
`artifact-kit-row-state`, `artifact-kit-conflict`, `artifact-kit-conflict-choices`, `artifact-kit-publish-rules`. The
frame region carries `data-mode`: `src` (the frame has its address), `data` (the script sets it on its own path, when
`require_fetch_metadata` is off) or `none` (no frame).

## Forms

Publish (`PublishType`: title, file, base version) and rename (`RenameType`: title, the title that was read) are FormKit
forms rendered with the profile `artifact_kit`, which the bundle prepends (translation domain `NowoArtifactKitBundle`)
unless your configuration declares one with that name. Both need CSRF (`framework.csrf_protection`). The POST actions
(restore, trash, restore from the trash, purge, block, unblock) are plain forms with a CSRF token bound to the action and
the artifact.

## Assets

`src/Resources/public/` (asset package `nowo_artifact_kit`, base `/bundles/nowoartifactkit`, `assets:install`):
`css/artifact-kit.css` and `js/artifact-kit.js`, built from `src/Resources/assets/` (TypeScript and CSS). Do not defer
or move the script: it must run before any other script of the page to stop messages from the frame. Console output:
[USAGE.md](USAGE.md#browser-console).

## Translations

Translation domain `NowoArtifactKitBundle`, 10 locales (`en`, `es`, `de`, `fr`, `it`, `pt`, `nl`, `ca`, `eu`, `gl`).
Keys are `artifact_kit.*` (`admin`, `bar`, `column`, `content`, `flash`, `form`, `frame`, `kind`, `list`, `person`,
`publish`, `refused`, `rename`, `state`, `trash`, `view`, `warning`). The three warning texts are
`artifact_kit.warning.*`; in 8 locales they are English on purpose until a person reviews the translation ([OPEN-POINTS.md](OPEN-POINTS.md)). Override
a message in your `translations/NowoArtifactKitBundle.<locale>.yaml`; keep the warning's meaning (contract 6.1).

## Theme and layout

Pages carry `bundle: NowoArtifactKitBundle`, so `nowo_ui_kit.theme.bundles.NowoArtifactKitBundle` applies per-bundle
exceptions. The list, trash, administrators' and form pages use UiKit's page scaffolds inside your UiKit layout; the
viewer extends your admin layout (`nowo_ui_layout.admin`). Keep text fields (a search box, a chat box) out of the layout
around the viewer, or the frame stays locked ([USAGE.md](USAGE.md#browser-console)).

## Overriding a template

Put the file in `templates/bundles/NowoArtifactKitBundle/`; it wins over the bundle's file. The directory must exist
when the container is built (the bundle registers it as the first Twig path for the namespace), so clear the cache
after creating it. In `view.html.twig` and `window.html.twig` keep `{{ nowo_artifact_kit_frame(frame) }}`, the include
of `_assets.html.twig` in the head, the Turbo and referrer metas, and add no text field. The viewer's second policy and
`Cache-Control` are added by a listener, not by the template; the kit puts its policy back when a later listener removed it.

`_assets.html.twig` must come **before** `{{ parent() }}` in the `nowo_ui_head` block: the kit's script has to register its
`message` listener first. A script that your layout prints before that block still runs earlier and sees the frame's
messages; move it after the block or load it with `defer`.
