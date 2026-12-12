# Sulu 2.6 to 3.0: migration runbook for the live system

The database migration is done by hand. Nothing in CI, the image or `deploy/entrypoint.sh`
changes the schema or moves content.

All commands run inside the webserver container, in `/var/www/html`, as `www-data`.

**Run them as `www-data`, not as root** (`docker exec -it --user www-data <container> bash`).
Files that root creates in `var/` cannot be written by the web server. The search index in
`var/indexes` is the sensitive one: Loupe writes to it even when it only searches, so with a
root-owned index every MCP write tool and `sulu_content_search` answer "The database rejected the
values", and saving in the admin fails. This happened on live on 2026-12-12. Repair:
`chown -R www-data:www-data /var/www/html/var` as root, or restart the container (the entrypoint
does the same).
Locally the same commands run with `ddev exec` in front.

Rehearsed on a copy of the live database (2026-12-11): schema migrations 2 seconds,
content migration 13 seconds, both search indexes under a minute.

The steps from 3 on were also run in one go on a fresh copy. Step 1 was run earlier on
Sulu 2.6 and not repeated in that final run.

## What changes

| Before (Sulu 2.6) | After (Sulu 3.0) |
|---|---|
| Content in `phpcr_*` tables | Content in `pa_*` (pages), `sn_*` (snippets), `ro_routes` |
| Search index in `var/indexes` (Zend) | Search index in `var/indexes` (Loupe, SQLite) |
| Own MCP server at `/mcp` | `sulu/mcp-bundle` at `/admin/mcp`, login with the Sulu user |

The old tables stay until step 9. The content migration only reads them.

## 0. Before the maintenance window

1. The CI/CD variables `OAUTH_PASSPHRASE` and `OAUTH_ENCRYPTION_KEY` exist in the GitLab project
   since 2026-12-11 (masked, not protected, all environments). Nothing to do; do not change them
   later, that invalidates the key pair and every issued MCP token.
2. Back up the database and `var/uploads`. There is no way back without the backup:
   the schema migration drops and renames tables.

## 1. On the old image (Sulu 2.6), before the deploy

All three parts are required. They run on Sulu 2.6 only, the commands do not exist in Sulu 3.

### 1a. Open PHPCR migration

```bash
php bin/adminconsole phpcr:migrations:migrate --no-interaction
```

### 1b. Remove the broken route node

On the copy of the live database it exists once (workspace `default_live`, path with a
trailing slash, created 2026-04-04):

```sql
SELECT id, workspace_name, path FROM phpcr_nodes WHERE path LIKE '%/' AND path <> '/';
```

Expected: one row, `default_live`, `/cmf/example/routes/de/`. It is a duplicate of the
German homepage route and has no children. With it in place the cleanup in 1c stops with
`Path must not be of zero length` and the content migration stops with
`Invalid path '/cmf/example/routes/de//sulu:content'`. No Sulu command can address a path
with a trailing slash, so it is removed by id (use the id from the SELECT):

```sql
DELETE FROM phpcr_nodes_references WHERE source_id = <id>;
DELETE FROM phpcr_nodes WHERE id = <id> AND workspace_name = 'default_live' AND path = '/cmf/example/routes/de/';
```

Expected: 1 row each. The real homepage route `/cmf/example/routes/de` is a different row
and stays.

### 1c. Clean up stale properties

```bash
php bin/adminconsole sulu:document:phpcr-cleanup --dry-run
php bin/adminconsole sulu:document:phpcr-cleanup
```

It removes stored properties that no longer fit the page templates: leftovers of older
block versions and nested items with a type name the template does not have. Sulu 2
ignores them, Sulu 3 refuses to render such a page.

On the copy: about 57,000 properties on 735 pages, no page lost a block, and the website
output was identical before and after (all 719 URLs compared).

Skipping this step was rehearsed too: the migration still finishes, but 6 pages answer
with HTTP 500 (`Metadata type "flag" in "flags" not found`) and `sulu:reference:refresh`
fails. Locally the second stage of the cleanup (stale routes) stopped at the broken node
of 1b, because the node was removed later than here; the first stage (properties) is the
one the migration needs.

## 2. Deploy the Sulu 3 image

Do step 1 on live **before** merging to `main`. The merge starts this chain by itself:

1. `deploy_stage` clones the live database into the stage database and starts the new image
   (container `stage-ncade-web`). Stage shows errors until steps 3 to 5 have been run there.
   With step 1 already done on live, the clone contains the cleanup and stage is a full rehearsal.
2. The Cypress and HTML checks run against stage right after the deploy. They fail on the
   unmigrated stage. Run steps 3 to 5 on stage, then retry the failed jobs.
3. `deploy_live` starts automatically as soon as those checks are green. From that moment live
   runs the Sulu 3 image on a Sulu 2.6 database and answers with errors until steps 3 to 5 have
   been run on live (container `ncade-web`). Retry the stage checks only when you are ready for
   that. `deploy_live_manual` does the same without waiting for the checks.

Every deploy of stage or of a branch preview re-clones its database and empties its `var`
volume, so steps 3 to 5 have to be repeated there. The live deploy keeps database and `var`.

## 3. Schema

```bash
php bin/adminconsole doctrine:migrations:status
```

`Version20261001000000` and `Version20261007222945` must be listed as executed. If they are
"new" although their tables exist (that was the case on the local copy), mark them:

```bash
php bin/adminconsole doctrine:migrations:version 'DoctrineMigrations\Version20261001000000' --add --no-interaction
php bin/adminconsole doctrine:migrations:version 'DoctrineMigrations\Version20261007222945' --add --no-interaction
```

Then:

```bash
php bin/adminconsole doctrine:migrations:migrate --no-interaction
php bin/adminconsole doctrine:schema:validate
```

Expected: 11 migrations, 121 queries, then "The database schema is in sync".
If it is not in sync, stop and look at `doctrine:schema:update --dump-sql` before going on.

What runs:

- `Version20261211120000`: renames `ro_routes` to `ro_routes_old`, drops the tables Sulu 3
  no longer has, renames the permission contexts of snippets and articles.
- `Version20261211120100`: creates the new content tables, drops `mcp_auth_codes` and
  `mcp_access_tokens`.
- `Version20261211120200`: tables of the MCP OAuth server.
- 8 migrations shipped by Sulu.

## 4. Content

```bash
php bin/adminconsole sulu:phpcr-migration:migrate --no-interaction
```

Expected: "Loaded 739 nodes" (draft) and "Loaded 732 nodes" (live), then
"[OK] Migration completed". The command can be run again.
The warning about table collations can be ignored.

Sulu's own migrations that turn tag names into tag ids ran in step 3, before there was
content. That is fine here: the migrated content holds no tag names (checked on the copy,
the 312 excerpt tags arrive as ids).

## 5. Search index, references, caches

```bash
php bin/adminconsole cmsig:seal:index-create
php bin/adminconsole cmsig:seal:reindex --drop
php bin/websiteconsole cmsig:seal:reindex --drop
php bin/adminconsole sulu:reference:refresh
php bin/websiteconsole sulu:reference:refresh
php bin/adminconsole cache:clear
php bin/websiteconsole cache:clear
find var/cache -type d -name http_cache -exec rm -rf {} +
```

## 6. Check

```sql
SELECT COUNT(*) FROM pa_pages;                                  -- 739 on the copy
SELECT COUNT(*) FROM sn_snippets;                               -- 22
SELECT resource_key, locale, COUNT(*) FROM ro_routes GROUP BY 1, 2;
-- pages de 739, pages en 3, route_histories de 276, route_histories en 1
```

- Open `/de`, a glossary page, a training page, `/ai-search`.
- Log in to `/admin`, open a page, save it, publish it.
- Settings, Roles: Sulu 3 has separate "add" and "live" permissions and new contexts for
  snippets and articles. Give the editor roles what they need.
- Snippets, Default snippets: the five areas (contact, footer, highlights, slider,
  workshop_facts) must show a snippet.

## 7. Known differences after the migration

Found by comparing all 719 sitemap URLs before and after. Status codes and structured data
are identical on every page.

1. **Order of pages with the same order number.** 501 pages share an order number with a
   sibling (the old MCP server always wrote 100). Sulu 2 showed them in an undefined order,
   Sulu 3 sorts them by URL slug. Visible in the main menu (for example Vibe Coding:
   Consulting, Best Practices, Modelle, Tools) and in overview lists that have no sort
   setting. Fix: reorder in the admin, or set a sort order in the block.
2. **`/en` returns 404.** The English homepage was never published (state "test" in both
   workspaces); Sulu 2 served it anyway. Publish it in the admin if `/en` is wanted.
3. **One field lost its "0".** `/de/nca-meetups/remote-ncaevent-maerz`: "Optional Price"
   and "donation" were the text "0" and arrive empty, the page shows 10 instead of 0.
   Re-enter the value in the admin. These are the only two such values in the content.
4. **A button without a target disappears.** `/de/frontend-development` showed the label
   "Unsere Leistung" as plain text because its target page does not exist. It is not
   rendered any more.
5. **Two redirects never worked** and still do not: `/de/glossare/symfony-ai-mate` and
   `/de/glossare/ki-tools-2026/symfony-ai-mate` have a path in their "source host" field.
   Clear that field in the admin.

## 8. MCP

- Endpoint: `https://<host>/admin/mcp`. Clients find everything else through
  `/.well-known/oauth-protected-resource/admin/mcp`.
- The OAuth key pair is created by the entrypoint on first start in `var/oauth/` (persistent
  volume). Deleting it invalidates all tokens.
- Add the connector again in claude.ai with the new URL. The login is the Sulu admin login
  followed by a consent screen; every tool runs with that user's permissions.
- Publish, block removal and media upload tools are on, delete tools are off
  (`sulu_mcp.dangerous_tools` in `config/packages/sulu_mcp.yaml`).
- The old `/mcp` endpoint and its tokens are gone.

## 9. After a stable period

```sql
DROP TABLE ro_routes_old;
-- and all phpcr_* tables
```

Then remove `sulu/phpcr-migration-bundle` and `config/packages/sulu_phpcr_migration.yaml`
from the code.

## Rollback

Deploy the previous image and restore the database backup from step 0. The schema
migrations have no way down.
