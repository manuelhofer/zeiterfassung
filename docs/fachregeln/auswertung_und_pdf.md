# Fachregeln: Monatsübersicht, Reports, PDF, Stundenkonto

*Gilt für:* `services/ReportService.php`, `services/PDFService.php`,
`services/StundenkontoService.php`, `controller/ReportController.php`.
*Herkunft:* Master-Prompt v13, Abschnitt 10.3 sowie v4-Abschnitt C.

---

## 1. Einzel-PDF pro Mitarbeiter

Auswahl Mitarbeiter + Monat/Jahr, dann eine Liste aller Tage mit:

- Tag/KW
- **An** (roh), **Ab** (roh), **An.Korr**, **Pause**, **Ab.Korr**, **Ist**
- Arzt, Krank (LFZ/KK), Feiertag, Kurzarbeit, Urlaub, Sonstiges

**Layout-Hinweis:** Spaltenüberschriften müssen kurz sein (z. B. **An/Ab**
statt „Kommen/Gehen"), damit die Texte in die Tabellenköpfe passen.

Summenzeilen: Sollstunden, Iststunden, Arztstunden, Krankstunden (LFZ/KK),
Feiertagsstunden, Urlaubsstunden, Kurzarbeitsstunden, sonstige Stunden,
Über-/Minusstunden. Dazu das **Stundenkonto** (Stand bis Vormonat) und der
Urlaubsblock („Urlaubtage (abzgl. BF)", „BF (Rest Jahr)").

### Mehrere Arbeitsblöcke an einem Tag

Hat ein Tag mehrere Blöcke, wird der Tag **mehrfach** ausgegeben – je Block
eine Zeile. Dabei gilt:

- Abwesenheitsfelder (Urlaub, Krank, Kurzarbeit, Sonstiges) werden **nur in der
  ersten Zeile des Tages** gefüllt, die weiteren bleiben leer – keine optische
  Doppelzählung.
- **IST wird je Block** angezeigt, auch in den Folgezeilen.
- Pause und Meta-Angaben stehen an der **Primärzeile** (Block ≥ 60 min), nicht
  automatisch in der ersten Zeile.
- Summen bleiben tages- und monatsweise korrekt.

Das Feld `kommentar` ist die Kürzel-/Begründungsspalte (z. B. `BF`, `SoU`,
`SoU: …`).

### Mikro-Buchungen

Standard ist **aggregiert pro Tag**. Detail- bzw. Mikro-Buchungen erscheinen nur
mit `?show_micro=1` (B-078). Erkannt werden sie am **Rohstempel**, damit die
Rundung sie nicht künstlich aufbläht; Schwelle über
`config:micro_buchung_max_sekunden`.

Blöcke, die durch die Rundung auf 0 zusammenfallen (`gehen_korr <=
kommen_korr`), werden wie Mikro-Buchungen behandelt: ausgeblendet, Block-IST
0,00.

Ist die Checkbox „Mikro-Buchungen anzeigen" aktiv, übernimmt der PDF-Link
`?show_micro=1` mit.

## 2. Sammel-PDF („Monatslauf")

Auswahl Monat/Jahr, dann werden für **alle aktiven Mitarbeiter** (oder
gefiltert nach Abteilung) die PDFs in einem Lauf erzeugt – entweder als einzelne
Dateien (`Mitarbeitername_Monat.pdf`) in einem Verzeichnis oder als
ZIP-Bundle zum Download.

Der Chef sichtet sie gesammelt, korrigiert gezielt einzelne Mitarbeiter und
erzeugt deren PDF erneut.

Rechte: Einzel-PDF für beliebige Mitarbeiter braucht `REPORT_MONAT_VIEW_ALL`,
der Sammel-Export `REPORT_MONAT_EXPORT_ALL`.

## 3. Markierung manuell veränderter Daten

Im PDF muss sichtbar sein, wo von Hand eingegriffen wurde:

- **Rot markiert werden nur manuell geänderte Kommen/Gehen-Zeiten.**
  Tageskennzeichen wie Kurzarbeit werden **nicht** rot – das war früher anders
  und hat verwirrt (B-029).
- Grundlage sind `zeitbuchung.manuell_geaendert` bzw.
  `tageswerte_mitarbeiter.rohdaten_manuell_geaendert`.
- `Ko.Korr` und `Ge.Korr` werden nie direkt von Hand geändert, sondern nur
  über Rundung und Rohdaten beeinflusst.

### Wochenendzeilen

Samstag- und Sonntagszeilen sind dezent hinterlegt – Samstag helles Blaugrau,
Sonntag helles Sandbeige, jeweils über die ganze Zeilenbreite und bei
Mehrfach-Blöcken über alle Zeilen des Tages (P-2026-09-03-01).

Das ist reine Lesehilfe. **Rot bleibt die einzige Farbe mit Bedeutung**: Die
Wochenendfläche wird deshalb zuerst gezeichnet und die Rot-Markierung darüber,
und keine der beiden Wochenendfarben ist rötlich.

## 4. Abgrenzungen, die immer wieder falsch laufen

- **Kurzarbeit zählt wie gearbeitete Zeit.** Sie geht in die Summe ein und
  **kürzt das Soll nicht**. Auf dem Zettel steht sie in ihrer eigenen Spalte
  (`Kurzar.`) und in der eigenen Summenzeile, nicht in der IST-Spalte – dort
  bleibt nur, was gestempelt wurde. Eine Kurzarbeitsstunde verbessert die
  Differenz also um genau eine Stunde.
  *Bis 06.09.2026 stand hier das Gegenteil („zählt nicht als IST, reduziert
  das Soll", B-038), und der Code tat beides gleichzeitig. Festgehalten in
  `scripts/dev/faelle/05_kurzarbeit.php`.*
- **Kurzarbeit-Volltag wirkt wie Betriebsferien** (i. d. R. Tages-Soll bzw.
  8 h), aber **nicht zusätzlich**, wenn am selben Tag gearbeitet wurde (B-030).
- **Betriebsferien nicht zusätzlich zur Arbeitszeit zählen**, wenn an einem
  BF-Tag tatsächlich gearbeitet wurde (B-024).
- **Krank hat Vorrang vor Betriebsferien** (B-077).
- **Urlaubsblock nicht doppelt abziehen:** Der Block nutzt den
  Jahressaldo des `UrlaubService` (inkl. BF); „BF (Rest Jahr)" ist reine Info
  (B-079, B-081). „Urlaubtage (abzgl. BF)" darf **negativ** sein – keine
  0-Deckelung.

## 5. Stundenkonto

`StundenkontoService` liefert den Saldo **bis Vormonat** – Basis für Terminal,
Monatsübersicht und PDF.

Tabellen: `stundenkonto_batch` (Verteilbuchungen) und `stundenkonto_korrektur`
(manuelle Korrekturen).

Funktionen im Backend, alle mit Recht `STUNDENKONTO_VERWALTEN` und **Begründung
als Pflichtfeld**, protokolliert in `system_log`:

- Saldo anzeigen und manuelle Korrektur buchen,
- Verteilbuchung (Batch) über einen Zeitraum, optional nur Mo–Fr,
- **Monatsabschluss:** bucht die Differenz Soll/Ist als
  Stundenkonto-Buchung – idempotent bzw. aktualisierbar und nur für
  **vergangene** Monate,
- **Sammelumbuchung:** eigene Maske aus dem Stundenkonto heraus, zeigt die
  Tageswerte eines Monats und verschiebt eingegebene Abzüge gesammelt auf einen
  Zieltag (netto 0).

In der Monatsübersicht markiert eine **Ampel** je Mitarbeiter, ob der
Monatsabschluss offen (rot) oder gebucht (grün) ist – auch in der aufgeklappten
Auswahlliste, und dort zusätzlich mit Textzeichen (`✓` / `● offen`), weil Farbe
allein je nach Browser und Systemthema nicht ankommt und nicht barrierefrei ist.

## 6. Dashboard-Zeitwarnungen

Der Warnblock zeigt unvollständige Kommen/Gehen-Stempel (Recht
`DASHBOARD_ZEITWARNUNGEN_SEHEN`).

- Erkannt werden **echte Ungleichgewichte** (z. B. zweimal „Kommen" ohne
  „Gehen"), nicht nur eine ungerade Gesamtzahl.
- Zusätzlich dient `tageswerte_mitarbeiter` als Rückfall, damit „FEHLT"-Tage
  auch dann auftauchen, wenn keine ungeraden Rohstempel erkennbar sind.
- Standardzeitraum **31 Tage**, einstellbar über
  `config:dashboard_zeitwarnungen_tage`.
- Die Warnungen **verschwinden nicht** nach Ablauf einer Frist, sondern bleiben
  sichtbar bis zur Korrektur.

## 7. PDF-Technik

Eine schlanke PHP-Bibliothek liegt im Projekt (nicht als externe Abhängigkeit).
Erfahrungswerte, die mehrfach Fehler verursacht haben:

- Kein literales `\n` in PDF-Kommandos – `sprintf` mit **doppelten** Quotes
  verwenden (B-013).
- Locale-sichere Zahlenformatierung: Bei `LC_NUMERIC=de_DE` bricht ein
  Dezimalkomma den PDF-Stream (B-015).
- Output-Buffering aufräumen, Fehler abfangen, `no-gzip`/`no-transform`-Header
  setzen; PDF-Kopf mit Binärmarkierung, WinAnsiEncoding, `/ProcSet` und sauberer
  Stream-Terminierung (B-014, B-016).
- Summenblock-Positionen **vor** dem Bemerkungsblock definieren (B-037).
- `jahr`/`monat` in Report-Routen defensiv begrenzen, damit `monat=0` oder `13`
  keine DateTime-Fehler auslöst.

## 8. Datumsformate

In Tagesansicht, Stundenkonto, Feiertagsliste und Krankzeitraum-Pflege wird
`01.06.2026` angezeigt, nicht `2026-06-01`. **Gespeichert wird weiterhin ISO.**

Im Terminal gilt dieselbe Schreibweise, ergänzt um die Uhrzeit:
`HH:MM:SS TT.MM.JJJJ` (siehe
[terminal_und_offline.md](terminal_und_offline.md)). Ein eigenes Format mit
Bindestrichen hatte es bis 06.09.2026.
