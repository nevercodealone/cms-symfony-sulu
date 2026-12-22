# Design: Excerpt hero event tracking

## Context

Template, JavaScript and Matomo snippet were inspected in the repository on 2026-12-22 (`templates/includes/tailwind/blocks/excerpt-image.html.twig`, `assets/website/app.js`, `templates/partial/analytics.html.twig`). The tracking approach was checked against the official Matomo documentation (developer.matomo.org, JavaScript Tracking Client): `trackEvent(category, action, [name], [value])` and the async `_paq` queue, whose official snippet pattern is `var _paq = window._paq = window._paq || [];`.

## Goals / Non-Goals

**Goals**

- Report hero clicks per **Quellseite** and per button.
- Work on every page with a hero, without editorial work.
- Send tracking data only from the production host.

**Non-Goals**

- Hero impressions. Page views per URL already exist in Matomo and serve as the base for the click rate.
- Changes to the tracking of `workshop-offer`.
- Clicks with the middle mouse button.
- Tracking of trust points, which are not links.
- Hiding the klaro dialog on non-production hosts.

## Decisions

### Event schema

| Matomo field | Value | Example |
|---|---|---|
| Category | `Excerpt Hero` | `Excerpt Hero` |
| Action | `<position>: <button text>` | `primary: Beratung ansehen` |
| Name | path of the **Quellseite** | `/de/vibe-coding/vibe-coding-modelle/opencode-open-source-coding-agent-vibe-coding` |

No numeric value is sent. The **Zielseite** is not sent either: button position and text identify it, and in the visit log the click is followed by the page view of the **Zielseite**. A fourth dimension would need a Matomo Custom Dimension (plugin plus admin setup); the visit log answers the click-through questions without it.

### Events instead of content tracking

Content tracking has two reportable dimensions, name and piece. We need three pieces of information: block, button and **Quellseite**. Events have three fields that fit.

### Quellseite is read at click time

`window.location.pathname` is used. It leaves out query string and hash, so campaign parameters do not split one page into several rows.

### Button text comes from a data attribute

The primary link contains a Material Symbols ligature (`arrow_forward`). Reading `textContent` would add the ligature name to the label.

### Tracking fires only on production

Stage (`nevercodealone.projects.nevercodealone.de`), branch previews (`<branch>.nevercodealone.projects.nevercodealone.de`), ddev sites and the Sulu admin preview must not send anything. The check is client-side in the browser:

```js
window.location.hostname === 'nevercodealone.de' && window.location.pathname.indexOf('/admin') !== 0
```

It cannot be server-side: Sulu's `PreviewRenderer` rewrites the preview request to the portal URL of the webspace (`HTTP_HOST` becomes `nevercodealone.de`, `REQUEST_URI` becomes `/_sulu_preview`), so a Twig check on `app.request` would let every admin preview through on every environment. The browser's `location` is the only reliable signal. The `/admin` prefix is excluded because the admin preview iframe runs on the production host under `/admin/preview`, where the editor's klaro consent cookie exists. No public page lives under `/admin`, so nothing legitimate is excluded.

The same guard wraps the whole Matomo snippet in `templates/partial/analytics.html.twig` (decision of 2026-12-22): page views, content impressions and hero events all go quiet outside production. klaro keeps showing its dialog everywhere; accepting it on a non-production host unblocks a script that immediately suppresses itself.

### Consent: queue first, flush later

The site gates the Matomo snippet behind klaro consent, so `_paq` often does not exist yet at click time. Commands pushed before `piwik.js` has loaded are queued and executed when it loads (officially supported async pattern). The listener creates the array itself and pushes the event; when consent is later given, the unblocked snippet reuses the existing array and `piwik.js` flushes the queued event. A visitor who never consents sends nothing — the same is true for their page views.

### One hero per page

The rule that a page has at most one hero is editorial practice, not enforced by code. The template can render a second complete hero (as H2); the listener would track its buttons identically, and two heroes on the same page would be indistinguishable in the reports. Accepted: the reporting questions are "which Quellseite" and "which button", not "which hero on the page".

### Reference implementation

Since 2026-12-22 the hero buttons are rendered by the central CTA include (`templates/includes/tailwind/includes/cta.html.twig`), which every tailwind block uses for its CTA links. The include writes `data-cta` (category) and `data-cta-label` (action); the hero events are unchanged.

```twig
{% include 'includes/tailwind/includes/cta.html.twig' with {
  text: hero.primaryText,
  pageId: view.heroPrimaryPage.id,
  trackCategory: 'Excerpt Hero',
  trackPosition: 'primary'
} only %}
```

renders

```html
<a href="..." data-cta="Excerpt Hero" data-cta-label="primary: Erstgespräch buchen" class="cta cta-outline ...">
```

```js
document.addEventListener('click', function (event) {
    var link = event.target.closest('[data-cta]');
    if (!link) {
        return;
    }
    if (window.location.hostname !== 'nevercodealone.de' || window.location.pathname.indexOf('/admin') === 0) {
        return;
    }
    window._paq = window._paq || [];
    window._paq.push([
        'trackEvent',
        link.dataset.cta,
        link.dataset.ctaLabel,
        window.location.pathname
    ]);
});
```

The listener never calls `preventDefault()` and never delays navigation.

## Reporting

| Question | Where |
|---|---|
| Which Quellseiten get hero clicks? | Behaviour, Events, Event Names |
| Which button is clicked? | Behaviour, Events, Event Actions |
| Which channels bring clicking visitors? | Acquisition with segment `eventCategory==Excerpt Hero` |
| Click rate per Quellseite | event count divided by page views of the same path |
| Did the click lead to the Zielseite? | Visit log: page view of the Zielseite after the event |

## Risks / Trade-offs

- **Changed button text** starts a new action row. The texts are per-block Sulu fields, not fixed centrally; the rollout job writes the standard texts, and the `primary`/`secondary` prefix keeps the positions comparable even when texts differ.
- **Changed page URL** starts a new name row. Existing URLs stay unchanged by editorial rule.
- **Blocked tracking**: visitors who block Matomo are missing. They are missing in page views as well.
- **Click rate for the rollout period**: only count page views from the day the hero went live on that page.
- **Guard duplication**: the production check lives in `assets/website/app.js` and in `templates/partial/analytics.html.twig`. Sharing it would couple the Encore build and the template; the duplication is two identical expressions that only change if the live domain ever changes.
