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

**Das Terminal zeigt kein Datenbankdatum mehr** (06.09.2026,
P-2026-09-06-12). In der Übersicht stand `Datum: 2026-09-06`, obwohl der
Formatierer in derselben Datei steht. Offen und als Entscheidung notiert: das
Terminal schreibt Daten als `06-09-2026`, das übrige System als `06.09.2026`.

**Die Auftragsnummer führt zum Auftrag** (06.09.2026, P-2026-09-06-11). Der
Knopf »Details« steht am rechten Rand einer 1438 px breiten Tabelle und ist
auf einem Notebook-Bildschirm nicht zu sehen; die Nummer war toter Text.

**Die Monatsübersicht erklärt ihre Farben** (06.09.2026, P-2026-09-06-10).
Rosa, gelb und grau standen ohne Legende da; die Jahresübersicht macht es
seit jeher vor. Die Legende steht jetzt über der Tabelle, ihr Stil neben den
Farbregeln in `header.php`.

**Wochenenden sind auch in der Monatsübersicht zu sehen** (06.09.2026,
P-2026-09-06-09). PDF und Stundenkonto hinterlegen sie seit jeher, die
Monatsübersicht nicht – dort half nur die Spalte »Typ«. Dabei fiel auf, dass
`.zeile-wochenende` im Stylesheet nach `.zelle-manuell` stand und deren
Markierung geschluckt hätte; die Reihenfolge ist mit korrigiert.

**Zwei Wörter bekommen ihr scharfes s** (06.09.2026, P-2026-09-06-08).
`Aussendurchmesser` und `Anschliessend` standen sichtbar in der Oberfläche
und verstießen gegen Abschnitt 7 der Arbeitsregeln.

**Der Stundenkonto-Saldo steht überall mit Komma** (06.09.2026,
P-2026-09-06-07). Im Summenblock des Monats-PDF war er die einzige Zahl mit
Punkt; am Terminal stand er neben `135,40 h` als `+0.00 h`. Ein Aufrufer
hatte den Punkt schon von Hand ersetzt – jetzt macht es die Methode selbst.

**`Urlaubstage` statt `Urlaubtage`** (06.09.2026, P-2026-09-06-06). Der
Schreibfehler stand in der Summenzeile des Monats-PDF und in der
Monatsübersicht; die Papiervorlage kennt die Zeile nicht, sie ist eine eigene
Ergänzung.

**Die Terminaluhr fängt nicht mehr bei 1970 an** (06.09.2026,
P-2026-09-06-05). Der Kopf des Terminals zeigte bei jedem Seitenaufbau kurz
`00:00:00 01-01-1970`, bis das Skript die Uhr stellte – und dauerhaft, wenn
es nicht lief. Jetzt schreibt der Server die Zeit gleich mit.

**Vier Masken passen jetzt aufs Telefon** (06.09.2026, P-2026-09-06-04).
Gefunden bei einer vollständigen Durchsicht der Oberfläche: Monatsübersicht,
Tagesansicht, Konfiguration und Rollenliste machten nicht die Tabelle, sondern
die ganze Seite waagerecht scrollbar – bei 375 px Fensterbreite war das
Dokument 867, 799, 912 bzw. 447 px breit. Alle vier sind jetzt genau 375;
waagerecht scrollt nur noch die Tabelle in ihrer Einfassung.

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

**Kein offener Bug – der nächste Schritt daneben ist eine Entscheidung, keine
Fehlersuche.** B-106 ist erledigt (P-2026-08-17-33 offline, -34 online). Ohne
Gerät machbar ist der Durchklick der Terminal-Abläufe im Browser (siehe unten);
alles andere wartet auf den Gerätetest oder auf einen Auftrag.

## Offene Bugs

Keine.

## Offene Tasks

Ein Satz je Task – die Begründung steht im Verlauf, nicht hier.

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
- **Terminal im Browser:** „Gehen" und „Auftrag starten/stoppen" sind am Gerät
  nie durchgeklickt worden; „Kommen" offline samt Wiederanlauf ist es
  (eingegrenzt in P-2026-08-16-17, offen aus P-2026-08-08-02).
- Praxis-Test: Bugs und Anomalien sammeln, als Micro-Patches beheben.
- Nur bei Bedarf: Scan-Flow/UX im Auftragsmodul verfeinern, Stop-Detailmaske
  (Fallback) am Terminal vereinfachen.
