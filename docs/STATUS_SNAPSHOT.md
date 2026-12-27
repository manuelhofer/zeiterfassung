# Status-Snapshot

**Die einzige Stelle für den aktuellen Stand:** Projektstatus, nächster Schritt,
offene Bugs und Tasks. Wer wissen will, was ansteht, liest diese Datei und sonst
nichts.

## Projektstatus
- **FERTIG** – System ist im **Praxis-Test**.
- Weiterentwicklung nur bei **Bugs** oder **ausdrücklicher Beauftragung**.
- **Es gibt keinen Produktivbetrieb.** Keine Installation im Einsatz, keine
  Mitarbeiter, die damit stempeln, keine Daten, an denen etwas hängt.
  Produktivbetrieb beginnt **erst**, wenn Manuel ausdrücklich sagt: „Jetzt
  gehen wir in den Produktivbetrieb." Bis dahin gilt jede Formulierung wie
  „im laufenden Betrieb", „im Produktivbestand nachsehen" oder „betrifft
  Anwender" als **falsch** – sie erzeugt Dringlichkeit, die es nicht gibt,
  und Arbeit, die niemand braucht. Ein behobener Fehler betrifft den Test,
  sonst nichts.

## Nächster Schritt (konkret)

**Ein gemeinsamer Stand aus PC- und GitHub-Fassung** (27.12.2026,
P-2026-12-27-01). Seit dem 06.09.2026 war getrennt weitergebaut worden: am PC
Pausen, Nachtschicht, Rundung, Kurzarbeit und Oberfläche, auf GitHub Wartung,
Windows/XAMPP, Terminal-Installer und Backendzeit. Beides steckt jetzt in
einem Stand; Produktivbetrieb gibt es weiterhin nicht.

**Direkte Backendzeit am Terminal abnehmen** (09.10.2026): Anzeige, Datum,
neue Kommen-/Gehen-/Auftragszeiten und Tagesauswahl verwenden nach Kopplung
automatisch die zentrale Zeit über den bestehenden DB-Zugang; die Anzeige
gleicht sich alle 15 Sekunden ab. Falsches lokales Datum als Ursache eines
unter „Heutige Zeiten“ fehlenden Kommen-Stempels ist im privaten Labor
reproduziert und behoben; Linux, Offline-Nachtragung und Wartungsabläufe
sowie natives Windows/XAMPP sind geprüft. Am Benutzergerät die neue Version
installieren und Kommen prüfen; eine alte falsch datierte Buchung gezielt
suchen und gegebenenfalls manuell korrigieren, nicht automatisch umdatieren.
Grenze: Neustart ohne erreichbares Backend benötigt eine korrekte lokale Uhr;
[Zeitabgleich](spezifikation_terminal_zeitabgleich.md).

**Automatische Terminal-Kopplung am Gerät abnehmen** (03.10.2026):
Fehlende/unberechtigte Definer der Wartungsviews sind als Kopplungsfehler
isoliert reproduziert; die Kopplung bindet diese Views jetzt automatisch an
den aktuellen Backendzugang und erhält die eingeschränkten Gerätezugriffe.
Mit normalem Backendzugang unter Linux und nativem Windows/XAMPP geprüft.
SQLSTATE/DB-Fehlernummer ergänzen das Fehlerlog; eine erfolgreiche Codeprüfung
meldet keinen verfrühten Kopplungserfolg mehr. Der Benutzer bestätigt die
Reparatur durch Migration 15 auch nach frischer Installation beider Geräte;
die automatische Reparatur ohne manuelle SQL-Schritte bleibt dort abzunehmen.
Anleitung für einen alten Softwarestand und neuen Kopplungscode in
[wartung_betrieb.md](wartung_betrieb.md#kopplung-nach-einem-datenbankimport).

**Windows/XAMPP am Benutzergerät abnehmen** (03.10.2026): Gemeinsame Backup-/
Updateknöpfe und automatischer Windows-Installer sind umgesetzt; native
Installation, geschützte ZIP-/SQL-Sicherung und Wiederherstellung, Update mit
Migration, Apache-Neustart, Dateikonflikt/Wiederanlauf und Wiederinstallation
sind auf Windows Server 2022 mit XAMPP 8.2.12 geprüft. Linux einschließlich
ZIP-Backend/tar-Terminals und offener Offline-Queues bleibt geprüft. Offen:
Benutzergerät nach Neustart und echte LAN-Kopplung Windows-Backend/Linux-Terminal;
Prüfbelege und Grenzen in [spezifikation_wartung_windows.md](spezifikation_wartung_windows.md).

**Backend-Installation nach dem Debian-Abbruch erneut prüfen** (03.10.2026):
Der Installer verschiebt Projekte mit für `www-data` gesperrtem Elternordner
(insbesondere `/root`) automatisch nach `/var/www/zeiterfassung` und erhält die
vorhandene Konfiguration und Datenbank. Pfadfehler, Umzug, Wiederanlauf und
belegtes Ziel sind isoliert im Debian-Container geprüft; vollständiger
Debian-13-Paket-/Apache-/Systemd-Durchlauf am Benutzergerät bleibt offen.

**Gemeinsamen Terminal-Installer am Gerät abnehmen** (01.10.2026): Ein Download
und ein Start verbinden Grundsystem, Kiosk, Peripherie und technische Vorprüfung;
Anleitung in [installationsanleitung.md](installationsanleitung.md#7-terminal-installation-optional).
Abbruch, Wiederanlauf und Bestandsschutz sind isoliert geprüft; native
Paketinstallation, Bildausgabe, Touch und echte Scans bleiben offen. USB im
Tastaturmodus, serielle Leser und direkter RC522 über Linux-SPI sind umgesetzt;
[Pinplan und Plattformgrenzen](terminal/rc522_anschluss.md) beachten. Der Installer
zeigt für bekannte Pi-Modelle die konkreten Pins; andere Platinen benötigen ihren
Hersteller-Pinplan. Der vom Gerät gemeldete RC522-Zugriffsfehler wird durch
automatische Mitgliedschaft des Dienstbenutzers in der vorhandenen `spi`-Gruppe
behoben; Gruppenvergabe und Wiederanlauf sind isoliert geprüft, echter Scan folgt.
RC522-Protokoll und WebSocket sind mit synthetischen Daten
geprüft, tatsächliche Hardware bleibt abzunehmen. Internet ist zur Erstinstallation nötig.

**Bedienprüfung abgeschlossen** (01.10.2026): Die Grundabläufe sind nutzbar,
die Verwaltung bleibt zu technisch; konkrete Befunde, Prüfgrenzen und
vorgeschlagene Folgepatches stehen in
[bedienbarkeitspruefung.md](bedienbarkeitspruefung.md).
**Vorgabe vom 01.10.2026:** Bedienbarkeit des Backends am normalen PC-Bildschirm
hat Vorrang; alle bestehenden Funktionen müssen erhalten bleiben.
Zuerst empfohlen: verständlicher Verwaltungsstart sowie eindeutige Terminal-
und Auftragsstatusangaben; weitere Vereinfachungen sind dokumentierte Vorschläge.
Handyoptimierung ist kein aktuelles Ziel. Die halbstündliche automatische
Fortsetzung wurde auf Wunsch entfernt; weiterarbeiten nur im laufenden Auftrag.
Am Benutzer-PC nach dem Update die Urlaubsverwaltung öffnen: „Urlaub direkt
eintragen“ steht jetzt vor Filtern und Antragsliste; die Darstellung am echten
Bildschirm bleibt abzunehmen, Formular und übrige Seite sind isoliert geprüft.

**Backup und Updates auf den Testgeräten abnehmen** (30.09.2026):
Bedienung und automatische Vorbereitung sind umgesetzt: Die normale
Installation richtet Dienst und Sicherungszugriff ein, gekoppelte Terminals
melden sich selbst über ihren bestehenden DB-Zugang. Keine zusätzliche
Wartungskonfiguration oder SSH-Einrichtung. Gemeinsamer Backup-/Updateablauf,
Erststart, Kopplung und Fehleranzeigen sind mit synthetischen Daten geprüft;
Details in [wartung_betrieb.md](wartung_betrieb.md). Offen: normale Auslieferung
dieses ersten Stands auf die Geräte, native Paket-/Systemd-Installation,
Apache-/FPM-Neustart und Wiederherstellung auf separater Hardware.
Veröffentlichung der Änderungen auf GitHub-`main` am 01.10.2026 ausdrücklich
freigegeben; keine Installation auf Geräten durchgeführt.

**Das Dashboard meldet offene Pausenentscheidungen jetzt wirklich**
(07.09.2026, P-2026-09-07-12). Der Kasten gibt es seit T-081, er war aber immer
leer: Die Schleife lief über das Rückgabebündel statt über dessen
`tageswerte`. Dazu ein Text, der sagt, was zu tun ist – kurz mit dem
Mitarbeiter sprechen, dann entscheiden.

**Das Monats-PDF markiert fehlende Stempel** (07.09.2026, P-2026-09-07-11).
Die Monatsübersicht schreibt dort seit jeher »FEHLT«, das PDF ließ die Spalte
leer – auf dem Blatt, das den Betrieb verlässt, fehlte der Hinweis.

**Die Tagesansicht zeigt das Tagesergebnis** (07.09.2026, P-2026-09-07-10). In
der Maske, in der Zeiten korrigiert werden, stand nirgends, was der Tag ergibt.
Jetzt steht dort Arbeitszeit, Pause und die Abwesenheiten – aus derselben
Rechnung wie Monatsübersicht und PDF.

**Die Standardrundung folgt der betrieblichen Regel** (07.09.2026,
P-2026-09-07-09). Der Seed stand auf »nächstgelegen« und machte aus 05:02 die
Zeit 05:00 statt 05:30 – rund 45 Minuten pro Tag zu viel. Jetzt vier Regeln:
Kommen auf, Gehen ab. **Bestehende Installationen behalten ihre Regeln** und
müssen einmal unter »Verwaltung → Rundungsregeln« nachsehen.

**Nachtschicht mit falschem Datum wird erkannt** (07.09.2026,
P-2026-09-07-08). Kommen 22:00 und Gehen 06:00 am selben Datum ergaben 0,00 h;
der vorgesehene Reparaturzweig war unerreichbar, weil die Buchungen nach Zeit
sortiert kommen.

**Die Nachtschicht bekommt ihre Pause** (07.09.2026, P-2026-09-07-07). Die
Teilung an Mitternacht machte aus acht Stunden zwei Blöcke unter der Schwelle –
eine Nachtschicht kostete dadurch keine Pause, dieselbe Arbeitszeit am Tag 45
Minuten. Gerechnet wird jetzt über die ganze Schicht.

**Das Pausenfenster gilt in beide Richtungen** (07.09.2026,
P-2026-09-07-06). »Wer im Pausenfenster stempelt, hat die Pause nicht
gemacht« galt nur beim Abstempeln; wer um 12:45 anfing, verlor die 15 Minuten
bis 13:00.

**Die Zwangspause wird immer abgezogen** (07.09.2026, P-2026-09-07-05). An der
Sechs-Stunden-Grenze fiel bisher auch das betriebliche Pausenfenster weg,
obwohl der Block es überlappt hatte. Zur Entscheidung steht jetzt nur noch der
Teil darüber hinaus; der Pausen-Override überschreibt weiterhin alles.

**Die Fachregel kennt jetzt Pausenentscheidung und Nachtschicht** (07.09.2026,
P-2026-09-07-04). Beides veränderte die Zahlen sichtbar und stand nirgends in
den Regeln – genau die Konstellation, aus der P-2026-09-06-16 entstanden ist.

**Die Pausenentscheidung erklärt sich selbst** (07.09.2026, P-2026-09-07-03).
Die Tagesansicht sagte »Automatische Pause nach Regeln: 0,00 Stunden
(Pausenentscheidung nötig; Auto-Vorschlag: 0,75 Stunden)« – zwei Zahlen, die
sich widersprechen. Jetzt steht dort, was los ist, warum, wie viel es wäre und
wo entschieden wird.

**Die Tagesansicht sagt jetzt, was fehlt** (07.09.2026, P-2026-09-07-02). Ein
»Gehen« ohne »Kommen« stand dort als gewöhnliche Zeile, obwohl es nicht in die
Arbeitszeit zählt. Jetzt nennt ein roter Kasten die Lücke und die betroffene
Zeile trägt den Hinweis.

**Vergessenes Einstempeln heißt jetzt FEHLT** (07.09.2026, P-2026-09-07-01).
Wer morgens das Einstempeln vergisst und nachmittags ausstempelt, stand in der
Monatsübersicht als »00:00 bis 15:00« – ohne Warnzeichen. Die
Nachtschicht-Heuristik deutete jedes »Gehen vor dem ersten Kommen« als
Schichtende des Vortags; jetzt muss der Vortag dafür auch ein offenes Kommen
haben.

**Fehlerseiten haben einen Ausgang** (06.09.2026, P-2026-09-06-19). Alle 47
Stellen, die mit einem nackten `<p>…</p>` antworteten, liefern jetzt eine
vollständige Seite: Kopf, Navigation, Überschrift, ein Satz, der die Lage
erklärt, und ein Weg weiter. Bei fehlendem Recht steht der Rechtecode dabei
und wo er vergeben wird. `Meldung::zeige()` und `views/layout/meldung.php`
sind der Ort dafür.

**Jede Maske hat ihren Titel** (06.09.2026, P-2026-09-06-18). Das Backend
hieß im Browser-Tab überall »Zeiterfassung«; jetzt steht dort, was die Maske
ist. `header.php` nimmt dafür ein optionales `$seitenTitel` an, wie das
Terminal es schon kannte.

**Die Monatsübersicht schreibt ihre Zahlen deutsch** (06.09.2026,
P-2026-09-06-17). Kopfzeile und Summenblock benutzen jetzt das Komma wie das
PDF. Dabei hieß »Iststunden« auf derselben Seite zweierlei – in der Kopfzeile
die Gesamtsumme, darunter die IST-Spalte; die Kopfzeile sagt jetzt »Summe«.

**Kurzarbeit zählt wie normale Arbeit** (06.09.2026, P-2026-09-06-21).
Der Code tat vorher beides gleichzeitig: Er zog die Kurzarbeitsstunden vom
Soll ab **und** schrieb sie gut – vier Stunden Kurzarbeit verbesserten die
Differenz um acht. Jetzt gilt eins: Das Soll bleibt voll, die Stunden zählen
wie gearbeitete Zeit, auf dem Zettel stehen sie in ihrer eigenen Spalte. Bei
4,00 h Kurzarbeit heißt das Soll 176,00 (vorher 172,00) und die Differenz ist
genau vier Stunden besser. Beide Fachregeln sind richtiggestellt, B-038 ist
als überholt gekennzeichnet, und
`scripts/dev/faelle/05_kurzarbeit.php` hält es mit zwölf Fällen fest
(58 von 58).

Der Weg dahin steht im Verlauf: P-2026-09-06-16 hatte die falsche Hälfte
entfernt, weil Fachregel und Bugliste die falsche Aussage trugen;
zurückgenommen in -20.

**Vollständige Durchsicht der Oberfläche** (06.09.2026, P-2026-09-06-04 bis
-12). Alle Masken, das Terminal online und offline, das Monats-PDF und der
Weg über die Warteschlange durchgesehen und durchgeklickt. Belegt tragfähig:
`php -l` über 189 Dateien ohne Fund, das Fachlogik-Prüfskript mit 46 von 46,
alle 73 Routen ohne PHP-Meldung im Log, CSRF greift auch da, wo es weh tut
(ein Anmeldeversuch am Terminal ohne Token erkennt keinen Chip), kein
zusammengesetztes SQL, und die Kette offline → Warteschlange → Rückkehr →
Buchung in der Hauptdatenbank läuft mit dem ursprünglichen Zeitstempel durch.

Behoben wurden neun Befunde: vier Masken passten nicht aufs Telefon (-04),
die Terminaluhr fing bei 1970 an (-05), `Urlaubtage` fehlte das Fugen-s
(-06), der Stundenkonto-Saldo stand als einzige Zahl mit Punkt (-07), zwei
Wörter waren ohne `ß` geschrieben (-08), die Monatsübersicht hinterlegte
Wochenenden nicht (-09) und erklärte ihre Farben nicht (-10), die
Auftragsnummer war kein Verweis (-11), und das Terminal zeigte ein Datum in
Datenbankschreibweise (-12).

**Dabei sind »Gehen« und »Auftrag starten/stoppen« erstmals durchgeklickt
worden** – die Abläufe, die weiter unten als nie durchgeklickt standen. Alle
buchen richtig; »Gehen« pausiert dabei laufende Aufträge und sagt das auch.
Im Browser, nicht am Gerät – der Gerätetest bleibt offen.

**Eine stillgelegte Anmeldung ist jetzt wirklich stillgelegt** (05.09.2026,
P-2026-09-05-02). Gefunden beim Prüfen des Portals, aber älter als dieses:
Eine offene Sitzung überlebte bisher das Stilllegen **und das Löschen** eines
Mitarbeiters, weil `istAngemeldet()` nur in die Sitzung sah – und ein
Rechteentzug griff überhaupt nie, weil die Rechte dort zwischengespeichert
wurden. Beides ist behoben: Eine laufende Sitzung wird höchstens einmal je
Minute gegen die Datenbank gehalten, und dabei fällt der Rechte-Zwischenspeicher
weg. Wer stillgelegt wird, steht spätestens nach einer Minute vor der
Anmeldemaske – mit einem Satz, der sagt, warum. Ein Ausfall der Datenbank
meldet dabei niemanden ab.

**Eine kopierte Datenbank ruft nicht bei der echten Website an** (05.09.2026,
P-2026-09-05-01). Der in
[`lokale_entwicklungsumgebung.md`](lokale_entwicklungsumgebung.md) beschriebene
Weg – Server-Dump in die Entwicklungsumgebung – hätte ab dem Produktivgang des
Portals dazu geführt, dass der Entwicklungsrechner binnen zwei Minuten auf
`wernig.com` **schreibt**: Anträge als erledigt meldet und jeden Mitarbeiter
löscht, den er nicht kennt. Die Verbindung merkt sich jetzt beim Koppeln, wer
gekoppelt hat; passt es nicht, geht kein Aufruf hinaus. Nach einem eingespielten
Dump gehört trotzdem ein Blick in die Verbindung – siehe
[Wartungscheckliste](wartungscheckliste.md).

**Das Mitarbeiterportal läuft – im Testaufbau, Ende zu Ende** (04.09.2026,
T-170 fertig). Ein Mitarbeiter beantragt Urlaub auf der WERNIG-Homepage, zwei
Minuten später steht der Antrag hier unter »Urlaubsanträge«; wird er genehmigt,
steht das Ergebnis zwei Minuten später drüben, und der Resturlaub ist um die
Tage kleiner. Die ganze Abnahmekette aus Abschnitt 11 der
[`spezifikation_mitarbeiterportal.md`](spezifikation_mitarbeiterportal.md) ist
durchgespielt, **einschließlich der beiden unangenehmen Fälle**: Bei
abgeschaltetem Firmenserver zeigt das Portal seine Zahlen mit einem sichtbaren
Hinweis, wie alt sie sind, und nimmt Anträge weiter entgegen; wird eine
Freischaltung entzogen, ist der Mitarbeiter beim nächsten Abgleich samt Konto,
Zahlen und Anträgen von der Website verschwunden und seine Sitzung dort sofort
beendet.

**Die Richtung ist die ganze Architektur:** Diese Installation ruft an, die
Homepage antwortet – nie umgekehrt. Sie kennt weder Adresse noch Datenbank
dieses Servers. Nötig ist dafür genau ein Eintrag im Zeitplan
([Installationsanleitung](installationsanleitung.md), Abschnitt 8) und ein
ausgehender HTTPS-Weg; eingehend wird nichts gebraucht, kein Port, keine feste
Adresse.

Entschieden am 04.09.2026: Aktivierungscode mit eigenem Portal-Passwort (nicht
der Backend-Hash), voller Umfang bis Monatsübersicht und PDF, **Genehmigen
bleibt in der Zeiterfassung**, auf dem Handy zuerst eine installierbare
Webseite (die Android-APK kommt später).

B-106 ist erledigt (P-2026-08-17-33 offline, -34 online). Kommen, Gehen und
Auftragsstart/-stopp sind im Browser durchgeklickt (06.09. und 01.10.2026); die
Abnahme am tatsächlichen Terminalgerät bleibt offen. Daneben warten die
offenen Entscheidungen (D-05, D-06, D-08, D-09).

## Offene Bugs

- **B-107 Mobile Konfigurationstabelle** – Die Konfiguration verbreitert
  bei 390 Pixeln die gesamte Seite statt nur einen Tabellenbereich
  ([Befund UX-02](bedienbarkeitspruefung.md#ux-02--hoch--einige-handyansichten-schieben-die-ganze-seite-seitlich));
  zurückgestellt, da der normale PC-Bildschirm maßgeblich ist.

## Offene Tasks

Ein Satz je Task – die Begründung steht im Verlauf, nicht hier.

- **T-174 Bedienbarkeit** – Weitere einzeln zugeschnittene Verbesserungen
  anhand der [Bedienprüfung](bedienbarkeitspruefung.md) festlegen; insbesondere
  Verwaltungsstart, Urlaubssalden, Terminal-/Auftragsstatus und automatische
  Vorbereitung des Portal-Zeitplans sind Vorschläge, keine bereits geänderten Fachregeln.
- **Gerätetest am Terminal** – Kopplung und Skripte sind fertig und im Container
  geprüft, das Gerät ist frühestens ab ca. Mitte September verfügbar; Protokoll
  und Stufenplan in
  [`spezifikation_terminal_installation.md`](spezifikation_terminal_installation.md),
  Abschnitt 12 und 11.
- **T-172 Mitarbeiterportal am echten Gerät** – die Kette läuft im
  Testaufbau (localhost gegen localhost). Was auf einem Gerät noch niemand
  gesehen hat: »Zum Startbildschirm hinzufügen« auf Android und iPhone, das
  Symbol, der Start ohne Adresszeile und die Offline-Seite im Flugmodus. Die
  Registrierung des Service Workers ließ sich im Prüfbrowser gar nicht
  auslösen – er lehnt sie auch für gewöhnliche Dateien ab.
- **T-173 Erster echter Abgleich über das Internet** – bisher lief alles gegen
  `127.0.0.1`. Zu prüfen sind der Weg über HTTPS mit gültigem Zertifikat und
  die Uhren beider Server: Weichen sie mehr als 300 Sekunden voneinander ab,
  weist die Homepage jede Anfrage ab (die Meldung nennt das ausdrücklich).
- **D-05 Umlaute im Verlauf** – `docs/arbeitsregeln.md` verlangt sie
  ausdrücklich auch dort, `docs/archiv/DEV_PROMPT_HISTORY.md` ist aber
  durchgängig in `ae/oe/ue/ss` geschrieben. Entweder die Regel oder die Datei
  ist falsch; die Einträge dieser Sitzung folgen der Regel.
- **D-06 Tote Dateien in `public/`** – `css/app.css`, `css/style.css` und
  `js/app.js` werden von niemandem eingebunden.
- **T-142** Aus dem `SmokeTestController` sind die fachlichen und die
  PDF-Prüfungen heraus; offen bleibt `pruefeTerminalLogin`, und das erst nach
  dem Gerätetest.

**Offline-Betrieb am Terminal** – Befund und Entscheidungen in P-2026-08-16-08,
die Regeln dazu in
[`fachregeln/terminal_und_offline.md`](fachregeln/terminal_und_offline.md),
Abschnitt 5. Die Aufgabenkette daraus ist abgearbeitet, T-138 als zweiter
Schritt ebenfalls. Was daraus offen blieb:

- **Nebenaufträge offline** – der Queue-Code steht, aber sie hängen weiter an
  einer Anmeldung, und ihr Maschinenfeld hat keine Auswahl. Erst nachziehen,
  wenn der Praxis-Test zeigt, dass sie am Gerät gebraucht werden.
- **Jahreswechsel beobachten:** Beim ersten echten Jahreswechsel prüfen, ob die
  festgeschriebenen Urlaubssalden plausibel bleiben (B-080).
- **Terminal am Gerät:** Kommen/Gehen und Auftrag starten/stoppen sind online
  im Browser geprüft (06.09.2026 und P-2026-10-01-01), am Gerät noch nicht;
  echte Leser-/Touchbedienung bleibt abzunehmen, Offline-Kommen samt
  Wiederanlauf wurde bereits eingegrenzt in P-2026-08-16-17 geprüft.
- Praxis-Test: Bugs und Anomalien sammeln, als Micro-Patches beheben.
- Nur bei Bedarf: Scan-Flow/UX im Auftragsmodul verfeinern, Stop-Detailmaske
  (Fallback) am Terminal vereinfachen.
