# Tasks

## 1. Template

- [x] 1.1 Add `data-hero-cta="primary"` and `data-hero-label="{{ hero.primaryText }}"` to the primary hero link
- [x] 1.2 Add `data-hero-cta="secondary"` and `data-hero-label="{{ hero.secondaryText }}"` to the secondary hero link
- [x] 1.3 Confirm that the fallback branch renders neither attribute (it renders no links at all)

## 2. JavaScript

- [x] 2.1 Add the delegated click listener with the production guard to `assets/website/app.js`
- [x] 2.2 Build the website assets (`npm run build`, bundle `app.1189af9e.js`)

## 3. Matomo snippet

- [x] 3.1 Wrap the snippet in `templates/partial/analytics.html.twig` in the production guard (hostname `nevercodealone.de`, no `/admin` prefix)

## 4. Glossary

- [x] 4.1 Add **Hero-Button**, **Quellseite** and **Zielseite** to `GLOSSARY.md`
- [x] 4.2 Add the "at most one Hero" sentence to the Hero entry

## 5. Rollout

- [ ] 5.1 Deploy, if possible before the first hero job on 2026-12-23 at 07:45
- [ ] 5.2 Click both buttons on the live OpenCode page and check the visitor log in Matomo
- [ ] 5.3 Query `Events.getName` through the n8n workflow and confirm the source page path
- [ ] 5.4 Open the page on a preview host, consent in klaro, and confirm that nothing is tracked

No automated tests (decision of 2026-12-22). Verification on 2026-12-22: phpstan, unit suite, the three ExcerptHero functional suites, `doctrine:schema:validate` and `lint:container` all green. Smoke test on the ddev clone: the hero demo page renders both `data-hero-cta` attributes, the OpenCode page renders the guarded snippet.
