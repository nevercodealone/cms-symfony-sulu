## Context

Checked on 2026-12-22 through the Sulu MCP, on live pages and against the repository:

- `excerpt-image` has one field, `headline`. It is filled on some pages but not rendered, so it must not trigger the hero.
- Old blocks still store orphaned data, for example outdated text in `items` on the KI Tools glossary. New fields need new names.
- The first `headline-paragraphs` block renders the H1 today (`isFirstHeadline` mechanism in `templates/includes/tailwind/blocks.html.twig`).
- `content-full` (1080 px) is shown about 1216 px wide, so the fallback needs a wider format.
- Repository facts verified on 2026-12-22: no stored block data uses any `hero*` name (0 hits in `phpcr_nodes` of the live clone); every MCP tool named in this change exists in `sulu/mcp-bundle` 1.0.1; Material Symbols Outlined is self-hosted and subsetted by `bin/subset-material-symbols.sh`; the site text font is the Tailwind default stack (the self-hosted Inter `@font-face` is never applied).

File paths:

- Block XML: `config/templates/includes/tailwind/blocks/excerpt-image.xml` (included via `config/templates/includes/tailwind/blocks.xml`, used by `config/templates/pages/tailwind.xml`)
- Twig: `templates/includes/tailwind/blocks/excerpt-image.html.twig`
- Snippet templates: `config/templates/snippets/`
- Image formats: `config/image-formats.xml`
- Tailwind config: `tailwind.config.js`, icon font CSS: `assets/website/styles/app.css`

## Goals / Non-Goals

**Goals:** safe fallback, trust content maintained once, complete maintenance through the MCP.

**Non-Goals:** markup and styling (Stitch), partial hero variants.

## Decisions

### D1 Fields of `excerpt-image`

| Field | Type | Limit |
|---|---|---|
| `headline` | text_line | unchanged, legacy |
| `heroHeadline` | text_line | 60 characters |
| `heroTrust` | snippet_selection, type `hero_trust` | exactly 3 |
| `heroUse` | text_line | 70 characters |
| `heroWhy` | single_snippet_selection, type `hero_why` | 1 |
| `heroPrimaryText` | text_line | 24 characters |
| `heroPrimaryPage` | single_page_selection | 1 |
| `heroSecondaryText` | text_line | 24 characters |
| `heroSecondaryPage` | single_page_selection | 1 |

New fields are optional in the XML, because required fields would block saving of existing pages. Character limits are editor guidance.

### D2 One completeness check
The backend decides once and passes a single flag (`heroActive`) plus the resolved data to the template. The Stitch markup only switches on this flag and contains no rules of its own. Implementation note: the website view hands the excerpt image to the resolver as a media object (not iterable, `json_encode` → `{}`), so the completeness check must accept an object for the image.

### D3 Snippet types
- `hero_trust`: `title`, `label` (max 20 characters), `icon` (single_select), `proof` (text_line, internal, never rendered)
- `hero_why`: `title`, `text` (max 70 characters)

The `icon` values are **Material Symbols names** (closed set, following the `workshop_facts` snippet pattern, rendered directly into the `.material-symbols-outlined` span). Adding an icon later means a new select value plus a new entry in `bin/subset-material-symbols.sh` and a re-run.

Initial trust points, created as drafts and approved by Roland:

| Label | Icon |
|---|---|
| Cypress Ambassador | `handshake` |
| Keynote Speaker | `record_voice_over` |
| Top Talk 2015 | `emoji_events` |
| CI/CD Experten | `published_with_changes` |
| Open Source Devs | `code` |
| Cypress Plugin | `extension` |
| AI Engineer | `psychology` |
| KI Agenten | `smart_toy` |
| KI Quality Gates | `fact_check` |
| KI Workshops | `co_present` |
| 20+ Jahre | `verified` |
| Echte Profis | `terminal` |
| Conversis Enterprise | `corporate_fare` |
| Hosting in Deutschland | `shield_lock` |
| Monitoring, Security | `monitoring` |
| Skalierbare Hardware | `memory` |

Confirm the last three with Conversis before publishing.

### D4 Headings
With an active hero, `heroHeadline` is the H1 and the first text block headline becomes an H2 — wherever the hero sits in the block list, so the page keeps exactly one H1. In the fallback nothing changes.

Extension (2026-12-22, headline counting): every headline-bearing tailwind block reads the existing `isFirstHeadline` flag of `blocks.html.twig` — with an active hero all of them render H2 (list, kudos, joboffer, listwithimages, pricing, overview-table, heroslider, hero-startpage, hero-default unconditionally; hero and image-with-flags in addition to their `loopIndex == 1` check). The blocks read the flag but do not consume it: pages without a hero keep their previous markup, with one exception — a special block that follows a text block now counts up to H2 the way text blocks always did (php-update and php-refactoring lose their second H1). Pages whose special block sits before any text block (nca-ai-cms) stay unchanged by decision.

### D5 Label prefixes are rendered
`heroUse` and `heroWhy` store the bare sentence. The "Einsatz:" and "Warum wir:" labels are rendered by the template, so every page shows them consistently and the mockup texts fit the limits (69 and 63 characters).

### D6 Design tokens
The Stitch token set (colors `light-*`/`dark-*`, spacing, fontSize, borderRadius, transitions) is ported verbatim into `tailwind.config.js`; Tailwind emits nothing for unused tokens. Adaptations: `text-balance` becomes `[text-wrap:balance]` (repo Tailwind is 3.3.1), hero lists carry explicit classes against the repo `ul` base styles, the mockup's CDN and inline `<style>` are dropped in favor of the existing `.material-symbols-outlined` class in `app.css`.

### D7 Fonts
Red Hat Text (600/700) and Instrument Sans (400/600) are self-hosted (latin + latin-ext subsets) in `assets/website/fonts/` and scoped to the hero via the `font-*` classes. No googleapis requests (repo rule).

### D8 One merged responsive template
The two Stitch files become one mobile-first Twig include. Final proportions (revised 2026-12-22 after visual review): band `w-full max-w-[1216px] mx-auto px-4 py-4 lg:px-8 lg:py-6 lg:rounded-[12px] lg:border` (outline color; mobile keeps `border-y`); grid `grid-cols-1 gap-4 lg:grid-cols-[minmax(0,1fr)_29rem] lg:gap-10 lg:items-center` (no `items-start` — the text column and its children fill the column); text column `min-w-0 w-full`; image wrapper `w-full aspect-[2/1] lg:aspect-[4/3] overflow-hidden rounded-2xl` (464×348 at lg), img `h-full w-full object-cover`; headline `text-2xl min-[360px]:text-[1.75rem] sm:text-4xl lg:text-5xl font-bold leading-tight [text-wrap:balance]`; trust chips `text-xs lg:text-sm whitespace-nowrap`; info lines `text-sm leading-6 lg:text-base`; CTAs stacked below sm (`flex flex-col gap-2 sm:flex-row sm:gap-3`), buttons `w-full sm:flex-1 min-h-12 px-4 text-base no-underline`. The blocks wrapper section renders with `lg:pt-0 lg:pb-0` for hero blocks. Verified at 320/360/390/768/1280/1440: no horizontal scroll, symmetric spacing, 2 headline lines at 390, 2 chips per row at 390, hero 398px tall with exactly 40px gap between info box and image at 1280/1440.

### D9 Icon subset
`bin/subset-material-symbols.sh` gains the missing icons (`verified`, `shield_lock`, `layers` and the trust symbols not yet present), is re-run, and `npm run build` regenerates the hashed artifacts.

## Risks / Trade-offs

- An unpublished trust snippet or button page switches the hero off on every page using it. Check usage before unpublishing.
- Existing header images lose about 13.6 percent on each side in 4:3. Review the image when a page moves to the hero.
- An icon name missing from the subset renders as ligature text. The subset script's ligature check fails loudly at build time.

## Migration Plan

Implemented without commits first: all changes stay in the working tree, nothing is pushed or deployed. The rehearsal runs on the local ddev clone: the snippets are created as drafts through the MCP, and one local glossary page (`glossare/nca-glossar-ki-in-cms-2026/sulu-cms-ai-features-php-entwickler-2026`) is completed through the MCP with the mockup copy and approved via a preview link. The live rollout (deploy with empty hero fields, then complete one page) starts only when Roland says go. Rollback for a page: empty `heroHeadline`.
