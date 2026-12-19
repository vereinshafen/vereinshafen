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
