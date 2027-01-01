<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="assets/images/banner-dark.png">
    <img src="assets/images/banner-light.png" alt="Vereinshafen – Klar Schiff im Verein" width="600">
  </picture>
</p>

Vereinshafen ist eine freie Software für die Verwaltung eines Vereins: auf dem
eigenen Server, ein Verein je Installation. Mitglieder, Finanzen und
Serienmails gehören zum Kern, alles Weitere sind Module.

**Stand:** in Entwicklung, noch keine Version zum Benutzen.

## Entwicklung einrichten

Du brauchst nur Git und Docker mit Compose.

```bash
docker compose -f compose.tools.yaml run --rm php composer install
```

| Befehl | Was er tut |
|--------|------------|
| `docker compose -f compose.tools.yaml run --rm php composer test` | Tests |
| `docker compose -f compose.tools.yaml run --rm php composer lint` | Stil und statische Prüfung |
| `docker compose -f compose.tools.yaml run --rm php composer fix` | Stil in Ordnung bringen |
| `scripts/ci` | alles, was auch GitHub prüft |
| `scripts/check-module <Ordner>` | Linter und Tests eines Moduls |

## Dokumentation

- [Anwenderhandbuch](docs/anwender/README.md)
- Betrieb: [Installation](docs/betrieb/installation.md), [Einstellungen](docs/betrieb/einstellungen.md), [Befehle](docs/betrieb/befehle.md)
- [Module entwickeln](docs/entwickler/module.md)

## Lizenz

[AGPL-3.0](LICENSE)
