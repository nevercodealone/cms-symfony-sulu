## 1. Schema

- [x] 1.1 Confirm file paths and check that no stored block data uses the `hero*` names (done 2026-12-22: paths in design.md, 0 hits in `phpcr_nodes`)
- [x] 1.2 Add the hero fields to `excerpt-image` (verified via `sulu-templates`, schema-validated, cache cleared)
- [x] 1.3 Add snippet templates `hero_trust` and `hero_why` (schema-validated)
- [x] 1.4 Add the three image formats (`excerpt-full` generates on demand, verified on the local site)
- [x] 1.5 Extend `bin/subset-material-symbols.sh` with the hero icons, re-run it and rebuild (`npm run build`) — 40 icons, ligature check OK
- [x] 1.6 Self-host Red Hat Text and Instrument Sans and register the `@font-face`s in `app.css`
- [x] 1.7 Port the Stitch tokens into `tailwind.config.js` (borderRadius skipped: would override Tailwind defaults site-wide, hero uses arbitrary values — design D6)

## 2. Completeness and fallback

- [x] 2.1 Implement the `heroActive` check with unit tests for every missing field and unpublished reference (`App\Sulu\Service\ExcerptHeroResolver`, 24 tests; the excerpt image arrives in the website view as a media object, not an array — resolver accepts both)
- [x] 2.2 Switch the fallback to `excerpt-full` and keep caption and headings (`ExcerptHeroFallbackFunctionalTest`)
- [x] 2.3 Connect the Stitch markup to `heroActive` and the resolved data, including the H1 rule (merged mobile-first include, `ExcerptHeroFunctionalTest` green)

## 3. MCP

- [x] 3.1 Verify the schema output of `sulu_get_context`, including icon values — GAP FOUND AND FIXED: the bundle's FieldNormalizer drops select values; the project service `App\Sulu\Mcp\TemplatesResourceWithSelectValues` now replaces `Sulu\Mcp\...\TemplatesResource`, and `sulu_get_context` lists all 16 icon values
- [x] 3.2 Test add, update, partial update, clearing and read back of all hero fields (write, read-back with umlauts and order, partial update left the rest untouched, clear + restore)
- [x] 3.3 Test creating and updating both snippet types (17 created, one updated with `proof`, read-back via `sulu_snippet_get`)
- [x] 3.4 Fix gaps found in 3.1 to 3.3 (select values in the MCP schema; see 3.1)

## 4. Acceptance

- [x] 4.1 Acceptance tests: complete hero, one missing field, legacy `headline`, orphaned `items`, exactly one H1 — as PHPUnit (this repo has no Cypress; unit tests cover the missing-field and legacy cases, `ExcerptHeroFallbackFunctionalTest` the live fallback, `ExcerptHeroFunctionalTest` the complete hero — all green against the local site)
- [x] 4.2 Create the initial snippets as drafts through the MCP on the local clone (17 drafts; 3 trust + 1 why published locally with the page, 13 trust drafts await Roland's approval)
- [x] 4.3 Complete `glossare/nca-glossar-ki-in-cms-2026/sulu-cms-ai-features-php-entwickler-2026` locally through the MCP (mockup copy verbatim) and publish it locally — live page shows the hero, H1 rule verified

## 5. Headline counting (2026-12-22)

- [x] 5.1 Wire the 11 headline-bearing tailwind blocks to the existing `isFirstHeadline` flag (9 tag switches; `hero` and `image-with-flags` AND the flag into `loopIndex == 1`)
- [x] 5.2 Fix the pre-existing `listwithimages` item image crash (array-to-string on any content, 0 live usages) so the block renders
- [x] 5.3 Create the two local rehearsal pages (hero first / hero last, all 11 blocks) via `bin/adminconsole app:headline-test-pages:create` — both published locally
- [x] 5.4 `ExcerptHeroHeadlineCountingFunctionalTest`: single H1 and all 11 block headlines H2 on both pages; control `nca-ai-cms` unchanged; `php-update` heroslider now H2 (4 tests, 59 assertions, green)

No commits, no pushes, no live changes (Roland's instruction, 2026-12-22). All deployment gates pass locally (phpstan, 118 unit tests, 16+7 functional tests, schema validate, container lint both contexts, smoke check).
