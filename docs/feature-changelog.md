# v4.5.0
**Anmeldung und Sicherheit:**
* StuFis folgt nun der reorganisierten StuMV-API. Die OAuth-geschützten Endpunkte für Nutzerprofil, Gremien und Gruppen liegen jetzt unter `/api-legacy/*` (der Präfix `/api/*` beherbergt bei StuMV nun eine separate Directory-API). Ohne diese Anpassung schlug die Anmeldung fehl und Gremien-/Gruppenrechte wurden nicht mehr geladen.
* Einheitliche Abmeldung (Single Logout): Ab- und Anmeldung sind nun zwischen StuFis und dem zentralen Login-Dienst (StuMV) gekoppelt. Meldest du dich beim zentralen Dienst ab, wirst du automatisch auch aus StuFis abgemeldet – und meldest du dich in StuFis ab, wirst du auch aus dem zentralen Login-Dienst abgemeldet.
* StuFis erzwingt nun eine strikte Content-Security-Policy (CSP). Dies erschwert Cross-Site-Scripting (XSS) Angriffe deutlich.

**Haushaltsplan:**
* Über der Titelübersicht steht nun eine Suche nach Titelnummer und Titelname. Sie filtert die Anzeige unmittelbar beim Tippen, zeigt zu jedem Treffer die übergeordneten Titelgruppen mit an und findet auch Titel, die gerade eingeklappt sind. Die Suche steht in beiden Reitern („Einnahmen“ und „Ausgaben“) sowie in der Gesamtplan-Ansicht eines Nachtrags zur Verfügung; dort wird ein umbenannter Titel zusätzlich unter seinem bisherigen Namen gefunden.
* Eine Titelgruppe lässt sich jetzt samt allen darunterliegenden Titeln in einem Schritt löschen, statt jeden Titel einzeln von unten nach oben entfernen zu müssen. Vor dem Löschen zeigt ein Dialog alle betroffenen Titel mit Titelnummer, Name und Betrag in ihrer Gliederung sowie die Summe der Planwerte. Wurde auf einen Titel im Zweig bereits gebucht oder ist er in einem Projektposten eingeplant, wird das Löschen abgelehnt und diese Titel werden benannt. In einem Nachtrag wird für jeden Titel des Zweigs eine eigene Streichung angelegt, die sich auch einzeln wieder zurücknehmen lässt.
* Titel und Titelgruppen lassen sich im Plan-Editor jetzt über „Verschieben“ › „Verschieben nach …“ samt allem, was darunter liegt, in eine andere Titelgruppe oder auf die oberste Ebene verschieben. Zur Auswahl stehen nur Gruppen derselben Seite (Einnahmen bzw. Ausgaben), in denen die maximale Verschachtelungstiefe eingehalten bleibt. Die Summen der bisherigen und der neuen Gruppen werden automatisch angepasst; die Titelnummer bleibt unverändert. Das Menü einer Zeile ist dazu neu gegliedert in „Umwandeln“, „Verschieben“, „Kopieren“ und „Löschen“. Ziehen mit der Maus sortiert weiterhin nur innerhalb einer Ebene. Im Nachtrag ist das Verschieben in eine andere Gruppe noch nicht möglich.
* Im Bearbeiten-Menü einer Zeile heißen die Sortier-Aktionen jetzt „Eine Position nach oben“ und „Eine Position nach unten“, damit klar ist, dass sie die Reihenfolge innerhalb derselben Ebene ändern und nicht die Gliederung. Am Anfang bzw. Ende einer Ebene sind sie ausgegraut und nennen beim Überfahren den Grund. Das gilt im Haushaltsplan wie im Nachtrag; dort wird eine geänderte Reihenfolge jetzt auch sofort im Editor angezeigt.
* Überzogene Titel und Titelgruppen sind jetzt direkt in der Titelübersicht erkennbar. „Gebucht“ und „Beschlossen“ werden getrennt gegen den Planwert geprüft (bei Titelgruppen die Summen gegen die Summe der Planwerte) und über einer Warnschwelle gelb, über einer kritischen Schwelle rot markiert, jeweils mit Warnsymbol; die Prozentangabe erscheint beim Überfahren und für Screenreader. Die Schwellen (Standard 100 % und 150 %) lassen sich in den Einstellungen für die Instanz festlegen und gelten auch für die Auslastungsanzeige der Titel-Detailansicht; dort markieren Linien im Balken 100 % und die kritische Schwelle. Ob Ausgaben- und Einnahmetitel markiert werden, lässt sich getrennt einstellen (Standard: nur Ausgaben). Das Buchen wird dadurch nicht eingeschränkt.
* Die Kennzahlen über der Titelübersicht zeigen jetzt neben dem Plan auch, was gebucht und was beschlossen ist. Einnahmen und Ausgaben haben je eine Karte mit dem Auslastungsbalken aus der Titel-Detailansicht, dem noch offenen bzw. verfügbaren Betrag und dem Plan als Summenzeile; Überziehungen werden mit denselben Warnschwellen markiert wie in der Titelübersicht. Eingebundene Pläne fließen in alle Werte ein.
* Im Haushaltsplan-Editor gibt es den neuen Reiter „Saldo“. Dort lässt sich ein geschätzter Anfangsbestand (erwartete Rücklagen aus dem Vorjahr) hinterlegen, und es wird das geplante Haushaltsergebnis aus Anfangsbestand, Einnahmen und Ausgaben angezeigt. Außerdem lassen sich die Konten und Kassen auswählen, die zum Plan gehören; zu jedem Konto steht der Kontostand zum Beginn des Haushaltsjahres (bzw. der heutige, solange das Haushaltsjahr noch nicht begonnen hat).
* In der Ansicht des Haushaltsplans heißt die dritte Kennzahlen-Karte jetzt „Haushaltsergebnis“ und ist wie die Karten für Einnahmen und Ausgaben aufgebaut. Oben steht der Anfangsbestand: der tatsächliche, also der Kontostand der ausgewählten Konten zu Beginn des Haushaltsjahres (aufgeschlüsselt nach Konten), sobald er feststeht, vorher die Schätzung. „Gebucht“ und „Beschlossen“ zeigen jeweils Einnahmen minus Ausgaben; das neue „Aktuelle Ergebnis“ rechnet den Anfangsbestand zu den gebuchten Beträgen hinzu. Das „Geplante Ergebnis“ geht wie im Editor vom geschätzten Anfangsbestand aus. Geschätzte Werte sind mit „≈“ gekennzeichnet; ein Hinweis beim Überfahren erklärt sie. Ist noch kein Anfangsbestand hinterlegt, gelangen Haushaltsverantwortliche über einen Link mit Zahnrad direkt in den Editor.
* Anfangsbestand und Konten bleiben in jedem Status änderbar: Die neue Aktion „Optionen“ in der Ansicht öffnet den Editor direkt auf dem Reiter „Saldo“; ist der Plan bereits genehmigt, sind die übrigen Reiter und Felder dort ausgegraut. Beim Duplizieren eines Plans wird die Kontenauswahl übernommen, die Schätzung nicht. Ein ungültiger Betrag wird mit einer Fehlermeldung abgelehnt, statt als 0 € gespeichert zu werden.
* Beim Wechsel in einen weiter fortgeschrittenen Status werden die Titel nun geprüft. Eine doppelt vergebene Titelnummer, ein leerer Titelname oder ein negativer Betrag verhindern den Statuswechsel und werden benannt, statt erst später Folgefehler zu verursachen. Bei einem Nachtrag wird die Titelnummer zusätzlich gegen den Ursprungsplan geprüft, damit keine Dopplung entsteht, die erst beim Wirksamwerden auffällt. Schritte zurück bleiben immer möglich.
* Beschluss-, Genehmigungs- und Aktivierungsdatum werden nun direkt im Dialog des Statuswechsels erfasst – also in dem Moment, in dem das jeweilige Datum entsteht – statt losgelöst davon im Bearbeiten-Formular. Die Angabe bleibt optional, und die Daten sind in der Plan-Ansicht weiterhin sichtbar.
* Ein Plan kann nur noch gelöscht werden, solange er bearbeitbar ist (Entwurf oder Beschlossen); ab „Genehmigt“ ist er ein verbindliches Dokument. Der Löschen-Dialog zeigt die nötigen Bedingungen nun als Prüfliste und gibt den Knopf erst frei, wenn alle erfüllt sind.

**Nachtragshaushaltsplan:**
* Zu einem genehmigten oder aktiven Haushaltsplan kann jetzt ein Nachtrag erstellt werden, der Titel ändert, hinzufügt oder streicht, ohne den laufenden Plan direkt zu verändern. Der Nachtrag durchläuft denselben Freigabe-Workflow wie ein Haushaltsplan und wird erst mit seiner Aktivierung (sofort oder zu einem geplanten Aktivierungsdatum) im Hauptplan wirksam; bereits gebuchte Titel bleiben dabei unter derselben ID erhalten. Ein Nachtrag kann optional eine eigene Bezeichnung erhalten (z. B. für Sitzungsvorlagen); ohne Angabe wird ersatzweise das Erstellungsdatum angezeigt.
* Die Ansicht eines Nachtrags lässt sich nun zwischen zwei Darstellungen umschalten: „Nur Änderungen“ (die bisherige Liste der geänderten Titel mit Vorher/Nachher und Begründung) und „Gesamtplan“ – der vollständige Hauptplan mit den Änderungen des Nachtrags an Ort und Stelle, farblich markiert als neu, geändert oder gestrichen und mit den Spalten „Bisheriger Haushalt“, „Neuer Haushalt“ und Differenz je Titel, Gruppe und Gesamtsumme; ein Info-Symbol an jeder Spalte erklärt, welcher Stand jeweils gemeint ist. Die Reiter „Einnahmen“ und „Ausgaben“ zeigen dabei, wie viele Titel der Nachtrag auf der jeweiligen Seite betrifft.
* Wird ein Haushaltsplan abgeschlossen, werden seine wirksamen Nachträge automatisch mit abgeschlossen; wird er wieder aktiviert, kommen sie ebenfalls zurück. Ein Nachtrag lässt sich zwischen „Aktiv“ und „Abgeschlossen“ nicht mehr einzeln verschieben, sodass er nicht mehr aus dem Takt seines Ursprungsplans geraten kann.

**Haushaltstitel:**
* In der Detailansicht eines Titels ist jetzt zu sehen, ob und durch welche Nachträge er geändert wird – jeweils mit Art der Änderung, Status des Nachtrags und der hinterlegten Begründung. Da mehrere Nachträge parallel in Arbeit sein dürfen, werden alle betroffenen gleichzeitig aufgeführt. Zusätzlich wird nun benannt, was der jeweilige Nachtrag mit dem Titel macht: jedes geänderte Feld mit Wert vorher und nachher, bei einer Streichung der bisherige Betrag, dazu das Datum, zu dem der Nachtrag wirksam wird.

**Buchungen:**
* In der Buchungsansicht eines Kontoumsatzes und in der Buchungshistorie führt der Haushaltstitel nun zur neuen Titel-Detailansicht statt zur alten HHP-Seite.

**DATEV-Export:**
* Der Export ist nun direkt aus der Ansicht eines Haushaltsplans heraus erreichbar.
* Die Auswahlliste der Haushaltspläne zeigt nun HHP-Nummer, Organisation und Haushaltsjahr, sodass Pläne derselben Organisation eindeutig unterscheidbar sind.

**Abrechnungen:**
* Am Upload-Feld für Belege steht jetzt, welches Format (PDF) und welche Dateigröße erlaubt sind; der Datei-Dialog bietet nur noch PDFs an. Eine zu große oder falsche Datei wird schon beim Auswählen mit einer verständlichen Meldung abgelehnt, statt erst nach dem Hochladen eine technische Fehlerseite anzuzeigen. Sind mehrere Belege zusammen zu groß für ein Speichern, erscheint ebenfalls ein Hinweis, was zu tun ist. Eine zu große Datei an einem neuen Beleg wird nicht mehr stillschweigend weggelassen.

**Betrieb der Instanz:**
* Die maximale Größe eines Belegs lässt sich in den Einstellungen („Maximale Größe eines Belegs in Abrechnungen“) je Instanz festlegen (Standard: 12 MB, höchstens 40 MB). Liegen die PHP-Einstellungen `upload_max_filesize` bzw. `post_max_size` der Instanz darunter, gelten diese. Die PHP-Einstellungen der Instanz (Upload-Grenzen 40 MB pro Datei und 100 MB pro Speichern-Aktion, 256 MB `memory_limit`, Härtung) liegen jetzt als `bin/php.ini.example` im Projekt; der neue Befehl `stufis-php-ini` installiert sie als `php.ini` im `fastcgi-ssl`-Ordner der Domain, und `stufis-setup` sowie `stufis-update` tun das automatisch mit. Eine bisher von Hand gepflegte `php.ini` dort wird dabei ersetzt (mit Sicherungskopie). Details unter „Upload limits“ in `docs/hostsharing-installation.md`.
* Der Pfad der StuMV-API ist über die neue Variable `STUMV_API_PATH` (Standard: `api-legacy`) konfigurierbar.
* Die nirgends genutzte Funktion „alle verfügbaren Gremien" (`allCommittees`) wurde aus allen Auth-Providern entfernt. Für OIDC entfallen dadurch der Scope-Bestandteil `all-committees` sowie die Variable `OIDC_ATTRIBUTE_ALL_COMMITTEES`.
* Die Betragsspalten `budget_item.value` und `konto.saldo` fassen nun wie alle anderen Geldbeträge bis 9.999.999.999,99 € (vorher 99.999.999,99 €). Die Migration läuft beim Update automatisch mit.

---

# v4.4.2
* Projektbeschreibungen und Nachrichten werden nun mit der vollständigen Formatierung des Editors angezeigt (Aufzählungen, nummerierte Listen, Überschriften, Links, Fett-/Kursivschrift). Zuvor gingen z. B. Listen in der Ansicht verloren, obwohl sie korrekt gespeichert waren.
* Ältere, noch als reiner Text gespeicherte Projektbeschreibungen behalten beim Anzeigen und erneuten Bearbeiten ihre Zeilenumbrüche und werden automatisch ins neue Format übernommen.
* Projektanhänge können nun direkt über einen Download-Knopf je Datei heruntergeladen werden (bisher wurden sie nur im Browser geöffnet).
* Projektanhänge: Neben PDF und Tabellen (xlsx, ods) können nun auch Bilder (jpg, png), Word-/Writer-Dokumente (docx, odt) sowie Präsentationen (pptx, odp) hochgeladen werden – so muss nicht mehr alles vorab in PDF umgewandelt werden.
* Hochgeladene Projektanhänge werden strenger geprüft: Der tatsächliche Dateiinhalt muss zur Dateiendung passen, und Dateien mit eingebetteten Makros werden abgelehnt – das verhindert getarnte oder potenziell schädliche Uploads.

---

# v4.4.1
* Im Menü Buchungen werden Abrechnungen nun ebenso wie Konto- und Kassenumsätze nur im jeweiligen Jahr angezeigt, da diese durch ihre Projekte bereits an ein Haushaltsjahr gebunden sind.
* PDFs können wieder in Projekte hochgeladen werden.
* Der Freitext in der Rechtsgrundlage wird wieder gespeichert.
* Der Projektzeitraum darf jetzt auch nur einen Tag lang sein.
* Die Anzeige von Daten wurde im gesamten System nun einheitlich auf DD.MM.YYYY geändert.
* Optische Verbesserung der Kontoauszüge
* CAMT-Import: Kontoauszüge können nun auch im CAMT-Format (camt.052/053) hochgeladen werden – ohne Spaltenzuordnung und mit automatischer IBAN- und Saldo-Prüfung. CAMT wird gegenüber CSV empfohlen.
* Beim Buchen von Vorgängen erscheint nun eine verständliche Meldung, wenn kein Vorgang ausgewählt wurde, Textfelder fehlen oder ein Posten keinen gültigen Haushaltstitel hat – statt eines Fehlers.
* Die Detailansicht eines Konto- bzw. Kassenumsatzes funktioniert nun auch dann, wenn eine zugehörige Buchung keiner Abrechnung zugeordnet ist (z. B. Einnahmen oder Umbuchungen).
* Anmeldung: Eine abgelaufene oder ungültige Login-Sitzung führt nun zu einer automatischen, erneuten Anmeldung statt zu einer Fehlerseite.
* Verschiedene Stabilitätsverbesserungen, u. a. bei der Anzeige von Profilbildern ohne hinterlegte Nutzer:in.
* Beleg-PDF: Hochgeladene Beleg-Dateien werden wieder vollständig in die erzeugte Beleg-PDF eingefügt. Belege ohne hinterlegte Datei führen nicht mehr zu einem Fehler, sondern erzeugen wie gewohnt nur das Deckblatt zum Antackern des Originals.
* Einstellungen: Die systemweite Konfiguration kann nun direkt im Browser bearbeitet werden (zuvor nur lesbar). Die Seite ist über das Zahnrad-Symbol erreichbar und nur für Administrator:innen zugänglich.
* Projektbeschreibung: Die konfigurierte Mindest- und Maximallänge wird jetzt tatsächlich geprüft. Gezählt werden nur die sichtbaren Zeichen (HTML wird ignoriert); eine Maximallänge von -1 hebt die Obergrenze auf (Standard), eine Mindestlänge von 0 die Untergrenze.

---

# v4.4.0
**Projekt/Antrag**
* Vollständige Überarbeitung des Formulars und des Chats
* In Projekten können nun Dateien angehangen werden
* Wenn ein:e Nutzer:in keine Organisation zugewiesen hat, gibt es nun eine Standardorganisation
* Verbesserte Validierung der Formularfelder
* Löschung von Projektposten nur noch möglich, wenn keine Abrechnung damit verknüpft ist und es nicht der einzige Posten im Projekt ist
* Knopf zum automatischen Hinzufügen der Umsatzsteuer-Posten
* Neue Statusanzeigen
* Finanzverantwortliche können bereits vor dem Genehmigt-Status den Posten Haushaltstitel zuordnen

**Abrechnungen**
* Fehler mit dem Chrome-Browser, bei dem in der Abrechnung bei der Auswahl von Projektposten, diese doppelt angezeigt wurden.
* Abrechnung kann nun fehlerfrei bearbeitet werden, auch wenn es bereits einmal im Status "Bezahlt" war
* * Das Belegdatum ist bei Belegen in Abrechnungen nun ein Pflichtfeld

**CSV-Import**
* modernere Oberfläche, bessere Fehlermeldungen und zuverlässigeres Verhalten beim erneuten Hochladen
* nun für alle Finanzverantwortlichen möglich
* Abrechnungen werden automatisch auf bezahlt gesetzt, wenn Sie im Verwendungszweck vom Import erwähnt werden, 
    * auch wenn diese noch nicht im Status "angewiesen" sind, sondern nur erst im Status "genehmigt"
* verschiedene Fixes

**Buchungen und Haushaltsplan**
* Button "Gebucht" in der Abrechnung nicht mehr klickbar, da die Abrechnung dadurch nur im Nirvana verschwunden ist.
* Stornieren Knopf wurde aus der Buchungsliste entfernt, da nicht funktionsfähig
* Neue Haushaltstitel zu systematischen Erfassung der Umsatzsteuer hinzugefügt

**Steuern**
* Hinzufügen von standardisierten Haushaltstiteln für die Umsatzsteuer im Haushaltsplan mit einem Klick
* Hinzufügen von Umsatzsteuerposten im Projekt mit einem Klick direkt mit den entsprechenden Haushaltstitlen

**DATEV-Export**
* Neuer DATEV-Export: Buchungen eines Haushaltsplans können als DATEV-Exportdatei heruntergeladen werden
* Auswahl von Zeitraum und Stichtag (Buchungsdatum, Erstelldatum der Abrechnung, frühestes Beleg- oder Zahlungsdatum)
* Optionaler Export der zugehörigen Belege als PDF
* Vorschau, welche Auslagen exportiert werden

**Weitere Fixes**
* Ausgewähltes Haushaltsjahr wird nun tabübergreifend gespeichert
* Vereinheitlichung von Begriffen und Erweiterung der Lokalisierung
* Verschiedene technische und optische Anpassungen, Verbesserungen und Updates
* Update auf Laravel 12 und Livewire 4
---

# v4.3.2
* **Brotkrumen wurden hinzugefügt:** Es ist nun links oben ersichtlich, wo du dich innerhalb StuFiS befindest und kannst schneller innerhalb der Struktur die Seite wechseln. Der Projekt-Button ist nun nach rechts oben gewandert.
* **Testverbesserungen**
* **Verschiedene Fehlerbehebungen**

---

# v4.3.1
* Profilbilder können aus dem SSO übernommen werden
* Routen wurden repariert, die zuvor dazu geführt haben, dass der automatische Bankeinzug auf die falsche Seite weitergeleitet hat.
* Ältere nicht genutzte Dienste wurden entfernt.

---

# v4.3.0

### Bankgeschäfte und Transaktionen
* **Neues Formular für Bankkonten:** Ein brandneues Formular zum Anlegen von Bankkonten wurde hinzugefügt.
* **Detailansicht für Banktransaktionen:** Eine Detailansicht für Banktransaktionen wurde implementiert und überall verlinkt.

### Änderungsprotokoll im StuFis
* Links unten bei der Versionsnummer ist dieses Dokument zu finden
* Hinweis für Nutzer:innen über neue Updates

### Allgemeine Verbesserungen und Fehlerbehebungen
* **Neue Standardschriftart (Inter):** Die Standardschriftart der Anwendung wurde von Open Sans zu Inter geändert, mit verbesserten Schriftstärken und variabler Schriftverwendung für ein moderneres Erscheinungsbild.
* **Verbessertes Caching:** Es wurden weitere Caching-Mechanismen für eine verbesserte Leistung implementiert.
* **Verbesserte Fehlerprotokollierung:** Die Fehlerprotokollierung für HHP-Uploads wurde verbessert, um bessere Einblicke zu ermöglichen.
* **Profilverknüpfung:** Es wurde ein Link zum StuMV rechts oben hinzugefügt.
* **Verschiedene Fehlerbehebungen**
* **PHP 8.4 Upgrade**

---

# v4.2.6

* **Verbesserungen beim CSV-Kontoupload:**
    * Das Formular "CSV hochladen" füllt nun das zuvor ausgewählte Konto vorab aus.
    * Unterschiedliche Reihenfolgen innerhalb der CSV-Dateien werden nun korrekt behandelt, wenn Konten nach einem CSV-Upload geändert werden.
* **UI-Stabilität:**
    * Probleme, bei denen Teile der Benutzeroberfläche unerwartet verschwanden, wurden behoben.
    * Fälle, in denen Validierungsfehler auch nach der Änderung von `csv_order` bestehen blieben, wurden behoben.
    * Einige benutzerdefinierte UI-Komponenten wurden durch stabilere FluxUI-Komponenten ersetzt.
* **Testverbesserungen**
* **Verschiedene Fehlerbehebungen**

---

# v4.2.5

Änderung der Konfiguration für den StuRa der FH Erfurt

---

# v4.2.4

* **Abrechnung:** Das Löschen von Abrechnungen ohne PDF-Anhang ist jetzt möglich.
* **Haushaltsplan:** Grundlage für die komplette Überarbeitung gelegt.

---

# v4.2.3

* **PHP Framework Umstellung:** Aktualisierung auf Laravel 11.x.
* **Konfiguration:** Anpassungen für den StuRa der FH Erfurt und der EAH Jena
* **Testverbesserungen**
* **Verschiedene Fehlerbehebungen und Updates**

---

# v4.2.2

* **Konfiguration:** Anpassungen für den StuRa der FH Erfurt
* **Testverbesserungen**

---

# v4.2.1

Behebung eines Fehlers, der das Erstellen von Abrechnungen verhindert hat.

---

# v4.2.0

* **Externe Projekte:** Grundlage für neue Antragsformulare geschaffen
* **FluxUI:** StuFiS nutzt jetzt `fluxui.dev` (Lizenz für Hosting erforderlich). So entstehen beim Selbsthosting zwar weitere Kosten, doch kann die Entwicklung schneller vorangehen.
* **Erweiterte Konfigurationsoptionen:**
    * Mehr Optionen in der Konfiguration zur Zeichenanzahl in der Projektbeschreibung.
    * Link zum Protokoll/Entscheidung im Projekt optional (Ja/Nein) und Umbenennung möglich.
    * Verschiedene Einträge für Studierendenschaften angepasst. BU Weimar hinzugefügt
* **Optimierte Felder für Rechtsgrundlagen:** Die Felder für Rechtsgrundlagen in Projekten wurden optimiert.
* **Neue Übersicht für offene Projekte:** Eine neue Übersicht für offene Projekte wurde auf der Startseite hinzugefügt.
* **Fehlerbehebung "Automatischer Status gebucht":** Ein Fehler beim automatischen Status "gebucht" wurde behoben.
* **Testverbesserungen**
* **Verschiedene Fehlerbehebungen**

---

# v4.1.6

* **Konfiguration:** Anpassungen für den StuRa der FH Erfurt
* **Fehlerbehebung im Haushaltsplan:** Einnahmen werden wieder berücksichtigt, auch wenn in der Abrechnung sowohl Einnahmen als auch Ausgaben vorhanden sind.

---

# v4.1.5

* **Konfiguration:** Anpassungen für die StuRa der FH Erfurt und der EAH Jena
* Aktualisierung der Readme-Datei

---

# v4.1.4

Berechnung der Bargeld- und Transferkonten korrigiert.

---

# v4.1.3

Neue Validierung für die Datumssortierung im Konto-CSV-Import.

---

# v4.1.2

* **Angepasste Texte im CSV-Import:** Texte im CSV-Import wurden angepasst, um Verwirrung zu reduzieren.
* **Leere Zeilen im CSV-Import werden ignoriert** 
* **Verbesserte Datumsanzeige** 

---

# v4.1.1

Fehlerbehebungen im Konto-CSV-Import.

---

# v4.1.0

Import von Kontoumsätzen durch CSV-Upload eingeführt.

---

# v4.0.2

* **Automatisches Update mit Backup:** Ein automatisches Update-System inklusive Backup-Funktion wurde implementiert.
* **Fehler 500-Bildschirm hinzugefügt:** Ein spezieller Bildschirm für den Fehler 500 (Serverfehler) wurde hinzugefügt, um eine bessere Benutzererfahrung bei internen Serverproblemen zu gewährleisten.
* **Versionsnummer in der Benutzeroberfläche:** Die aktuelle Versionsnummer wird nun sichtbar links unten im Menü angezeigt.

---

# v4.0.1

* Bessere Fehlermeldung in Projekten bei fehlenden Haushaltstiteln
* **Konfiguration:** Anpassungen für den StuRa der TU Ilmenau
* **Verschiedene Fehlerbehebungen**

---

# v4.0.0

### Verwaltung und neue Funktionen

* **Löschen von Projekten und Konten:** Unter bestimmten Bedingungen ist es nun möglich, Projekte und Konten zu löschen. So bleibt Ihr StuFis aufgeräumt, ohne dass etwas verloren geht, was noch für den Haushaltsabschluss benötigt wird.
* **Revisionszugang:** In Kombination mit unserer neuen Mitgliederverwaltung StuMV ([https://stumv.open-administration.de/](https://stumv.open-administration.de/)) können Sie jetzt einen Revisions-/Sichtzugang für Ihre interne Revision oder Wirtschaftsprüfer erstellen.
* **Optimierte Download-Option für den Haushaltsabschluss:** Es gibt jetzt eine weitere Option, den Haushaltsabschluss herunterzuladen. Individuelle Formatierungen wurden bereits vorgenommen, um die Tabelle direkt präsentabel zu machen.
* **Modernes Design & Mobile Optimierung**

### Weiteres

* **Diverse Fehlerbehebungen** 
* **PHP 8.2 Upgrade**

