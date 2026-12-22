## Why

The hero gives every glossary page two call to action **Hero-Buttons**. Clicks on them are not tracked today, so we cannot tell which **Quellseite** sends visitors to the service and workshop pages.

State verified on 2026-12-22:

- The hero links in the `excerpt-image` template carry no tracking attributes.
- Matomo (site 1) reports no events for the last 30 days.
- The Matomo snippet is on the page and `_paq` is available after klaro consent.
- The `workshop-offer` block uses Matomo content tracking, but its content piece holds the offer name, not the source page.

The hero is rolled out to about 40 pages per day from 2026-12-23. Clicks before this change is live cannot be recovered.

## What Changes

- Mark both hero links in the `excerpt-image` template with `data-hero-cta` and `data-hero-label`.
- Add one delegated click listener to the website JavaScript that sends a Matomo event: category `Excerpt Hero`, action `<position>: <button text>`, name = path of the **Quellseite**.
- Send hero events only on the production host `nevercodealone.de` and never under `/admin`.
- Guard the whole Matomo snippet in `templates/partial/analytics.html.twig` with the same check, so stage, branch previews, ddev and the Sulu admin preview stop sending page views to production Matomo.
- Record **Hero-Button**, **Quellseite** and **Zielseite** in the glossary.

No new Sulu fields, no content migration, no MCP change and no editorial work per page. No automated tests (decision of 2026-12-22): verification is manual, see the rollout tasks.

## Capabilities

### New Capabilities

- `excerpt-hero-tracking`: Matomo event, event schema, production guard and navigation safety of the hero buttons.

### Modified Capabilities

None.

## Impact

- Affected code: Twig template of the `excerpt-image` block, `assets/website/app.js`, `templates/partial/analytics.html.twig`, `GLOSSARY.md`
- Related change: `add-excerpt-hero-layout`
- Reporting: works with the existing n8n workflow "Matomo Webhook API", which already allows `Events.*` methods
- klaro and the Matomo server stay untouched

## Out of Scope

- Hero impressions. Page views per URL already exist in Matomo and serve as the base for the click rate.
- Changes to the tracking of `workshop-offer`.
- Clicks with the middle mouse button.
- Tracking of trust points, which are not links.
- Hiding the klaro dialog on non-production hosts: with the guard, consenting there becomes a harmless no-op.
