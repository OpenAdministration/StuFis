# v4.5.0
**Anmeldung und Sicherheit:**
* Die Anmeldung über StuMV läuft jetzt per OpenID Connect gegen den Realm der eigenen Organisation. Gruppen kommen direkt aus der Anmeldung, die Gremien einer Person liest StuFis aus der Directory-API von StuMV. Geänderte Gremien, Gruppen und Profilbilder werden nach spätestens 15 Minuten ohne neue Anmeldung übernommen; ist StuMV nicht erreichbar, gelten für angemeldete Personen die zuletzt bekannten Daten weiter. Für andere Login-Dienste (`AUTH_PROVIDER=oidc`) nutzt StuFis dieselbe OpenID-Connect-Anbindung; die Standard-Attribute (`preferred_username`, `picture`, `address`, …) werden ohne weitere Konfiguration erkannt.
* Einheitliche Abmeldung (Single Logout): Ab- und Anmeldung sind nun zwischen StuFis und dem zentralen Login-Dienst (StuMV) gekoppelt. Meldest du dich beim zentralen Dienst ab, wirst du automatisch auch aus StuFis abgemeldet – und meldest du dich in StuFis ab, wirst du auch aus dem zentralen Login-Dienst abgemeldet.
* StuFis erzwingt nun eine strikte Content-Security-Policy (CSP). Dies erschwert Cross-Site-Scripting (XSS) Angriffe deutlich.
* Formatierte Texte aus dem Editor (Projektbeschreibungen, Nachrichten, Begründungen von Nachträgen) werden beim Speichern und bei der Anzeige bereinigt: Links auf `javascript:`, versteckte Skript-Attribute und eingeschleuste Stile werden entfernt, die Formatierungen des Editors bleiben erhalten. Dadurch lässt sich auch aus Word oder Webseiten eingefügter Text speichern, statt als „Fehlerhafte HTML-Tags“ abgewiesen zu werden; ein getippter Code-Block (drei Backticks) wird als Code im Fließtext gespeichert.
* Weitere Härtungen aus einer Sicherheitsprüfung: Aktionen in den neuen Seiten prüfen die Berechtigung bei jedem Aufruf erneut, die alten Seiten sind gegen Anfragen von fremden Seiten (CSRF) abgesichert und geben Projekt- und Buchungsnamen sicher aus, und zusätzliche Sicherheits-Header verhindern u. a., dass StuFis in fremde Seiten eingebettet wird. Den Text einer TAN-Anforderung zeigt StuFis nur noch mit der Formatierung an, die FinTS dafür vorsieht.

**Haushaltsplan:**
* Haushaltspläne werden jetzt in einem neuen Haushaltsplan-Modul geführt, das die bisherigen HHP-Seiten ablöst. Bestehende Haushaltspläne werden beim Update automatisch übernommen; Buchungen, Projekte und Abrechnungen bleiben mit ihren Titeln verknüpft.
* Die alten HHP-Seiten sind nur noch für Admins erreichbar. Links, die bisher dorthin führten (z. B. Titel in Menülisten und Kurzlinks auf einen Titel), öffnen jetzt die Titel-Detailansicht im neuen Modul.
* Ein Haushaltsplan durchläuft einen Freigabe-Workflow: Entwurf → Beschlossen → Genehmigt → Aktiv → Abgeschlossen (oder Abgelehnt). Gebucht wird auf den aktiven Plan.
* Titel lassen sich in Titelgruppen bis zu drei Ebenen tief gliedern, auch Titel ohne Gruppe sind möglich. Titelnummern können automatisch vergeben werden.
* Die Einnahmen- oder Ausgabenseite eines anderen Plans desselben Haushaltsjahres (z. B. eines Referats) lässt sich als eingebundener Titel übernehmen; seine Summen fließen in den Plan ein.
* Ein neuer Plan kann als Kopie eines bestehenden angelegt werden.
* Die Ansicht zeigt zu jedem Titel Plan, Gebucht und Beschlossen; Titelgruppen lassen sich einklappen. Jeder Titel hat eine Detailansicht mit den Reitern „Buchungen“ und „Projekte“, die zeigen, woraus sich Gebucht und Beschlossen zusammensetzen.
* Ein Haushaltsplan lässt sich als Tabelle (xlsx/ods) exportieren. Die Übersicht zeigt auch Haushaltsjahre, zu denen es noch keinen Plan gibt.
* Die Umsatzsteuer-Titel lassen sich wie bisher per Knopf anlegen, wenn die Umsatzsteuer in den Einstellungen aktiviert ist – jetzt im Haushaltsplan-Editor neben „Neue Gruppe“ und „Neuer Titel“ statt auf den alten HHP-Seiten. Der Knopf steht auf beiden Reitern; da Umsatzsteuer-Titel Ausgaben sind, wechselt der Editor danach zu „Ausgaben“. StuFiS meldet, wie viele Titel neu angelegt wurden.
* Die Steuersätze, für die der Knopf Titel anlegt (Standard 7 % und 19 %), werden in den Einstellungen unter der Umsatzsteuer als Liste gepflegt; auch Sätze mit Nachkommastellen (z. B. 5,5 %) sind möglich, und mindestens ein Satz bleibt stehen. Ein später hinzugefügter Steuersatz bekommt beim nächsten Klick einen eigenen Titel mit der nächsten freien Titelnummer; bestehende Umsatzsteuer-Titel bleiben unverändert.
* Umsatzsteuer-Titel haben im Editor ein eigenes Symbol. Sie und ihre Titelgruppe lassen sich nicht umwandeln, einbinden oder kopieren, da die Kopie die Zuordnung zum Steuersatz verlöre; die Menüeinträge sind ausgegraut und nennen den Grund.
* Beim Duplizieren eines Plans bleiben die Umsatzsteuer-Titel als solche erhalten, sodass Projekte des neuen Plans die Steuer-Posten sofort per Knopf hinzufügen können. Bestehende Umsatzsteuer-Titel werden beim Update mit übernommen.
* Die Übersicht aller Haushaltspläne ist neu gestaltet: Jedes Haushaltsjahr ist ein auf- und zuklappbarer Abschnitt, die Pläne erscheinen als Karten, und die Nachträge eines Plans stehen in seiner Karte. Geöffnet sind zunächst das laufende und künftige Haushaltsjahre sowie Jahre mit einem aktiven Plan; Pläne ohne Haushaltsjahr stehen ganz oben. Welche Abschnitte du auf- oder zugeklappt hast, merkt sich der Browser für einige Stunden.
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
* Neuer Status „Abgelehnt“: Ein Entwurf, den das Gremium nicht annimmt, kann abgelehnt werden. „Abgelehnt“ ist ein endgültiger Archivstatus – der Plan bleibt erhalten, lässt sich aber weder bearbeiten, löschen noch in einen anderen Status überführen. Das gilt ebenso für Nachträge; ein abgelehnter Nachtrag wird nicht mehr als offen angezeigt. Abgelehnte Pläne werden bei der Zuordnung von Projekten und beim Einbinden in andere Pläne nicht mehr angeboten und geben ihre Organisationsbezeichnung frei, sodass ein Neuentwurf sie wieder verwenden kann.
* Der Dialog des Statuswechsels warnt nun, wenn der Plan mit dem gewählten Status nicht mehr bearbeitet oder gelöscht werden kann, und weist darauf hin, dass ein Zurücksetzen möglich bleibt, bis auf den Plan gebucht wurde.
* Sobald auf einen Plan gebucht wurde, kann er nicht mehr von „Aktiv“ in einen früheren Status zurückgesetzt werden; der Dialog nennt den Grund. Bei einem Nachtrag zählen dafür die Titel, die er hinzugefügt hat. Ein abgeschlossener Plan lässt sich weiterhin wieder aktivieren.
* In den alten Buchungs- und HHP-Seiten wird nun der tatsächliche Status eines Plans angezeigt (statt nur „Entwurf“ oder „Rechtskräftig“), und beim Buchen ist standardmäßig der aktive Plan ausgewählt. Gibt es noch keinen aktiven oder abgeschlossenen Plan, wird der neueste gewählt, statt dass die Seite mit einer Fehlermeldung abbricht.
* Beim Export eines Haushaltsplans (xlsx/ods) werden Titelnummern, Titel- und Gruppennamen, die mit „=“ beginnen, als Text übernommen, statt in Excel bzw. LibreOffice als Formel ausgeführt zu werden. Der Export aus den alten HHP-Seiten brach außerdem bei einem Plan ohne Einnahmen-Gruppen ab; das ist behoben.
* Der CSV-Import von Haushaltsplänen in den alten HHP-Seiten wurde entfernt. Speichern ließ sich ein Import dort seit der Umstellung auf das neue Haushaltsplan-Modul ohnehin nicht mehr; neue Pläne werden im Haushaltsplan-Modul angelegt.

**Darstellung:**
* Auf dem Smartphone im Querformat erscheint jetzt das mobile Menü (Menü-Knopf oben links) statt der Seitenleiste, und die obere Leiste ist schmaler. So bleibt auf dem niedrigen Bildschirm mehr Platz für den Inhalt; Tablets und Desktop behalten die Seitenleiste.
* Auf schmalen Bildschirmen lassen sich der Haushaltsplan- und der Nachtrags-Editor seitlich scrollen, statt die Eingabefelder zusammenzudrücken; die „+“-Knöpfe einer Titelgruppe stehen dort im „…“-Menü der Zeile. Die Brotkrumen-Navigation bleibt einzeilig und zeigt auf kleinen Bildschirmen nur „Home“ und die letzten beiden Stationen; der volle Text erscheint beim Überfahren.
* Ist der Hinweis auf eine neue Version eingeblendet, zeigen die alten Seiten keine doppelte Scrollleiste mehr.
* Ein unbekannter Pfad in den alten Seiten zeigt jetzt die Seite „nicht gefunden“ statt einer Fehlerseite.

**Nachtragshaushaltsplan:**
* Zu einem genehmigten oder aktiven Haushaltsplan kann jetzt ein Nachtrag erstellt werden, der Titel ändert, hinzufügt oder streicht, ohne den laufenden Plan direkt zu verändern. Der Nachtrag durchläuft denselben Freigabe-Workflow wie ein Haushaltsplan und wird erst mit seiner Aktivierung (sofort oder zu einem geplanten Aktivierungsdatum) im Hauptplan wirksam; bereits gebuchte Titel bleiben dabei unter derselben ID erhalten. Ein Nachtrag kann optional eine eigene Bezeichnung erhalten (z. B. für Sitzungsvorlagen); ohne Angabe wird ersatzweise das Erstellungsdatum angezeigt.
* Die Ansicht eines Nachtrags lässt sich nun zwischen zwei Darstellungen umschalten: „Nur Änderungen“ (die bisherige Liste der geänderten Titel mit Vorher/Nachher und Begründung) und „Gesamtplan“ – der vollständige Hauptplan mit den Änderungen des Nachtrags an Ort und Stelle, farblich markiert als neu, geändert oder gestrichen und mit den Spalten „Bisheriger Haushalt“, „Neuer Haushalt“ und Differenz je Titel, Gruppe und Gesamtsumme; ein Info-Symbol an jeder Spalte erklärt, welcher Stand jeweils gemeint ist. Die Reiter „Einnahmen“ und „Ausgaben“ zeigen dabei, wie viele Titel der Nachtrag auf der jeweiligen Seite betrifft.
* Wird ein Haushaltsplan abgeschlossen, werden seine wirksamen Nachträge automatisch mit abgeschlossen; wird er wieder aktiviert, kommen sie ebenfalls zurück. Ein Nachtrag lässt sich zwischen „Aktiv“ und „Abgeschlossen“ nicht mehr einzeln verschieben, sodass er nicht mehr aus dem Takt seines Ursprungsplans geraten kann.
* Der Nachtrags-Editor ist in zwei Schritte gegliedert: Im ersten werden die Titel bearbeitet (Reiter „Einnahmen“ und „Ausgaben“ mit der Zahl der Änderungen), im zweiten Bezeichnung, Gesamtbegründung und die Begründungen je Titel. Die Begründungen stehen in einer Liste mit Detailbereich, offene sind markiert, und „Nächste offene“ springt zur nächsten Änderung ohne Begründung. Beide Schritte sind jederzeit erreichbar, da Begründungen optional sind.
* Gesamtbegründung und Begründungen je Titel lassen sich jetzt formatieren (z. B. fett, Listen, Links) und werden in der Plan- und Titelansicht so angezeigt.
* Auch im Nachtrags-Editor gibt es den Knopf „Umsatzsteuer-Titel hinzufügen“. Fehlende Umsatzsteuer-Titel werden als neue Titel des Nachtrags angelegt und stehen den Projekten zur Verfügung, sobald der Nachtrag wirksam ist. So lassen sich Umsatzsteuer-Titel auch einem bereits genehmigten oder aktiven Plan hinzufügen.
* Titel, die ein Nachtrag neu hinzufügt, lassen sich wie im Haushaltsplan-Editor in eine Titelgruppe, zurück in einen Titel oder in einen eingebundenen Plan umwandeln. Bestehende Titel behalten ihre Art; die Menüeinträge sind dort ausgegraut und nennen den Grund.

**Haushaltsjahre:**
* Beim Bearbeiten eines Haushaltsjahres warnt StuFiS, wenn zum vorherigen oder nächsten Haushaltsjahr eine Lücke entsteht; speichern lässt es sich trotzdem.

**Konten:**
* Die Kürzel B, P und A sind für Konten nicht mehr wählbar, weil sie für Buchungen, Projekte und Abrechnungen stehen. In der Umsatzansicht erscheinen Buchungen jetzt als „B…“.

**Haushaltstitel:**
* In der Detailansicht eines Titels ist jetzt zu sehen, ob und durch welche Nachträge er geändert wird – jeweils mit Art der Änderung, Status des Nachtrags und der hinterlegten Begründung. Da mehrere Nachträge parallel in Arbeit sein dürfen, werden alle betroffenen gleichzeitig aufgeführt. Zusätzlich wird nun benannt, was der jeweilige Nachtrag mit dem Titel macht: jedes geänderte Feld mit Wert vorher und nachher, bei einer Streichung der bisherige Betrag, dazu das Datum, zu dem der Nachtrag wirksam wird.

**Buchungen:**
* In der Buchungsansicht eines Kontoumsatzes und in der Buchungshistorie führt der Haushaltstitel nun zur neuen Titel-Detailansicht statt zur alten HHP-Seite.

**DATEV-Export:**
* Der Export ist nun direkt aus der Ansicht eines Haushaltsplans heraus erreichbar; der Plan, aus dem man kommt (Plan-Ansicht oder Buchungshistorie), ist dabei vorausgewählt.
* Die Auswahlliste der Haushaltspläne zeigt nun HHP-Nummer, Organisation und Haushaltsjahr, sodass Pläne derselben Organisation eindeutig unterscheidbar sind.

**Projekte:**
* Die Reihenfolge der Posten eines Projekts ist jetzt immer gleich. Bei älteren Projekten, deren Posten noch keine eigene Position hatten, konnte sie bisher wechseln.

**Abrechnungen:**
* Am Upload-Feld für Belege steht jetzt, welches Format (PDF) und welche Dateigröße erlaubt sind; der Datei-Dialog bietet nur noch PDFs an. Eine zu große oder falsche Datei wird schon beim Auswählen mit einer verständlichen Meldung abgelehnt, statt erst nach dem Hochladen eine technische Fehlerseite anzuzeigen. Sind mehrere Belege zusammen zu groß für ein Speichern, erscheint ebenfalls ein Hinweis, was zu tun ist. Eine zu große Datei an einem neuen Beleg wird nicht mehr stillschweigend weggelassen.

**Betrieb der Instanz:**
* Beim Update auf 4.5.0 werden die bisherigen Haushaltspläne in das neue Haushaltsplan-Modul überführt und die alten HHP-Tabellen durch Ansichten (Views) auf die neuen Daten ersetzt. Dieser Schritt lässt sich nicht automatisch rückgängig machen – vor dem Update eine Datenbanksicherung anlegen.
* Während eines Updates zeigt StuFiS nun eine eigene Wartungsseite im gewohnten Design.
* Die maximale Größe eines Belegs lässt sich in den Einstellungen („Maximale Größe eines Belegs in Abrechnungen“) je Instanz festlegen (Standard: 12 MB, höchstens 40 MB). Liegen die PHP-Einstellungen `upload_max_filesize` bzw. `post_max_size` der Instanz darunter, gelten diese. Die PHP-Einstellungen der Instanz (Upload-Grenzen 40 MB pro Datei und 100 MB pro Speichern-Aktion, 256 MB `memory_limit`, Härtung) liegen jetzt als `bin/php.ini.example` im Projekt; der neue Befehl `stufis-php-ini` installiert sie als `php.ini` im `fastcgi-ssl`-Ordner der Domain, und `stufis-setup` sowie `stufis-update` tun das automatisch mit. Eine bisher von Hand gepflegte `php.ini` dort wird dabei ersetzt (mit Sicherungskopie). Das ersetzt den Befehl `artisan stufis:php-ini` aus v4.4.7; die Vorlage übernimmt dessen Werte (u. a. Opcache, 120 s Laufzeit, `max_input_vars` 5000). Details unter „PHP configuration“ in `docs/hostsharing-installation.md`.
* Der Befehl `artisan legacy:add-tax-budgets` entfällt; Umsatzsteuer-Titel werden im Haushaltsplan- bzw. Nachtrags-Editor angelegt.
* Vor und nach dem Update lässt sich mit `artisan legacy:verify-booking-migration` prüfen, dass jede gebuchte Titel-ID im neuen Modul auf einen buchbaren Titel zeigt; der ausgegebene Fingerabdruck der Buchungstabelle muss vor und nach dem Update gleich sein.
* Geänderte Artisan-Befehle: `settings:import-from-legacy-config` heißt jetzt `legacy:import-config`; `project:mail-domain-change` entfällt. Die Befehle `legacy:budget-group-shift`, `legacy:budget-id-shift`, `legacy:budget-id-batch-shift` und `legacy:delete-hhp` arbeiten auf den alten HHP-Tabellen, die jetzt nur noch Ansichten sind, und warnen beim Aufruf, dass sie entfallen werden.
* Neu ist `bin/stufis-fleet`, das ein Update auf mehreren Instanzen nacheinander anstößt (jeweils über deren `bin/stufis-update`), vorher prüft und eine Zusammenfassung ausgibt. Details in `docs/fleet-deployment.md`.
* StuFiS läuft jetzt auf Laravel 13; die PHP-Anforderung (8.4) bleibt unverändert.
* Sitzungen liegen jetzt in der Datenbank und sind verschlüsselt. Beim Update `SESSION_DRIVER` und `SESSION_ENCRYPT` aus der `.env` entfernen (oder `SESSION_DRIVER=database` setzen) – mit dem Treiber `file` funktioniert die einheitliche Abmeldung nicht. Für die einheitliche Abmeldung in StuMV `<APP_URL>/auth/backchannel-logout` als `back_channel_logout_uri` des Clients eintragen; sie greift erst, sobald StuMV v2 produktiv ist. `OIDC_LOGOUT_URL` entfällt (der Abmelde-Endpunkt wird automatisch ermittelt); neu sind `OIDC_POST_LOGOUT_REDIRECT` (Ziel nach der Abmeldung, dann auch in StuMV als `post_logout_redirect_uri` eintragen) und `OIDC_LOGOUT_CONFIRM` (Standard `true`: StuMV fragt vor dem Abmelden nach).
* Die StuMV-Anbindung braucht neue Zugangsdaten: in StuMV unter dem Realm einen OIDC-Client (Redirect `<APP_URL>/auth/callback`) und einen API-Client mit den Scopes `committees` und `users` anlegen und als `STUMV_CLIENT_ID`/`STUMV_CLIENT_SECRET` bzw. `STUMV_API_CLIENT_ID`/`STUMV_API_CLIENT_SECRET` eintragen. Der Realm kommt aus `AUTH_REALM`. In `STUMV_GROUP_*` stehen jetzt die Gruppennamen (z. B. `ref-finanzen`) statt LDAP-DNs; bestehende DNs werden automatisch auf den Namen gekürzt. `STUMV_GROUP_LOGIN` steht standardmäßig auf `true` (jedes Mitglied des Realms darf sich anmelden) – ein alter Wert `cn=members,…` muss entfernt oder auf `true` gesetzt werden. `STUMV_REDIRECT_URI` entfällt, `STUMV_LOGOUT_PATH` gilt nur noch für StuMV 1; neu sind `STUMV_POST_LOGOUT_REDIRECT` und `STUMV_LOGOUT_CONFIRM` (wie bei OIDC).
* Für den Übergang auf StuMV 2 lässt sich weiterhin StuMV 1 nutzen: mit `AUTH_PROVIDER=stumv-legacy` meldet sich StuFis über den bisherigen OAuth-Client (`STUMV_CLIENT_ID`/`STUMV_CLIENT_SECRET`) an und liest Gremien und Gruppen aus der alten StuMV-API. `STUMV_GROUP_*` gilt für beide Versionen (Gruppenname oder voller LDAP-DN des eigenen Realms); `STUMV_GROUP_LOGIN=true` lässt hier alle Mitglieder der `members`-Gruppe des Realms herein. Die Konten bleiben beim späteren Wechsel auf `AUTH_PROVIDER=stumv` erhalten. Die einheitliche Abmeldung gibt es nur mit StuMV 2.
* Für `AUTH_PROVIDER=oidc` entfallen `OIDC_CERT_PATH` und `OIDC_VERIFY_HOST`, die Zertifikatsprüfung ist immer aktiv. Die Standardwerte für `OIDC_ATTRIBUTE_USERNAME` und `OIDC_ATTRIBUTE_PICTURE_URL` sind jetzt `preferred_username` bzw. `picture`; wer sich auf die alten Standardwerte `username`/`avatar` verlassen hat, muss sie explizit setzen.
* Die nirgends genutzte Funktion „alle verfügbaren Gremien" (`allCommittees`) wurde aus allen Auth-Providern entfernt. Für OIDC entfallen dadurch der Scope-Bestandteil `all-committees` sowie die Variable `OIDC_ATTRIBUTE_ALL_COMMITTEES`.
* Geplante Aufgaben laufen jetzt tatsächlich: `stufis-setup` und `stufis-update` richten einen systemd-Benutzer-Timer ein, der jede Minute den Laravel-Scheduler startet (bisher lief auf den Instanzen kein einziger geplanter Job). Darüber wird u. a. ein Nachtrag an seinem Aktivierungsdatum automatisch wirksam. Bestehende Instanzen erhalten den Timer mit dem nächsten Update; wie man prüft, dass er läuft, steht unter „Scheduler“ in `docs/hostsharing-installation.md`.
* Die Betragsspalten `budget_item.value` und `konto.saldo` fassen nun wie alle anderen Geldbeträge bis 9.999.999.999,99 € (vorher 99.999.999,99 €). Die Migration läuft beim Update automatisch mit.

---

# v4.4.7
**FinTS Bankimport:**
* Die Auswahl des TAN-Mediums ließ sich nicht speichern: Das Absenden landete auf einer leeren Seite, statt die Auswahl zu übernehmen.

**Betrieb der Instanz:**
* Die PHP-Einstellungen einer Instanz lassen sich nun mit `artisan stufis:php-ini` einrichten.

---

# v4.4.5 & 4.4.6
**Betrieb der Instanz:**
* Das Update auf 4.4.4 brach auf Instanzen, die von Version 3 hochgezogen wurden, mit einem Datenbankfehler ab. Das Update läuft nun auch dort durch und setzt bei einem abgebrochenen Versuch an der Stelle auf, an der es stehengeblieben ist - eine Reparatur der Datenbank von Hand ist nicht nötig.

---

# v4.4.4
**FinTS Bankimport:**
* Das Absenden der Formulare auf den Seiten des Bankzugangs führte zu einer Fehlerseite. Betroffen waren das Anlegen eines Zugangs, die Auswahl des TAN-Verfahrens und jede TAN-Eingabe. 
* In der Bezeichnung eines Bankzugangs und eines Kontos sind nun auch Leerzeichen und Ziffern nutzbar.
* Der Import erkennt die bekannten Umsätze nun zuverlässig und bricht mit einer klaren Meldung ab, wenn er den Anknüpfungspunkt nicht findet, anstatt Buchungen zu verdoppeln.
* Die Formulare der Bankzugang-Seiten sind nun gegen Anfragen von fremden Seiten abgesichert (CSRF-Schutz).
* Ein Konto aus dem Bankzugang wird nun über die normale Seite „Konto anlegen“ eingerichtet.
* Bei einem Konto, das aus einem Bankzugang übernommen wird, sind die IBAN und der Schalter „Manuelles Eintragen möglich“ nun gesperrt. Manuelles Eintragen würde die automatische Synchronisation ausschließen, die für dieses Konto ja gerade eingerichtet wird.
* Der Aufruf des Umsatzimports für ein noch nicht eingerichtetes Konto führte zu einer Fehlerseite; nun wird auf das Anlegen des Kontos hingewiesen. Gehört ein Konto nicht zum gewählten Bankzugang, wird das ebenfalls verständlich gemeldet.
* Bei Konten ohne hinterlegtes Startdatum wird der Zeitraum nun der Bank überlassen, statt ein Datum zu erfinden. Zuvor führte ein fehlendes Startdatum zum Abbruch.
* Ein unterbrochener Abruf wird nun nur noch für genau das Konto und den Zeitraum fortgesetzt, für den er begonnen wurde.
* Eine von der Bank abgelehnte TAN führte zu einer Fehlerseite, sodass der Vorgang abgebrochen war. Nun erscheint der Hinweis „TAN nicht akzeptiert“ und die Eingabe kann wiederholt werden. Ebenso führen gestörte Antworten der Bank beim Abrufen der TAN-Verfahren, der TAN-Medien und beim Abmelden nicht mehr zu einer Fehlerseite.
* Freigabe-Verfahren ohne TAN-Eingabe (z. B. pushTAN-Freigabe in der Banking-App) werden nun unterstützt.
* Der Kontostand der Bank wird nun gegen den zuletzt gespeicherten Stand geprüft.
* Beim Anlegen eines Bankzugangs lässt sich nun jede FinTS-fähige deutsche Bank auswählen (mit Suche nach Name, BLZ oder BIC).
* Ein Bankzugang lässt sich nun wieder löschen.
* Ist für eine Bank eine FinTS-Adresse hinterlegt, die nicht mit `https://` beginnt, wird der Abruf nun abgebrochen, statt PIN und TAN unverschlüsselt zu übertragen.
* Zusätzlich wurden verschiedene kleinere Anpassungen u.a. an Texten und Fehlermeldungen vorgenommen.

**Buchungen:**
* Der Knopf „als .zip“ funktioniert nun wieder.
* Unter der Buchungshistorie steht jetzt auch der DATEV-Export zur Verfügung. Er erscheint nur, wenn der DATEV-Export in den Einstellungen aktiviert ist.

**Editor (Projektbeschreibungen und Nachrichten):**
* Formatierungen, die der Editor anbietet, wurden beim Speichern bisher teilweise als "Fehlerhafte HTML-Tags" abgewiesen.
* Die Werkzeugleiste zeigt nun auch die Schaltflächen für Unterstreichen, Hervorheben, Hoch- und Tiefstellen, Trennlinie sowie Rückgängig und Wiederherstellen.
* Die Werkzeugleiste ist nun auf Deutsch beschriftet. Bisher waren alle Tooltips englisch ("Bold", "Italic", "Blockquote" …).
* Code-Blöcke (mehrzeiliger Code, entsteht beim Tippen von drei Backticks) werden bewusst nicht gespeichert. Einzelne Code-Wörter im Fließtext sind weiterhin möglich.

**Projekte:**
* Das freie Textfeld neben der Rechtsgrundlage speicherte nur die ersten 128 Zeichen. Längere Eingaben wurden beim Speichern ohne Hinweis abgeschnitten. Das Feld fasst nun 512 Zeichen, und wird diese Länge überschritten, erscheint eine Meldung am Feld, statt den Text stillschweigend zu kürzen.
* Ein Anhang ließ sich nicht entfernen: Das Speichern brach mit einer Fehlerseite ab, und weil das Entfernen zusammen mit dem restlichen Speichern erfolgt, gingen dabei auch alle anderen Änderungen am Projekt verloren. Beides ist behoben.
* Zu jedem gespeicherten Anhang gibt es nun auch beim Bearbeiten einen Knopf zum Herunterladen. 

**Betrieb der Instanz:**
* Die Protokolldateien (Logs) wachsen nicht mehr unbegrenzt. StuFiS schreibt nun für jeden Tag eine eigene Datei und löscht alles, was älter als 30 Tage ist. 
* Neu: die Liste der FinTS-fähigen Banken (rund 4000 Institute) in der Tabelle `fints_institutes`. `bin/stufis-update` liest sie ab jetzt bei jedem Deployment selbst ein.
* Die Tabelle `konto_bank` wurde entfernt. Sie enthielt eine von Hand gepflegte Kopie derselben Daten (Name, BLZ, FinTS-Adresse), die nun aus der Bankenliste kommen.
* Hinweis zur Herkunft der Liste: Die offizielle FinTS-Bankenliste der Deutschen Kreditwirtschaft wird nur an registrierte FinTS-Hersteller herausgegeben und darf nicht als Teil einer Software weitergegeben werden. StuFiS verwendet daher die öffentlich gepflegte, gleichwertige Liste des Projekts hbci4java. Die Quelle ist über `FINTS_INSTITUTE_LIST_URL` in der `.env` austauschbar.
* **Empfohlen für bestehende Instanzen: in der `.env` `SESSION_ENCRYPT=true` setzen.** Während eines Bankdialogs liegen das Online-Banking-Passwort und der Sitzungszustand der Bank in der Sitzung. Absichtlich, damit das Passwort nie in der Datenbank landet. Bei `SESSION_DRIVER=file` ist diese Sitzung aber eine Datei unter `storage/framework/sessions/`, und ohne diese Einstellung stehen die Daten dort im Klartext. Beim Umstellen werden alle offenen Sitzungen ungültig, d. h. alle Anmeldungen müssen einmalig erneuert werden; ein laufender Bankdialog bricht dabei ab. Neue Installationen bekommen die Einstellung aus der `.env.example` mit.

---

# v4.4.3
* Projekte mit mehreren Posten ließen sich nicht mehr speichern, wenn vor dem Speichern in jeder Postenzeile etwas geändert wurde – das Speichern brach mit einer Fehlerseite ab. Die Beträge gingen dabei auf dem Weg zum Server verloren; sie werden nun wieder zuverlässig als Geldbeträge erkannt.
* Fehlermeldungen beim Speichern eines Projekts erscheinen jetzt direkt an dem Feld, das sie ausgelöst hat – und zwar alle. Bisher wurde nur die erste Meldung als einzelne Zeile über dem Formular angezeigt, sodass unklar blieb, welche Zeile oder welches Feld gemeint war.
* Posten, in denen sowohl eine Einnahme als auch eine Ausgabe stand (aus Altdaten), ließen sich nicht mehr korrigieren: Beide Betragsfelder waren gesperrt, während das Speichern genau diese Kombination bemängelte. Ein Betragsfeld ist jetzt nur noch gesperrt, solange es selbst leer ist.
* Negative Beträge werden in Posten nicht mehr angenommen. Bisher konnte z. B. eine Ausgabe von "-50 €" gespeichert werden und hat die Projektsummen still verfälscht.
* Die Meldungen zu den Beträgen eines Postens benennen nun einheitlich die betroffene Postenzeile und erklären die Regel: Ein Posten ist entweder eine Einnahme oder eine Ausgabe.
* Posten lassen sich in der Projektbearbeitung per Ziehgriff in der Spalte "Nr." umsortieren. Die Reihenfolge wird gespeichert und bleibt in Ansicht und Ausdruck erhalten.
* Wurde ein Projekt zwischenzeitlich von jemand anderem geändert, erscheint nun ein verständlicher Hinweis statt eines technischen Platzhaltertexts.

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

