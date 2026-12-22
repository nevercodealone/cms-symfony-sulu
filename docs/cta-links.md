# CTA links

How call-to-action links are rendered in the tailwind blocks, so every CTA has
the same style and the same Matomo tracking.

## The rule

Every CTA link in a tailwind block is rendered through
`templates/includes/tailwind/includes/cta.html.twig`. Never write an
`<a class="cta ...">` by hand in a block template.

A CTA link is a link that looks like a button. `<button>` elements (forms,
slide navigation) are not CTA links and stay outside the include.

## Usage

```twig
{% include 'includes/tailwind/includes/cta.html.twig' with {
  text: content.buttonText,
  pageId: view.buttonLink.id|default(''),
  url: sulu_content_path(content.buttonLink.url|default('')),
  icon: 'arrow_forward',
  trackCategory: 'hero-startpage'
} only %}
```

## Parameters

| Parameter | Meaning |
|---|---|
| `text` | Button text. Without it nothing is rendered. |
| `pageId` | Uuid of an internal page. Rendered as `<sulu-link>`. |
| `url` | Any other target. Rendered as a real `<a>`. Used when `pageId` is empty. |
| `icon` | Material Symbols name, optional. |
| `iconClass` | Classes of the icon, default `text-base`. |
| `class` | Extra layout classes only (`w-full`, `mt-8`, `shrink-0`). |
| `styleClass` | Replaces `cta-outline`. Special cases only. |
| `title` | Title attribute, optional. |
| `trackCategory` | Matomo event category: the block type. |
| `trackPosition` | Optional prefix of the Matomo action (`primary`, `secondary`). |

## Link target

- **Internal pages** go in `pageId`. The uuid is in the block view, not in the
  block content: `view.<field>.id`. `templates/includes/tailwind/blocks.html.twig`
  passes the view of each block as `view`. The include renders a `<sulu-link>`,
  which the Sulu MarkupBundle turns into an `<a>` with the current page URL in
  the response.
- **No uuid available**: pass the resolved path as `url` as well. The include
  falls back to it when `pageId` is empty. This is the case for
  `page_selection` fields (`heroslider`) and for snippets loaded without view
  data.
- **`http`, `mailto` and `tel`** go in `url` and are real `<a>` tags, never
  `<sulu-link>`. A URL to another host opens in a new tab with
  `rel="noopener"`; our own host, `mailto` and `tel` stay in the same tab.

## Style

There is one style: `cta cta-outline` (`assets/website/styles/app.css`), white
with green border and text, solid green with white text on hover.

`styleClass` replaces `cta-outline` for a special case. The only one is the
hockenheim block, whose links on the solid green panels are white.

## Tracking

The include writes two attributes on every CTA:

| Attribute | Matomo field | Value |
|---|---|---|
| `data-cta` | Category | `trackCategory`: the block type, `Excerpt Hero` for the excerpt hero |
| `data-cta-label` | Action | The button text, with `trackPosition` as prefix when given (`primary: Erstgespräch buchen`) |

The event name is the path of the page the click happened on. The click
listener is in `assets/website/app.js` and sends events only on the production
host `nevercodealone.de`, outside `/admin`. Background:
`openspec/changes/add-excerpt-hero-event-tracking/design.md`.
