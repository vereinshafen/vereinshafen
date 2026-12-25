# Sicherheitsprüfung

Vor dem ersten Release wurde die ganze Anwendung so geprüft, wie ein Angreifer
sie ansehen würde: durch Lesen des Codes und durch Versuche gegen eine laufende
Installation. Diese Seite hält fest, was geprüft wurde, was sich als sicher
erwies und was gefunden und behoben wurde. Wie du eine Lücke meldest, steht in
`SECURITY.md` im Repository.

## Was geprüft wurde

- Anmeldung, Passwort vergessen, Einladungen, Sitzungen und die Anmeldung
  auf der Update-Seite
- Rechte und Bereiche, das Vergeben und Entziehen von Rollen
- Uploads (Belege, Module, Importdateien), Sicherung und Wiederherstellung
- die öffentlichen Adressen (Hintergrundarbeit, Einrichtung, Update-Seite)
- Formulare gegen gefälschte Anfragen, Weiterleitungen, die Köpfe der
  Antworten und das HTML in Mails
- die eingesetzten Bibliotheken und ihre Lizenzen

## Was sich als sicher erwies

- Einladungs-, Rücksetz- und Bestätigungslinks sind 32 zufällige Bytes, werden
  nur als Hash gespeichert, laufen ab und lassen sich einmal verwenden; sie
  werden aus `APP_URL` gebaut, nie aus dem Host-Kopf der Anfrage. „Passwort
  vergessen“ antwortet für bekannte und unbekannte Adressen gleich.
- Eine Passwortänderung verlangt das alte Passwort und beendet die anderen
  Sitzungen; die Sitzung wird bei der Anmeldung erneuert, endet nach zwei
  Stunden Ruhe, und das Cookie ist `HttpOnly` und `SameSite=Lax`.
- Das Ziel nach der Anmeldung nimmt keine fremde Adresse an.
- Jede Route verlangt eine Anmeldung, außer wenige ausdrücklich öffentliche;
  jede Seite, jede Live-Komponente, jeder Export und jeder Zugriff über eine
  Id prüft das Recht und den Bereich.
- Jede Anfrage, die etwas ändert, ist gegen gefälschte Anfragen geschützt; die
  Live-Komponenten verlangen einen Kopf, den fremde Seiten nicht senden
  dürfen.
- Hochgeladene Belege werden nach ihrem Inhalt erkannt, außerhalb des
  öffentlichen Ordners unter zufälligem Namen gespeichert und nur als
  Download ausgeliefert. Das ZIP eines Moduls wird vor dem Entpacken auf
  gefährliche Namen und Größe geprüft.
- Importdateien (camt, PayPal) laden keine externen Entitäten oder Dateien; Excel-Exporte
  schreiben Zellen nie als Formel.
- Die Adresse der Hintergrundarbeit enthält 256 zufällige Bit und wird
  zeitkonstant verglichen; ein Brute-Force-Versuch ist nicht durchführbar.
- Mail-Vorschauen laufen in einem `iframe` ohne Skripte, das Logo wird nur
  nach seinem Inhalt (PNG, JPEG) angenommen.
- Die Notfalldateien setzen kein Passwort zurück.
- Die Seiten vor dem Kern (Einrichtung, Schema-Schritt, Update-Seite, Modullauf,
  Wartungsseite) wurden bis zum Ende gelesen: Sie nehmen aus der Anfrage nur
  Pfad, Methode und die Felder der Einrichtung, rufen keine Shell auf und geben
  jeden Wert maskiert aus; die Weiterleitungen gehen an feste Ziele oder an
  einen Pfad der Installation.
- Die XML-Leser (camt, PayPal) laden keine externen Entitäten, kein externes
  DTD und nichts über das Netz; eine Datei mit Dokumenttyp-Deklaration weist
  der Import ab.
- Das Archivlesen der Sicherung weist Namen mit `..`, absolute Namen, NUL-Bytes
  und jeden Eintragstyp außer Datei und Ordner ab, auch über die Erweiterungen
  `pax` und das `ustar`-Präfix.

## Behobene Funde

Jede Korrektur hat einen Test, der ohne sie scheitert, außer der Härtung der PDF-Auszüge und dem Hinweis zum Hochladen von Modulen; für beide gibt es bewusst keinen Test.

| Fund | Folge | Korrektur |
| --- | --- | --- |
| Die Anmeldesperre ließ sich mit gleichzeitigen Anfragen umgehen | Mehr als 5 Passwortversuche in 15 Minuten | Die Zähler arbeiten unter einer Sperre der Datenbank (Anmeldung, Mitglieder, „Passwort vergessen“) |
| Die Anmeldedauer verriet, ob eine Adresse ein Konto hat | Ein Angreifer konnte Adressen von Konten erraten | Bei unbekannter Adresse prüft die Anmeldung ein Passwort gegen einen festen Hash, sodass beide Fälle gleich lang dauern |
| Die Update-Seite zählte Fehlversuche je eingegebenem Namen | Unbegrenzt viele Passwortversuche für die Administration durch wechselnde Namen | Die Zähler gelten je Client-Adresse und für die Administration, unter einer Dateisperre; hinter einem Proxy zählt die Adresse nach `TRUSTED_PROXIES` |
| Der Cookie der Update-Seite war hinter einem HTTPS-Proxy nicht „secure“ | Das Cookie konnte über HTTP gesendet werden | Es ist „secure“, sobald `APP_URL` mit `https` beginnt |
| Die Weiterleitung der Übernahme-Seite nahm die Adresse der Anfrage | Offene Weiterleitung auf fremde Seiten | Sie geht nur an einen Pfad der eigenen Installation |
| „Passwort vergessen“ ließ sich auf MariaDB mit Schreibvarianten einer Adresse wiederholen und je Adresse ohne Grenze an viele Konten senden | Mail-Flut gegen ein Konto oder von einer Adresse aus | Das Limit gilt je gefundenem Konto und zusätzlich je Client-Adresse |
| Offene Einladungs- und Rücksetzlinks überlebten die Änderung der Adresse eines Mitglieds | Ein Link an eine alte Adresse blieb gültig | Mit der Adresse enden alle offenen Links des Mitglieds |
| Eine Rolle ließ sich auf der Seite eines anderen Mitglieds entziehen | Verwirrung, versehentliches Entziehen | Entziehen geht nur auf der Seite des Mitglieds, dem die Rolle gehört |
| Wer Rollen nur für einen Bereich vergeben darf, bekam Rollen angeboten, die auch Rechte ohne Bereich tragen | Diese Rechte wurden damit überall vergeben | Solche Rollen werden nicht mehr angeboten |
| Die fünf starken Rechte (Module, Rollen, Sicherung, E-Mail, Mitglieder bearbeiten) waren nicht als solche gekennzeichnet | Eine Rolle gab unbemerkt die Kontrolle über die Installation | Die Rollenmaske und das Benutzerhandbuch warnen; Bereiche schützen vor diesen Rechten nicht |
| Wer Mitglieder bearbeiten darf, konnte die Adresse eines Mitglieds ändern, ohne dass jemand es erfuhr | Mit „Passwort vergessen“ ließ sich das Konto übernehmen | Die alte Adresse bekommt sofort eine Mail mit der neuen Adresse; die Rollenmaske warnt bei „Mitglieder bearbeiten“, das Benutzerhandbuch nennt die Folge |
| Wer „E-Mail verwalten“ hatte, konnte in der Mailliste Anmeldelinks lesen | Einladungen und Rücksetzlinks anderer Konten ließen sich benutzen | Der Text einer Mail mit Anmeldelink erscheint nie, nur ein Hinweis; Module markieren ihre Vorlagen mit `confidential` |
| Es gab keine Regel für Skripte | Ein eingeschleustes Skript hätte auf jeder Seite laufen können | Skripte laufen nur mit dem Schlüssel der Seite, Ereignisattribute nie; ein Modul nennt fremde Server in seiner `composer.json`, die Modulseite zeigt sie |
| Eine Wiederherstellung entpackte jedes Archivteil ohne Obergrenze | Ein kleines manipuliertes Archiv erschöpfte den Speicher | Das Entpacken geschieht in kleinen Stücken und bricht bei einem Teil über der üblichen Größe ab |
| Eine Wiederherstellung schrieb Dateien an Orte, die eine Sicherung nie füllt | Ein manipuliertes Archiv konnte Dateien in Ordner legen, die eine Sicherung nie enthält | Die Prüfung vor dem Schreiben weist solche Pfade ab, auch mit `./` davor |
| Die Antworten trugen keine Schutzköpfe und nannten die PHP-Version | Seiten ließen sich in fremde Seiten einbetten; unnötige Information | Jede Seite sendet Rahmenschutz (`X-Frame-Options`, `frame-ancestors`), `nosniff` und `Referrer-Policy`, über HTTPS auch `Strict-Transport-Security`; die PHP-Version wird nicht genannt |
| Für Browser ohne Import-Map-Unterstützung wurde ein Skript von einem fremden Server geladen | Fremder Code auf jeder Seite | Das Polyfill ist abgeschaltet; ebenso der ungenutzte Hot-Reload-Block |
| Der HTML-Reiniger für Mails ließ `id`-Attribute stehen | Mail-Texte konnten Elemente der Seite überlagern | `id` wird beim Speichern und Senden entfernt |
| Das Cookie der Sitzung war hinter einem HTTPS-Proxy ohne `TRUSTED_PROXIES` nicht „secure“ | Das Cookie konnte über HTTP gesendet werden | Allein `APP_URL` entscheidet: beginnt sie mit `https://`, ist das Cookie „secure“ |
| Die Weiterleitung der Update-Seite nahm die Adresse der Anfrage | Offene Weiterleitung auf fremde Seiten | `FrontDoor::localPath()` liefert nur einen Pfad der eigenen Installation (ein Schrägstrich am Anfang, Rückstriche als Schrägstriche, keine Steuerzeichen) |
| Eine camt-Datei mit Dokumenttyp-Deklaration (DOCTYPE) konnte die Bibliothek mit aufgeblähten Entitäten belasten | Speicher und Rechenzeit der Installation erschöpft | Der Import weist die Datei als nicht lesbar ab, bevor sie gelesen wird |
| Eine abgeschnittene Sicherung (unterbrochener Download oder Kopie) galt als vollständig | Die Wiederherstellung leerte Tabellen und stellte nur einen Teil wieder her | Endet das Archiv in einem Eintrag oder einem Kopf, oder ist eine Größenangabe nicht oktal, weist die Wiederherstellung es ab; eine neue Sicherung nennt am Ende die Zahl ihrer Einträge, sodass auch ein Schnitt zwischen zwei Einträgen abgewiesen wird (ältere Sicherungen: siehe unten) |
| Die Vorschau eines hochgeladenen Kontoauszugs blieb nach dem Verlust des Rechts „Buchungen erfassen“ im Bereich des Kontos abrufbar | Wer das Recht verloren hatte, sah die Umsätze weiter, bis die Vorschau ablief | Die Vorschau, ihre Bausteine, „Importieren“ und „Abbrechen“ prüfen das Recht bei jedem Aufruf und antworten wie bei einem fremden Upload (404) |
| Datensätze eines anderen Bereichs waren über Buchungen, Belege, Import, Listen-Export und Rollenvergabe erreichbar | Ein Konto mit Recht nur für einen Bereich sah oder änderte Fremdes | Jede Prüfung geht über die Rechte- und Bereichsprüfung der Finanzen; ein Datensatz eines anderen Bereichs wird wie ein fehlender beantwortet (404) oder verweigert (403) |
| Zusammengesetzter Abfragetext, direkte Lesezugriffe auf die Umgebung und `source(...)` mit `raw` für Icons konnten entstehen, ohne dass der Bau es bemerkte | Ein künftiger Fehler hätte Code einschleusen können | Drei Regeln des Baus (siehe [Regeln des Baus gegen eingeschleusten Code](./#regeln-des-baus-gegen-eingeschleusten-code)); die Stellen sind umgeschrieben oder mit Begründung ausgenommen |
| PDF-Auszüge erlaubten JavaScript im PDF | Härtung | Es ist abgeschaltet |
| Das Hochladen eines Moduls führt Code des Moduls aus, auch wenn das Archiv abgewiesen wird | Wer das Recht hat, bringt Code auf den Server | Beabsichtigt, weil der Inhaber das Modul ohnehin einschalten darf; Modulseite, Betriebs- und Benutzerhandbuch sagen es offen |

Mit den Funden kamen die Aktualisierungen von Twig und OpenSpout, die
Prüfung der Bibliotheken bei jedem Bau und die Liste der mitgelieferten
Bibliotheken (siehe das [Entwicklerhandbuch](./#sicherheitsprufungen-und-bibliotheksliste)).

## Bekanntes und bewusst Hingenommenes

Die Adresse der Hintergrundarbeit (`/cron/…`) lässt sich nicht erneuern. Wer
sie kennt (aus der Cron-Einstellung des Hosters, einem externen Dienst oder
einem Logbuch), kann Hintergrundläufe anstoßen. Die Folge ist klein: Es läuft
höchstens ein Lauf zugleich, er erledigt nur fällige Arbeit, und die Antwort
verrät nichts. Die Adresse ändert sich nur, wenn sich `APP_SECRET` ändert.
Behandle sie als Geheimnis.

Solange keine Administration existiert, kann jeder, der die Adresse einer
frischen Installation kennt, sie übernehmen: eigene Administration anlegen und
durch das Hochladen eines Moduls Code auf dem Server ausführen. Das ist
hingenommen, weil die Einrichtung offen sein muss, bis jemand sie abschließt.
Der Schutz ist eine Anleitung: Richte die Installation direkt nach dem Start
ein und gib die Adresse vorher nicht weiter (siehe
[Direkt nach dem Start einrichten](../operation/safe-operation#direkt-nach-dem-start-einrichten)).
Hat eine fremde Person die Administration angelegt, beginne mit einer leeren
Installation neu.

Das Risiko einer abgeschnittenen Sicherung ist für neue Sicherungen
geschlossen: Sie nennen die Zahl ihrer Einträge, und die Wiederherstellung
weist jede unvollständige Datei ab, bevor sie etwas schreibt. Es bleibt für
ältere Sicherungen: Ein Schnitt genau zwischen zwei Einträgen wird in ihnen
nicht erkannt. Prüfe eine kopierte oder heruntergeladene ältere Sicherung vor
der Wiederherstellung auf ihre Größe oder Prüfsumme.

Während eine Wiederherstellung läuft, beantwortet ihr Fortsetzungsschritt
auch Anfragen ohne Anmeldung. Wer die Adresse kennt, kann den Lauf
weiterschieben, nicht lenken: Er geht so weiter, wie er ohnehin ginge. Das
Risiko gleicht der offenen Einrichtung; den Lauf an eine Sitzung zu binden,
könnte eine Wiederherstellung festhängen lassen.

Anfragen der Live-Komponenten tragen kein Token. Ihr Schutz vor gefälschten
Anfragen ist der Kopf `X-Requested-With`, den eine fremde Seite ohne Vorabfrage
(Preflight) nicht senden darf und den Vereinshafen nicht freigibt, dazu POST
für Aktionen und `SameSite=Lax` am Cookie der Sitzung. Es gibt keine Prüfung
von `Origin` oder `Referer`. Der Schutz hält, solange keine Cross-Origin-Freigabe
(CORS) für diese Adressen eingerichtet wird und keine andere Seite derselben
Herkunft Skript ausführen kann.

Die Einrichtung vor der Installation ist ohne Anmeldung offen. Wer die Adresse
erreicht, wählt Rechner und Port der Datenbank, zu der sich der Server
verbindet, und sieht die Fehlermeldung (das Passwort ist maskiert); so lassen
sich Rechner und Ports im internen Netz abtasten. Zwei gleichzeitige
Absendungen des Formulars können sich überholen; die zuletzt geschriebene
Konfiguration gilt. Richte die Installation darum direkt nach dem Start ein.

Legt jemand mit Dateizugriff auf das Datenverzeichnis einen symbolischen Link in
den Ordner der Wiederherstellung, listet die Wiederherstellung die Zieldatei
auf und stellt sie wieder her; der Inhalt wird wie jedes Archiv geprüft. Wer
das kann, kommt ohnehin an die Daten.
