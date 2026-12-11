# Template Development Guide

## Block Creation Checklist
1. Twig template in `templates/includes/tailwind/blocks/`
2. XML config in `config/templates/includes/tailwind/blocks/`
3. Include in `config/templates/includes/tailwind/blocks.xml`
4. Build assets: `ddev exec npx encore production`

The MCP server reads block types and fields from the template XML, nothing has to be registered for it.

## Sulu Data Access (Sulu 3)
- Current page: `content.<property>`, `extension.excerpt` (title, description, one `image`), `extension.seo`
- A `single_page_selection` arrives resolved: `content.page.title`, `content.page.url` plus the `properties` param of the XML
- Load another page: `sulu_page_load(uuid, {'title': 'title', 'url': 'url', 'excerptTitle': 'excerpt.title'})` - the property map is required, the result has flat keys

## Design Rules
- Brand color: `text-nca` / `bg-nca` / `border-nca` = `#166534` (green-800)
- Cards: `bg-gray-50 rounded-2xl`, hover: `hover:border-nca/30 hover:shadow-lg`
- No animations on load — causes layout shifts on other elements
- Images: constrain width (`md:w-72 lg:w-80`), never full-width for teasers
- Hover-only transitions are fine, entrance animations are not

## Commands
- All commands via `ddev exec` except git
- Tests: `ddev exec vendor/bin/phpunit tests/Unit/`
- PHPStan: `ddev exec vendor/bin/phpstan analyse`
- Assets: `ddev exec npx encore production`

## Commit Style
- Single file per commit, no co-author
- Assets (CSS + public/build/) as one commit with message "Build assets"
- Short imperative messages
