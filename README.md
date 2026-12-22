<picture>
  <source media="(prefers-color-scheme: dark)" srcset=".github/branding/banner-dark.png">
  <img alt="Vereinshafen" src=".github/branding/banner-light.png" width="480">
</picture>

[![CI](https://github.com/vereinshafen/vereinshafen/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/vereinshafen/vereinshafen/actions/workflows/ci.yml)
[![Lizenz](https://img.shields.io/github/license/vereinshafen/vereinshafen)](LICENSE)
[![Release](https://img.shields.io/github/v/release/vereinshafen/vereinshafen)](https://github.com/vereinshafen/vereinshafen/releases)

# Vereinshafen

Vereinshafen ist eine Webanwendung für Vereine: Mitglieder, E-Mail und
Finanzen mit Einnahmenüberschussrechnung, erweiterbar durch Module. Sie
basiert auf PHP und Symfony und läuft mit PostgreSQL oder MariaDB.

Die neueste Version lädst du auf der [Release-Seite](https://github.com/vereinshafen/vereinshafen/releases/latest) herunter; das Image liegt unter `ghcr.io/vereinshafen/vereinshafen`.

## Bilder

![Die Startseite](.github/branding/screenshots/dashboard.png)
![Die Mitgliederliste](.github/branding/screenshots/members.png)
![Die Buchungen](.github/branding/screenshots/bookings.png)

## Voraussetzungen und Einrichtung

Alles läuft in Containern. Dein Rechner braucht:

- Docker mit Compose (Docker Desktop unter Windows und macOS)
- `git`

PHP, Composer, Node und die Datenbanken musst du nicht installieren.

```sh
git clone https://github.com/vereinshafen/vereinshafen.git
cd vereinshafen
cp .env.example .env          # dann die leeren Werte ausfüllen
docker compose -f compose.tools.yaml build
docker compose -f compose.tools.yaml run --rm php composer install
docker compose -f compose.tools.yaml run --rm node npm ci
```

In Git Bash unter Windows setzt du `MSYS_NO_PATHCONV=1` vor jeden Befehl,
der einen Pfad mit `/` am Anfang in einen Container übergibt.

## Prüfungen

| Was | Befehl |
|-----|--------|
| Schnelle Tests | `docker compose -f compose.tools.yaml run --rm php bin/phpunit` |
| Statische Analyse | `docker compose -f compose.tools.yaml run --rm php vendor/bin/phpstan analyse` |
| Code-Stil prüfen | `docker compose -f compose.tools.yaml run --rm php vendor/bin/php-cs-fixer check --diff` |
| Code-Stil korrigieren | `docker compose -f compose.tools.yaml run --rm php vendor/bin/php-cs-fixer fix` |
| Build | `docker compose -f compose.tools.yaml run --rm php sh -c "composer validate --strict && bin/console lint:container"` |
| Dokumentation | `docker compose -f compose.tools.yaml run --rm node npm run build` |

Dieselben Prüfungen laufen auf GitHub bei jedem Push auf `main` und auf
einen Meilenstein-Branch sowie bei jedem Pull Request.

## Dokumentation

Die Homepage steht unter <https://vereinshafen.github.io>. Die Handbücher stehen dort unter `/docs/`: [Betrieb](https://vereinshafen.github.io/docs/operation/), [Benutzer](https://vereinshafen.github.io/docs/user/) und [Entwicklung](https://vereinshafen.github.io/docs/dev/).

Die Dokumentation ist eine VitePress-Seite in `docs/`: das [Betriebshandbuch](docs/operation/index.md), das [Benutzerhandbuch](docs/user/index.md) und das [Entwicklerhandbuch](docs/dev/index.md).

## Lizenz

AGPL-3.0-or-later, siehe [LICENSE](LICENSE).
