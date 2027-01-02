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
scripts/php composer install
```

Jeder Checkout bekommt eigene Container und eine eigene Testdatenbank, Checkouts stören sich also nicht.

| Befehl | Was er tut |
|--------|------------|
| `scripts/php composer test` | Tests |
| `scripts/php composer lint` | Stil und statische Prüfung |
| `scripts/php composer fix` | Stil in Ordnung bringen |
| `scripts/demo [<Modulordner>]` | Anwendung mit Mailpit zum Ansehen: http://127.0.0.1:8080 und http://127.0.0.1:8025; jeder Start leert die Demo und speichert erfundene Daten neu; ein angegebenes Modul ist schon eingeschaltet und bringt seine eigenen Demo-Daten mit; das Skript gibt am Ende Anmeldungen und Passwort aus |
| `scripts/ci` | alles, was auch GitHub prüft |
| `scripts/check-module <Ordner>` | Linter und Tests eines Moduls |

## Dokumentation

- [Anwenderhandbuch](docs/anwender/README.md)
- Betrieb: [Installation](docs/betrieb/installation.md), [Einstellungen](docs/betrieb/einstellungen.md), [Befehle](docs/betrieb/befehle.md)
- [Module entwickeln](docs/entwickler/module.md)

## Lizenz

[AGPL-3.0](LICENSE)
