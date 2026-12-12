# Testing

How to run the test suites of this project, what each one covers, and the
verification gate that must pass before anything goes to production.

## Test layers

| Suite | Location | Runs on | Command |
|---|---|---|---|
| Unit | `tests/Unit/` | Mocks only, no database | `ddev exec composer test` |
| Functional | `tests/Functional/` | The real ddev database, read-only | `ddev exec vendor/bin/phpunit tests/Functional/<File>.php` |

`phpunit.xml.dist` excludes `tests/Functional` from the default suite: the
functional tests read published pages of the development database and need
migrated Sulu 3 content, which CI does not have.

**Run both layers before you consider work done:**

```bash
ddev exec composer test                                                   # Unit
ddev exec vendor/bin/phpunit tests/Functional/AiSearchPageFunctionalTest.php
ddev exec vendor/bin/phpunit tests/Functional/ConsoleUrlHostTest.php
ddev exec vendor/bin/phpunit tests/Functional/SchemaGraphFunctionalTest.php
ddev exec vendor/bin/phpstan analyse --no-progress                        # Static analysis
```

CI runs `vendor/bin/phpunit` (Unit), `vendor/bin/phpstan analyse --configuration=phpstan-ci.neon`
and `./dumpFinder.sh`.

## Known failure modes

### 1. A live dump from before the Sulu 3 switch was imported

Such a dump has the Sulu 2.6 schema and its content in the `phpcr_*` tables. The
website and the functional tests fail until the steps of
`docs/sulu3-migration-runbook.md` have been run locally (schema, content, search
index). Take a `ddev snapshot` before the import.

### 2. MCP login fails locally

The MCP endpoint `/admin/mcp` needs the OAuth key pair in `config/jwt/` and
`OAUTH_PASSPHRASE`, `OAUTH_ENCRYPTION_KEY` and `SULU_MCP_SERVER_URL` in
`.env.local` (see `README.md`). A dump import replaces the `oauth2_*` tables, so
clients have to log in again.

## Deployment gate

Never deploy to the live system while any of the following fails:

1. `ddev exec vendor/bin/phpstan analyse --no-progress`
2. `ddev exec composer test` (Unit)
3. The three files in `tests/Functional/`
4. `ddev exec bin/adminconsole doctrine:schema:validate` (schema in sync)
5. `ddev exec bin/websiteconsole lint:container` and `ddev exec bin/adminconsole lint:container`
6. A quick smoke check of the local website (`/de` returns 200)
