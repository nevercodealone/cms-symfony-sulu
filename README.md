# Never Code Alone (NCA) Backend
A fully functional Sulu skeleton CMS with extended features for running Never Code Alone platform.

## DDEV local Docker setup

```shell
# Setup
ddev start && ddev exec composer install
ddev create-db && ddev php bin/console sulu:build dev --no-interaction

# Admin access
open https://sulu-never-code-alone.ddev.site/admin

# Create new admin
ddev php bin/console sulu:security:user:create --no-interaction

# Frontend
ddev launch

# Remove Setup
ddev delete --omit-snapshot
```

## DB export and Import

```shell
# Export
ddev export-db >backup.sql.gz

# Import 
ddev import-db --file=backup.sql.gz
```

## Prod deploy and requirements
PHP >= 8.2
Mysql >= 8.0
Composer
NPM

```shell
composer install --no-dev --optimize-autoloader --no-scripts
bin/console cache:clear
npm install
npm run build
```

## Local deployment for testing

```shell
bin/console server:run

## or php builtin server
php -S localhost:8000 -t public
```

## YouTube playlist with over 50 german tutorial videos.
Here is a great read on Symfony CMS Sulu:
[Roland Golla - YouTube Playlist](https://www.youtube.com/playlist?list=PLKrKzhBjw2Y_bsIrig7rNLCXgZyYGMRgH)

## MCP Server (Model Context Protocol)

The site runs Sulu 3 with the official `sulu/mcp-bundle`. MCP clients such as Claude chat read and
edit pages, blocks, snippets and media through it.

- Endpoint: `https://<host>/admin/mcp`. Clients find the OAuth endpoints through
  `/.well-known/oauth-protected-resource/admin/mcp`.
- Login: the Sulu admin login plus a consent screen. Every tool runs with that user's Sulu
  permissions, so the user's role decides what a client can do.
- Publishing, moving pages, removing blocks and media upload are switched on (`dangerous_tools`
  in `config/packages/sulu_mcp.yaml`). Deleting pages, tags and categories is off.
- The NCA rules for clients (templates, workflow, content rules) are the server instructions in
  `config/packages/sulu_mcp.yaml`.
- Environment: `SULU_MCP_SERVER_URL`, `OAUTH_PASSPHRASE`, `OAUTH_ENCRYPTION_KEY`,
  `OAUTH_PRIVATE_KEY`, `OAUTH_PUBLIC_KEY`, see `docs/env-vars.md`.

Local key pair for the OAuth server (once, files are ignored by git):

```bash
mkdir -p config/jwt
openssl genrsa -aes128 -passout pass:<OAUTH_PASSPHRASE> -out config/jwt/private.pem 4096
openssl rsa -in config/jwt/private.pem -passin pass:<OAUTH_PASSPHRASE> -pubout -out config/jwt/public.pem
```

`ddev exec bin/adminconsole debug:container --tag=mcp.tool` lists the registered tools.

The upgrade from Sulu 2.6 is described in `docs/sulu3-migration-runbook.md`.

## Running Tests

Execute PHP unit tests:
```bash
ddev exec vendor/bin/phpunit
```

## Cache and Performance

Clear Symfony cache:
```bash
ddev exec bin/console cache:clear
```

Warm up cache:
```bash
ddev exec bin/console cache:warmup
```

## Documentation

- [Sulu Documentation](https://docs.sulu.io/)
- [Symfony Documentation](https://symfony.com/doc/current/index.html)
- [DDEV Documentation](https://ddev.readthedocs.io/)