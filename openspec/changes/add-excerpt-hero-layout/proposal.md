## Why

The `excerpt-image` block opens glossary pages with one large image and no content. It should become a hero with headline, trust points, two lines and two buttons. Existing pages must not change until their hero is completely maintained, and all content must be maintainable through the Sulu MCP.

## What Changes

- Extend `excerpt-image` with hero fields. The image still comes from the page excerpt.
- Show the hero only when every hero field is complete, otherwise the full width image.
- Add global snippet types `hero_trust` and `hero_why`.
- Add image formats `excerpt-hero` (928 x 696 px), `excerpt-hero-mobile` (780 x 390 px) and `excerpt-full` (1408 px wide, automatic height).
- Make all fields, snippets and formats readable and writable through the Sulu MCP.

## Capabilities

### New Capabilities

- `excerpt-hero`: Fields, completeness rule, fallback, global snippets, image formats and MCP access of the `excerpt-image` block.

### Modified Capabilities

None.

## Impact

- Block XML of `excerpt-image`, two snippet templates, image format config
- Data passed to the Twig template
- Sulu MCP

## Out of Scope

- HTML, CSS, icon artwork and responsive layout. They are delivered from Stitch.
- Loading performance, handled by Sulu
- `heroslider` on product pages and bulk content migration
