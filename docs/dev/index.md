# Developer handbook

For contributors and authors of modules.

## Setup

Everything runs in containers. The machine needs Docker with Compose and
`git`, nothing else: no PHP, Composer or Node.

```sh
cp .env.example .env          # then fill in the empty values
docker compose -f compose.tools.yaml build
docker compose -f compose.tools.yaml run --rm php composer install
docker compose -f compose.tools.yaml run --rm node npm ci
```

## Checks

| What | Command |
|------|---------|
| Fast tests | `docker compose -f compose.tools.yaml run --rm php bin/phpunit` |
| Static analysis | `docker compose -f compose.tools.yaml run --rm php vendor/bin/phpstan analyse` |
| Code style, check | `docker compose -f compose.tools.yaml run --rm php vendor/bin/php-cs-fixer check --diff` |
| Code style, fix | `docker compose -f compose.tools.yaml run --rm php vendor/bin/php-cs-fixer fix` |
| Build | `docker compose -f compose.tools.yaml run --rm php sh -c "composer validate --strict && bin/console lint:container"` |
| Documentation | `docker compose -f compose.tools.yaml run --rm node npm run build` |

The same checks run on GitHub for every push to `main` and to a milestone
branch, and for every pull request.

## End-to-end tests

They run the Compose installation in a browser, once with PostgreSQL and
once with MariaDB. They are slow and not part of the fast tests.

```sh
sh e2e/run.sh                      # all tests
sh e2e/run.sh --grep "OPS_01"      # tests whose name matches
```

The script adds `E2E_ADMIN_USER` and `E2E_ADMIN_PASSWORD` to
`.env.test.local` when they are missing, and removes the test volumes
afterwards.

## Module interface

The module interface is provisional and will change. Today one extension
point exists.

### Public routes

Every route requires a login, except `/login`, `/setup` and routes with the
route option `public: true`. A module sets it for pages meant for everyone:

```php
#[Route('/events', name: 'events_list', options: ['public' => true])]
```
