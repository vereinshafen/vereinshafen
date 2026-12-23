# Sicher betreiben

Was du als Betreiberin oder Betreiber tun musst, damit eine Installation
sicher bleibt. Alles hier ist kurz; die Einzelheiten stehen auf den
verlinkten Seiten.

## Direkt nach dem Start einrichten

Öffne die Adresse der neuen Installation sofort nach dem Start und lege die
Administration an (siehe [Installation](./)). Solange die Einrichtung offen
ist, kann jeder, der die Adresse kennt, sie ausführen. Gib die Adresse erst
weiter, wenn die Administration existiert.

## Aktuell bleiben

Aktualisiere auf jedes neue Release; Sicherheitskorrekturen gibt es nur für
das neueste (siehe `SECURITY.md` im Repository). Mit Docker:

```sh
docker compose pull
docker compose up -d
```

Der Container führt beim Start das Update der Datenbank aus (siehe
[Befehle](./commands#vereinshafen-update)). Auf Webspace lädst du die Dateien
der neuen Version hoch (siehe [Update im Browser](./#update-im-browser)).
Aktualisiere auch den Server und Docker selbst.

## HTTPS und Reverse-Proxy

Betreibe die Installation im Internet nur über HTTPS und setze `APP_URL` auf
die Adresse mit `https://`. Dann sind das Sitzungs-Cookie und das Cookie der
Update-Seite „secure“, und die Antworten melden dem Browser, dass die
Adresse künftig nur über HTTPS erreichbar sein soll.

Läuft die Installation hinter einem Reverse-Proxy, der HTTPS beendet, setze
`TRUSTED_PROXIES` auf die Adresse oder das Netz des Proxys, zum Beispiel
`TRUSTED_PROXIES=172.18.0.0/16` (siehe [Einstellungen](./settings)). Nur dann
erkennt Vereinshafen die Adresse des Besuchers und dass die Verbindung
verschlüsselt ist. Ohne die Einstellung zählt die Anmeldesperre alle Besucher
als einen und blockiert sie gemeinsam. Trage nur Proxys ein, die du selbst
betreibst.

## Sicherungen

Erstelle regelmäßig eine Sicherung, lade sie herunter und bewahre sie nicht
nur auf dem Server auf (siehe [Sicherung](./backup)). Hebe `APP_SECRET` und
`DATABASE_URL` getrennt davon auf: Ohne `APP_SECRET` sind das Mail-Passwort
und die Adresse der Hintergrundarbeit nach einer Wiederherstellung neu zu
setzen. Eine Sicherung enthält alle Daten des Vereins, auch die
Passwort-Hashes; behandle sie wie die Datenbank selbst.

## Das Passwort der Administration

Die Administration darf alles. Wähle ein langes Passwort, das nirgends sonst
vorkommt (mindestens 12 Zeichen sind Pflicht), und gib es nicht weiter. Ein
verlorenes Passwort setzt du zurück wie unter [Notfälle](./emergency)
beschrieben.

## Rechte und Module

- Die Rechte „Module und Schalter verwalten“, „Rollen und Bereiche pflegen“,
  „Sicherung“ und „E-Mail verwalten“ geben die volle Kontrolle über die
  Installation. Vergib sie nur an Menschen, die du auch zur Administration
  machen würdest.
- Ein hochgeladenes oder kopiertes Modul läuft mit allen Rechten der
  Anwendung, und schon das Hochladen führt seinen Code aus (siehe
  [Module](./modules)). Installiere nur Module, denen du traust.
- Die Adresse der Hintergrundarbeit (`/cron/…`) ist ein Geheimnis; sie lässt
  sich nicht erneuern (siehe
  [Hintergrundarbeit](./#hintergrundarbeit-uber-eine-webadresse)).

## Webspace

Auf Webspace muss `.htaccess` gelten (`AllowOverride All`); sie sperrt von
außen den Zugriff auf `var` (und damit auf die Sicherungen), `vendor`,
`config`, `src` und `core-modules`. Prüfe nach der Installation, dass
`https://deine-domain.example/var/` nicht erreichbar ist.

## Eine Sicherheitslücke melden

Siehe `SECURITY.md` im Repository: Meldungen laufen vertraulich über GitHub.
