# Anwenderhandbuch

Nach der [Installation](../betrieb/installation.md) öffnest du Vereinshafen im
Browser. Die Adresse `/` zeigt das Dashboard: die Überschrift, einen Willkommenstext
und das Logo.

- Oben läuft eine Leiste mit dem Namen der Anwendung, daneben steht das Menü.
- Auf einem Telefon bleibt nur die Leiste. Ihre Schaltfläche öffnet das Menü über
  der Seite; ein Tipp außerhalb schließt es wieder.
- Hell oder dunkel folgt der Einstellung deines Geräts.

## Module

Im Menü öffnet der Eintrag „Module“ die Seite `/modules`. Sie zeigt jedes
installierte Modul mit Kennung, Version, Beschreibung und Zustand
(„Eingeschaltet“ oder „Ausgeschaltet“).

- **Einschalten, Ausschalten:** Die Schaltfläche neben dem Modul wechselt den
  Zustand. Ein ausgeschaltetes Modul zeigt keine Seiten und keine Menüeinträge.
- **Hochladen:** Im Kasten „Modul hochladen“ wählst du eine ZIP-Datei (bis 20 MB)
  und klickst „Hochladen“. Ein neues Modul kommt ausgeschaltet an; schalte es
  dann ein. Lädst du ein Modul hoch, das schon da ist, ersetzt die neue Version den
  alten Ordner; der Zustand bleibt. Sie gilt ab der nächsten Anfrage.
- **Passt nicht:** Ein Modul, das nicht zur installierten Vereinshafen-Version
  passt oder keine Version nennt, lässt sich nicht einschalten. Statt der
  Schaltfläche steht der Grund da, z. B. „Das Modul braucht Vereinshafen ^2.0,
  installiert ist 0.1.0.“ War es schon eingeschaltet, etwa vor einer neuen
  Version, gilt es als ausgeschaltet und wird nicht geladen; der Grund steht da,
  und „Ausschalten“ nimmt es aus der Liste der eingeschalteten Module.
- **Abgelehnter Upload:** Die Seite nennt den Grund in einem Satz: keine
  ZIP-Datei, nicht genau ein Modulordner in der ZIP-Datei, ein Pfad, der aus dem
  Ordner hinausführt, eine unbrauchbare `composer.json` oder eine Datei, die
  größer ist, als der Server annimmt. Auf dem Server ändert sich dabei nichts.
- **Übersprungene Ordner:** Ein Ordner im Modulverzeichnis, der kein brauchbares
  Modul ist, steht unter „Übersprungene Ordner“ mit dem Grund.

Mehr kann die Anwendung in diesem Stand noch nicht.
