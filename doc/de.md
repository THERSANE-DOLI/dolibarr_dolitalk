# DoliTalk

Nachrichten zwischen den Benutzern von Dolibarr, so einfach wie eine Nachrichten-App auf dem Telefon.

## Was diese Version kann

- **Verlauf der Karte**: auf jeder Karte (Geschäftspartner, Angebot, Auftrag, Rechnung, Produkt, Projekt...) öffnet eine Schaltfläche unten links den Gesprächsverlauf dieser Karte. Kollegen schreiben dort, um über das Objekt zu sprechen.
- Eingabe sendet, Umschalt + Eingabe geht in die nächste Zeile. Links werden anklickbar.
- Jeder kann seine eigenen Nachrichten ändern oder löschen (Nachricht überfahren). Eine gelöschte Nachricht hinterlässt « Nachricht gelöscht ».
- Die Zahl der ungelesenen Nachrichten des Verlaufs steht auf der Schaltfläche.
- Der Administrator kann die Verläufe der Karten deaktivieren (Einrichtung des Moduls, « Verläufe der Karten »), um DoliTalk den Gesprächen unter Kollegen vorzubehalten.

Direktnachrichten, Gruppen und die Blase auf jeder Seite kommen mit den nächsten Versionen.

## Berechtigungen

Standardmäßig wird keine Berechtigung vergeben. Erteilen Sie sie pro Benutzer oder Benutzergruppe:

- **Verläufe der Karten nutzen**: den Verlauf der Karten lesen und schreiben, die der Benutzer öffnen kann.
- **Nachrichten nutzen**, **Gruppen erstellen**, **Alle Gruppen verwalten**: für Direktnachrichten und Gruppen (nächste Versionen).

Ein mit einem Geschäftspartner verknüpfter Benutzer (Kunden- oder Lieferantenkonto) hat nie Zugang, auch nicht mit einer angekreuzten Berechtigung. Das Recht, die Karte zu lesen, wird bei jedem Aufruf geprüft.

## Datenschutz

- Nur Text: nichts wird als HTML gelesen.
- Nachrichten bleiben in der Datenbank von Dolibarr. Der Echtzeitdienst überträgt nur Nummern, nie den Text.
- Ein Administrator hat keine Ansicht, um die Nachrichten der anderen zu lesen.

## Echtzeit

Mit dem Modul **Echtzeit** (Modus Schnell oder Sofort) erscheinen neue Nachrichten sofort. Ohne es wird ein offener Verlauf alle 20 Sekunden und die Zahl der ungelesenen Nachrichten jede Minute aktualisiert.

## Voraussetzungen

Dolibarr 24 oder höher, oder Dolibarr 18 bis 23 mit dem Modul BackportDolContext.
