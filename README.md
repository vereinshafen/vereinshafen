<picture>
  <source media="(prefers-color-scheme: dark)" srcset=".github/branding/banner-dark.png">
  <img alt="Vereinshafen" src=".github/branding/banner-light.png" width="480">
</picture>

[![CI](https://github.com/vereinshafen/vereinshafen/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/vereinshafen/vereinshafen/actions/workflows/ci.yml)
[![Lizenz](https://img.shields.io/github/license/vereinshafen/vereinshafen)](LICENSE)
[![Release](https://img.shields.io/github/v/release/vereinshafen/vereinshafen)](https://github.com/vereinshafen/vereinshafen/releases)

# Vereinshafen

Vereinshafen ist eine selbst gehostete, quelloffene Vereinsverwaltung unter dem Motto „Klar Schiff im Verein“. Sie richtet sich an Vereine: an den Vorstand, die Kassenwartin oder den Kassenwart und alle, die sich um die IT des Vereins kümmern.

## Was Vereinshafen heute kann

- Mitglieder verwalten
- Sammel-E-Mails an Mitglieder senden
- Finanzen mit Buchungen führen
- Kontoauszüge (camt) importieren (PayPal über das Modul [module-finance-paypal](https://github.com/vereinshafen/module-finance-paypal))
- die Einnahmenüberschussrechnung (EÜR) erstellen
- Anmeldung für Mitglieder mit Selbstbedienung
- Funktionen über Module erweitern

## Bilder

![Die Startseite](.github/branding/screenshots/dashboard.png)
Die Startseite.

![Die Mitgliederliste](.github/branding/screenshots/members.png)
Die Mitgliederliste.

![Die Buchungen](.github/branding/screenshots/bookings.png)
Die Buchungen.

## So kommst du los

**Docker:** Du startest das veröffentlichte Image `ghcr.io/vereinshafen/vereinshafen` mit Compose. Die Schritte stehen im Betriebshandbuch unter [Mit Docker installieren](https://vereinshafen.github.io/docs/operation/#mit-docker-installieren).

**Webspace:** Du lädst das Archiv von der [Release-Seite](https://github.com/vereinshafen/vereinshafen/releases/latest) und installierst im Browser. Nötig sind PHP 8.4 oder neuer, MariaDB 11.8 oder neuer oder PostgreSQL und das Hauptverzeichnis einer Domain oder Subdomain. Die Schritte stehen unter [Auf Webspace ohne Kommandozeile installieren](https://vereinshafen.github.io/docs/operation/#auf-webspace-ohne-kommandozeile-installieren).

## Dokumentation

Die Homepage steht unter <https://vereinshafen.github.io>. Die Handbücher stehen dort unter `/docs/`: [Betrieb](https://vereinshafen.github.io/docs/operation/), [Benutzer](https://vereinshafen.github.io/docs/user/) und [Entwicklung](https://vereinshafen.github.io/docs/dev/).

Dieselben Handbücher liegen als Dateien im Repository: das [Betriebshandbuch](docs/operation/index.md), das [Benutzerhandbuch](docs/user/index.md) und das [Entwicklerhandbuch](docs/dev/index.md).

## Für Entwicklerinnen und Entwickler

Einrichtung, Tests, Prüfungen und Module beschreibt das Entwicklerhandbuch, [veröffentlicht](https://vereinshafen.github.io/docs/dev/) und als [Datei](docs/dev/index.md).

## Lizenz

AGPL-3.0-or-later, siehe [LICENSE](LICENSE).
