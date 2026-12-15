# Structured data (JSON-LD schema graph)

Implementation of the OpenSpec change `add-connected-schema-graph`:
every page renders exactly one `<script type="application/ld+json">` with
one flat `@graph` at the end of `<body>`. This file documents the discovery
results (tasks 1.1 - 1.6) and the verification evidence (task 5.3 and the
post-deploy checklist 5.5 - 5.8) so it can be referenced from the merge
request.

## Architecture

```
base layout (end of <body>) ──► SchemaGraphPageProvider ◄── faq block template
                                        │    registers        (schema_register_faq)
                                        ▼
                          SchemaGraphBuilder (request scoped collector,
                          dedup/merge by @id, App\StructuredData\*)
                                        │
                                        ▼
  <script type="application/ld+json">{"@context":"https://schema.org","@graph":[...]}</script>
```

- `src/StructuredData/SchemaGraphBuilder.php` - request scoped collector
  (`add`/`merge`/`ref`/`has`, `@type` merge into an array, `</` escaping).
- `src/StructuredData/SchemaGraphPageProvider.php` - registers the nodes:
  site wide entities (Organization, WebSite, Person Roland Golla), WebPage
  hub, BreadcrumbList, page type entities. Entity data from
  `config/nca_schema.yaml` (the same source as the Impressum).
- `src/Twig/SchemaGraphTwigExtension.php` - `schema_graph()` (printed by
  `templates/partial/schema-graph.html.twig` in every base layout at the end
  of `<body>`), `schema_register_faq()` (faq block template),
  `schema_register_course()` (training-detail template).
- `src/Command/ValidateSchemaCommand.php` - CI validation against the
  preview stage: structure checks (one script, expected types per page type,
  no dangling references, no data islands) plus validator.schema.org.
- Error pages and custom routes (no Sulu content uuid) render no script.

## Task 1.1 - where JSON-LD was printed / template mapping

Before the change exactly one place printed JSON-LD:
`templates/partial/schema-graph.html.twig` (in `<head>` via
`partial/header.html.twig`), fed by the old `nca_schema_graph()` Twig
function. The legacy FAQPage and BreadcrumbList scripts had already been
removed in the 2026-12-01 commits.

Page templates and the design section that applies:

| Template | Pages | Section |
|---|---|---|
| `tailwind` (via `base-tailwind`) | `/{loc}` homepage | 3.11 |
| `tailwind` | `/{loc}/ueber-uns/nca-team/{slug}` profile pages | 3.10 |
| `tailwind` | `/{loc}/glossare`, `/{loc}/glossare/{glossary}` overviews | 3.7 |
| `tailwind` | `/{loc}/glossare/{glossary}/{term}` term pages | 3.7 |
| `tailwind` | `/{loc}/php-consulting`, `/{loc}/vibe-coding/vibe-coding-consulting` | 3.8 |
| `training-detail` (via `base-tailwind`) | `/{loc}/php-training/*`, `/{loc}/vibe-coding-training/*` | 3.9 (Course is registered by the template) |
| everything else (`default`, edugate, die-websprinter, conference, chat) | all other pages | 3.12 |

Page type dispatch is path based (`SchemaGraphPageProvider::resolvePageType`),
because glossary, consulting, profile and home pages all share the generic
`tailwind` template. Training pages register the Course node from
`templates/pages/training-detail.html.twig`.

## Task 1.2 - baselines

`tests/fixtures/structured-data/baseline/` holds the live JSON-LD of
2026-12-03 (one script per page, partial graphs): `home`, `glossary-term`,
`glossary-overview`, `consulting`, `profile-roland`, `training`, `faq`.

## Task 1.3 - canonical URL resolution

Live `<link rel="canonical">`: `https://nevercodealone.de` + path,
locale prefix `/de`, **no trailing slash** (homepage canonical is
`https://nevercodealone.de/de`). The provider resolves
`{canonical}` the same way (`CANONICAL_BASE . rtrim(path, '/')`); the
`nca_canonical_url` Twig filter remains the resolver for the canonical tag.
Site wide `@id` fragments live on the root (`https://nevercodealone.de/#organization`).

## Task 1.4 - Person sameAs carried over

The previous Person node (live, 2026-12-03) carried:
`linkedin.com/in/rolandgolla`, `github.com/rogoit`,
`xing.com/profile/Roland_Golla`, `rolandgolla.de/de`,
`phpconference.com/speaker/roland-golla`, `sessionize.com/rolandgolla`.
All are kept in `config/nca_schema.yaml`, plus `https://rolandgolla.de/`
(the bare domain, per the decision table).

## Task 1.5 - author per page

Sulu stores the author as a CMS user id on every page (`BasePageDocument::getAuthor()`).
All pages in the current dump are authored by user 1 (Roland Golla).
`config/nca_schema.yaml` maps `authors: {1: roland-golla}` with
`defaults.author: roland-golla` as fallback - new editors must be added to
that map to appear as `Article.author`.

## Task 1.6 - Impressum data source

The address in `config/nca_schema.yaml` (Calaisplatz 5, 47051 Duisburg) is
identical to the live Impressum page `/de/impressum` (checked 2026-12-03).
The config file is the single machine readable source - nothing is
hardcoded in templates.

## Task 5.3 - sameAs backlink check (2026-12-03)

Programmatic check (browser user agent, follow redirects, grep for
nevercodealone.de / rolandgolla.de):

| URL | HTTP | Backlink | Result |
|---|---|---|---|
| youtube.com/@NeverCodeAlone | 200 | yes | keep |
| linkedin.com/company/never-code-alone/ | 200 | yes (3) | keep |
| github.com/nevercodealone | 200 | yes (3) | keep |
| x.com/nevercodealone | 200 | yes (5) | keep |
| tiktok.com/@never.code.alone | 200 | yes (1) | keep |
| instagram.com/nevercodealone/ | 200 | login wall | manual: verified 2026-12-01 (config comment) |
| facebook.com/nevercodealone | 400 | bot block | manual: verified 2026-12-01 (config comment) |
| linkedin.com/in/rolandgolla/ | 999 | bot block | manual: verified 2026-12-01 (config comment) |
| github.com/rogoit | 200 | yes (both) | keep |
| xing.com/profile/Roland_Golla | 200 | login wall | manual: verified 2026-12-01 (config comment) |
| rolandgolla.de/ and rolandgolla.de/de | 200 | yes (10+) | keep |
| phpconference.com/speaker/roland-golla/ | 200 | yes (1) | keep |
| sessionize.com/rolandgolla | 200 | yes (6) | keep |

No entry had to be removed. Instagram, Facebook, personal LinkedIn and Xing
block plain HTTP clients with login walls / bot blocks (see the comment in
`config/nca_schema.yaml`) - those were verified manually when the list was
curated on 2026-12-01 and should be re-checked by a human before the merge.

## Founder roles, Cypress Ambassador and expertise (2026-12-15)

OpenSpec change `add-founder-expertise-schema`. The Person node of a
config person can carry four more things, all from `config/nca_schema.yaml`
and all built in `SchemaGraphPageProvider::registerPersonNode()`:

| Config key | JSON-LD | Rule |
|---|---|---|
| `occupations` | `hasOccupation` (list of `Occupation`) | no seniority level; `jobTitle` stays the one title ("Founder") |
| `memberOf` | `memberOf` (`ProgramMembership` + `hostingOrganization`) | only on the Person, never on the Organization |
| `subjectOf` | `subjectOf` (`BlogPosting`) | an article about the person is `subjectOf`, not `sameAs` |
| `knowsAbout` | string, or `Thing` with `sameAs` for a `{name, sameAs}` entry | `sameAs` only for a Wikidata entity that clearly matches |

- The founder keeps the one `@id` `https://nevercodealone.de/#roland-golla`;
  `Organization.founder` and `Person.worksFor` reference each other by `@id`.
- Checked 2026-12-15: `cypress.io/ambassadors` and the Spotlight article
  answer 200 without redirect; headline and date are taken from the article.
- No Wikidata match, so plain strings: Agentic Coding, End-to-End Testing,
  AI Engineering, PHP Refactoring Updates, Astro Framework.
- Every value in the Person node must also be visible text on the profile
  page (`/de/ueber-uns/nca-team/roland-golla`). Change the page text and the
  config together.

## Brand short name "NCA" (2026-12-15)

`organization.alternateName: 'NCA'` in `config/nca_schema.yaml` is rendered as
`alternateName` on the Organization and the WebSite node, so "NCA" and
"Never Code Alone" are one entity. It is `alternateName`, not `sameAs`
(`sameAs` takes URLs only).

## Verification

- Unit: `ddev exec composer test` (includes `tests/Unit/StructuredData/*`).
- Functional: `ddev exec vendor/bin/phpunit tests/Functional/SchemaGraphFunctionalTest.php`
  (mirrors the Cypress spec against the local ddev database).
- Structure + schema.org: `ddev exec bin/console nca:schema:validate --base-url=...`
  (8 default pages; also the `validate_schema_stage` CI job against the
  preview stage).
- Cypress: `cypress/e2e/structured-data.cy.ts` with the fixture
  `cypress/fixtures/structured-data-urls.json` in the
  `nca-cypress-nevercodealone-custom` repository. Runs against the preview
  stage via the existing `cypress_custom_tests_preview_stage` trigger job,
  so a failing graph blocks the live deploy.

## Post-deploy checklist (5.5 - 5.8)

- [ ] validator.schema.org: 0 errors for every fixture URL
- [ ] Google Rich Results Test: no new errors vs the baselines from task 1.2
- [ ] teleschmie.de Schema-Graph-Visualizer: 0 data islands for homepage,
      Roland's profile page and one glossary page (screenshots into the MR)
- [ ] Request reindexing of the fixture URLs via the n8n Search Console workflow
