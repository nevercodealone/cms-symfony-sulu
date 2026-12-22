# Development Environment Instructions

## DDEV Usage
Always use `ddev exec` for all commands when working in this project. Do not run commands directly on the host system.

Example:
- Instead of: `composer remove package`
- Use: `ddev exec composer remove package`

This ensures all commands run within the proper development environment.

## Git Usage
Always use git commands from the local system, NOT from within DDEV container.

Example:
- Instead of: `ddev exec git status`
- Use: `git status`

This ensures proper global gitignore rules and local git configuration are respected.

## Commit Style
- Simple one-liner commit messages, start with a capital letter, end with a full stop, no conventional commit prefixes
- No co-author lines
- Group all related files in a single commit

## CSS / Tailwind Conventions
- Use ONLY official Tailwind responsive utilities: `sm:` (640px), `md:` (768px), `lg:` (1024px), `xl:` (1280px), `2xl:` (1536px)
- NEVER define custom `screens` in `tailwind.config.js` — no custom breakpoints
- Use Tailwind mobile-first responsive utilities (e.g., `hidden xl:block`, `xl:hidden`)
- No custom `@media` queries for responsive visibility — always use Tailwind responsive utilities
- Custom CSS is only for animations, transitions, and complex effects that Tailwind cannot express

## CTA Links

- Every CTA link in a tailwind block is rendered through `templates/includes/tailwind/includes/cta.html.twig`; never write an `<a class="cta ...">` by hand. The include sets the one button style (`cta cta-outline`) and the Matomo attributes `data-cta` (category, the block type) and `data-cta-label` (action).
- Internal pages: pass the page uuid as `pageId` (from the block view, `view.<field>.id`); it is rendered as `<sulu-link>`. `http`, `mailto` and `tel` targets go in `url` and become real `<a>` tags; other hosts open in a new tab.
- `<button>` elements (forms, slide navigation) are not CTA links and stay outside the include.

## Sulu 3 Content

The site runs Sulu 3.0: content lives in Doctrine tables (`pa_*` pages, `sn_*` snippets, `ro_routes`), not in PHPCR.

- Never write content or route tables with SQL. Pages, snippets and routes are changed through Sulu (admin, the message bus, or the MCP tools), which keeps routes, history routes and the search index in step.
- Twig: `sulu_page_load(uuid, {name: 'property'})` needs a property map (an empty map returns no content); `sulu_snippet_load_by_area(area)` without a map returns everything; navigation is `sulu_page_navigation_*` / `sulu_page_breadcrumb` with a property map.
- A `single_page_selection` arrives resolved (`title`, `url`, plus the `properties` param of the XML), not as a uuid. The excerpt has one `image`, not `images`.
- Contact and account selections arrive as arrays in the Sulu 2 shape, see `App\Sulu\Contact\SerializedContactResourceLoader`.
- Every page template uses `App\Controller\Website\PageController`, which also provides `id`, `uuid`, `urls`, `created`, `changed`, `published` to Twig.

## MCP

The MCP server is the official `sulu/mcp-bundle` at `/admin/mcp` (OAuth with the Sulu admin login, tools run with that user's permissions). Configuration: `config/packages/sulu_mcp.yaml`, `docs/sulu3-migration-runbook.md` section 8. Publishing, block removal and media upload are switched on there (`dangerous_tools`); deleting stays off.

The NCA rules for MCP clients (templates, workflow, content rules) are the server instructions in `config/packages/sulu_mcp.yaml` (`mcp.servers.sulu.instructions`). The server sends them to every client on connect, so this is the place to change them; keep the text short, clients cut long instructions. `prompts/nca-content-marketing-assistant.md` is only the optional project prompt for tone and SEO method.

There is exactly one MCP endpoint, `/admin/mcp`. Do not add a second server under `mcp.servers` (the `symfony/mcp-bundle` recipe file `config/packages/mcp.yaml` creates one at `/mcp` that needs no login); it was removed on purpose.

## Database Migrations

Schema and content migrations are run by hand, never by CI, the image or the entrypoint. The Sulu 2.6 to 3.0 steps are in `docs/sulu3-migration-runbook.md`.

## Environment Variables

Three-layer flow: GitLab CI/CD vars → `docker-compose.conversis.yml` `webserver.environment:` → `deploy/entrypoint.sh` writes to `/var/www/html/.env`.

Do NOT forward vars in `.gitlab-ci.yml` `variables:` blocks — that causes literal `$VARNAME` strings when CI/CD vars are missing. Let them auto-propagate like `DB_HOST` and `GEMINI_API_KEY`.

See `docs/env-vars.md` for the full checklist, var registry, and a `DB_HOST` trace.

## Skills

Reusable workflow skills live in `docs/skills/`:

- `restore-uploads-from-backup.md` — replace local `var/uploads` from a live backup archive (e.g. `uploads.tar.gz`), including format-cache cleanup and verification

<!-- BEGIN AI_MATE_AGENTS_IMPORT -->
@AGENTS.md
<!-- END AI_MATE_AGENTS_IMPORT -->
