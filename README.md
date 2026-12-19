# Vereinshafen

Vereinshafen is a web application for clubs: members, mail and finances
with an income surplus statement, extensible by modules. It is built on
PHP and Symfony and runs with PostgreSQL or MariaDB.

The application is under construction; there is no release yet.

## Prerequisites and setup

Everything runs in containers. The machine needs:

- Docker with Compose (Docker Desktop on Windows and macOS)
- `git`

PHP, Composer, Node and the databases are not installed on the machine.

```sh
git clone https://github.com/webcodingcat/vereinshafen.git
cd vereinshafen
cp .env.example .env          # then fill in the empty values
docker compose -f compose.tools.yaml build
docker compose -f compose.tools.yaml run --rm php composer install
docker compose -f compose.tools.yaml run --rm node npm ci
```

In Git Bash on Windows, put `MSYS_NO_PATHCONV=1` in front of a command
that passes a path starting with `/` into a container.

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

## Documentation

The documentation is a VitePress site in `docs/`: the [operation guide](docs/operation/index.md), the [user guide](docs/user/index.md) (German) and the [developer handbook](docs/dev/index.md).

## Licence

AGPL-3.0-or-later, see [LICENSE](LICENSE).
