# Fachregeln: Kommen/Gehen, Rundung, Pausen, Tageskorrekturen

*Gilt für:* `services/ZeitService.php`, `services/RundungsService.php`,
Tageswerte, Korrekturmaske im Backend.
*Herkunft:* Master-Prompt v13, Abschnitte 9 und 10.1/10.2 sowie v4-Abschnitt D.

---

## 1. Rohdaten werden nie gerundet

Alle Kommen/Gehen-Zeitstempel werden **sekundengenau** gespeichert – ohne
Rundung. Tabelle `zeitbuchung`: `mitarbeiter_id`, `typ` (`kommen`/`gehen`),
`zeitstempel`, `quelle` (`terminal`/`web`), `manuell_geaendert`, optional
`kommentar`.

Rohdaten bleiben unverändert, außer ein Berechtigter korrigiert sie im
Backend bewusst (z. B. vergessene Buchung nachtragen). Dann wird
`manuell_geaendert` gesetzt und optional ein Kommentar gespeichert.

Die Rundung greift **erst** in der Auswertung: Tages- und Monatsberechnung,
Korrekturwerte `Ko.Korr` und `Ge.Korr`.

> Das ist die wichtigste Regel des ganzen Systems. Wer sie bricht, verliert die
> Nachvollziehbarkeit: Aus einer gerundeten Zahl lässt sich die Rohzeit nicht
> zurückrechnen.

## 2. Rundungsregeln

Beispiel der betrieblichen Regel:

- Ankunft 05:02 → bezahlte Zeit ab 05:30
- bis 07:00 Uhr auf 30-Minuten-Raster
- ab 07:00 Uhr auf 15-Minuten-Raster
- Gehen 15:14 → 15:00

Umsetzung über Tabelle `zeit_rundungsregel`: `von_uhrzeit`, `bis_uhrzeit`,
`einheit_minuten`, `richtung` (`auf` | `ab` | `naechstgelegen`), `gilt_fuer`
(`kommen` | `gehen` | `beide`), `prioritaet`.

**Der mitgelieferte Standard** (angelegt, wenn die Tabelle leer ist) bildet
genau dieses Beispiel ab – vier Regeln, je Bereich eine fürs Kommen und eine
fürs Gehen:

| von | bis | Einheit | Richtung | gilt für |
| --- | --- | --- | --- | --- |
| 00:00 | 07:00 | 30 min | auf | kommen |
| 00:00 | 07:00 | 30 min | ab | gehen |
| 07:00 | 24:00 | 15 min | auf | kommen |
| 07:00 | 24:00 | 15 min | ab | gehen |

Die Richtung ist der ganze Punkt: Mit `gilt_fuer = beide` ließe sie sich nicht
gegenläufig setzen. Bis 07.09.2026 stand als Standard `naechstgelegen` für
beide Richtungen – damit wurde aus 05:02 die Zeit 05:00 und aus 15:14 die Zeit
15:15, also rund 45 Minuten pro Tag mehr als die Regel vorsieht.

Andere Betriebe können andere Regeln haben; geändert wird unter **Verwaltung →
Rundungsregeln**. Eine bestehende Installation behält ihre Regeln, der Standard
greift nur bei leerer Tabelle. Die Beispiele oben sind als Prüffälle
festgehalten (`scripts/dev/faelle/01_rundung.php`).

Der `RundungsService` berechnet daraus `kommen_korr`, `gehen_korr` und die
resultierenden `ist_stunden`.

## 3. Mehrfach Kommen/Gehen an einem Tag

Ein Mitarbeiter darf an einem Tag mehrfach kommen und gehen (z. B. 05:00–08:00
und 09:00–16:00). Aus den Rohdaten werden **Arbeitsblöcke** gebildet: je ein
`kommen` mit dem nächsten `gehen`.

Paarungslogik (robust, ohne Absturz):

- Buchungen des Tages nach `zeitstempel` aufsteigend sortieren,
- beim ersten `kommen` einen Block öffnen,
- beim nächsten `gehen` den Block schließen,
- ein `gehen` ohne offenes `kommen` gilt als **verwaist**: im Backend als
  Fehler anzeigen, **nicht** ins IST einrechnen,
- ein offenes `kommen` ohne `gehen` bleibt **offen**: Fehlerhinweis im Backend,
  nicht als voller Block rechnen.

In Auswertung und PDF wird **jeder Block als eigene Zeile** ausgegeben, auch
bei gleichem Datum. Tages- und Monatssummen sind die Summe aller gültigen
Blöcke nach Rundung und Pausenabzug.

Beispiel:

- 22.02.2025 05:00–08:00 → 3,00 h
- 22.02.2025 09:00–16:00 → 7,00 h minus Pause (z. B. 45 min) → 6,25 h

## 4. Pausen

Zwei Arten, beide **konfigurierbar**:

1. **Zwangspausen** (betrieblich, Uhrzeitfenster): feste Fenster wie 09:00–09:15
   und 12:30–13:00. Diese Zeit zählt nicht als Arbeitszeit, **wenn** ein
   Arbeitsblock sie überlappt.
2. **Gesetzliche Mindestpause** (pauschal, schwellenbasiert), Standard nach
   § 4 ArbZG:
   - Arbeitszeit **> 6 h bis 9 h** → mindestens **30 Minuten**
   - Arbeitszeit **> 9 h** → mindestens **45 Minuten**

   Schwellen und Minuten müssen in der Anwendung einstellbar sein.

Berechnet wird **pro Arbeitsblock**, nicht pro Kalendertag – sonst bekäme ein
zweiter langer Block keine Mindestpause.

Algorithmus je Block (nach Rundung von Kommen/Gehen):

```
pause_zwang_minuten  = Summe der Ueberlappung des Blocks mit aktiven Pausenfenstern
pause_gesetz_minuten = aus Blockdauer und konfigurierten Schwellen
pause_total_minuten  = max(pause_zwang_minuten, pause_gesetz_minuten)
ist_stunden (Block)  = (Ge.Korr − Ko.Korr) − pause_total_minuten
```

Ist die Zwangspause kleiner, wird die Differenz als **pauschale Zusatzpause**
abgezogen (ohne konkrete Uhrzeit).

### Zwei Regeln aus der Praxis, die der reine Algorithmus nicht hergibt

Beide stehen seit jeher im Code und wurden am 07.09.2026 hier nachgetragen –
wer sie nicht kennt, hält die Zahlen für falsch.

**1. Entscheidung an der Sechs-Stunden-Grenze (T-081).** Liegt die Blockdauer
zwischen der ersten Schwelle und der Schwelle plus Toleranz (Default: **6:00 h
bis 6:30 h**), zieht das System **keine** Pause ab, sondern fragt. Ob bei
knapp sechs Stunden tatsächlich Pause gemacht wurde, kann es nicht wissen, und
eine falsch abgezogene halbe Stunde ist schlimmer als eine offene Frage.

- **Die Zwangspause wird trotzdem abgezogen.** Sie ist nicht strittig: Das
  betriebliche Fenster liegt fest, und der Block hat es überlappt. Offen ist
  nur der Teil darüber hinaus – im Beispiel die 15 Minuten, um die die
  gesetzliche Mindestpause (30) das Frühstücksfenster (15) übersteigt.
- Gibt es kein überlapptes Fenster, ist der Abzug bis zur Entscheidung
  tatsächlich **0,00 h**.
- Die Tagesansicht sagt das mit Grund und Betrag, das Dashboard sammelt die
  offenen Fälle unter »Pausen-Entscheidung nötig«.
- Die Entscheidung liegt in `pausenentscheidung`
  (`mitarbeiter_id`, `datum`, `entscheidung`).
- Toleranz und Schwelle sind konfigurierbar
  (`pause_entscheidung_toleranz_minuten`, `pause_gesetz_schwelle1_stunden`).
- Überschreiben lässt sich der Abzug jederzeit über den **Pausen-Override** des
  Tages; der ersetzt dann alles, auch die Zwangspause.

**2. Wer im Pausenfenster stempelt, bekommt dieses Fenster nicht abgezogen.**
Beginnt oder endet ein Block **innerhalb** eines Pausenfensters, gilt diese
Pause als nicht gemacht und wird übersprungen – wer zu dieser Zeit an der Uhr
steht, hat sie nicht genommen. Beispiele beim Fenster 12:30–13:00:

- Feierabend um 12:41 → Fenster fällt weg,
- Arbeitsbeginn um 12:45 → Fenster fällt weg,
- durchgehend von 07:00 bis 17:00 → Fenster wird abgezogen.

Andere Fenster desselben Blocks bleiben davon unberührt: Wer von 07:00 bis
12:41 arbeitet, verliert das Mittagsfenster, das Frühstücksfenster aber nicht.

`tageswerte_mitarbeiter.pause_korr_minuten` ist die **Summe** aller
Block-Pausen – oder bei Override der manuell gesetzte Wert.

Pflegbar im Backend (`konfiguration_admin` oder eigene Admin-Seite):
Pausenfenster (`von_uhrzeit`, `bis_uhrzeit`, optional `abteilung_id`, `aktiv`)
und die gesetzlichen Schwellen (Default 6 h/30 min, 9 h/45 min).

## 4a. Nachtschicht (über Mitternacht)

Bis 07.09.2026 stand dazu nichts hier, obwohl es eine Spalte, einen Haken in
der Tagesansicht und eine eigene Erkennung gibt.

- **Buchungen bleiben, wie sie gestempelt wurden.** Kommen 22:00 am Montag,
  Gehen 06:00 am Dienstag – zwei Zeitstempel an zwei Kalendertagen.
- **Die Auswertung trennt an Mitternacht.** Aus der Schicht werden zwei
  Blöcke: 22:00–00:00 am Montag und 00:00–06:00 am Dienstag. Nur so lässt sich
  jede Stunde einem Kalendertag zuordnen; Monats- und Jahressummen stimmen
  dadurch.
- **`zeitbuchung.nachtshift`** wird am Terminal und in der Korrekturmaske am
  »Kommen« gesetzt. Das Kennzeichen steuert die Anzeige (»kommen (Nacht)«) und
  Dashboard-Prüfungen, **nicht** die Rechnung.
- **Erkennung ohne Kennzeichen:** Ein »Gehen« vor dem ersten »Kommen« des
  Tages gilt als Schichtende des Vortags – **aber nur, wenn der Vortag ein
  »Kommen« ohne »Gehen« hat** und der Abstand unter zwölf Stunden liegt. Ohne
  diese Bedingung wäre jedes vergessene Einstempeln als Nachtschicht
  durchgegangen (P-2026-09-07-01).
- **Schicht ganz auf einem Datum:** Steht eine nachgetragene Schicht
  versehentlich komplett auf einem Tag (Kommen 22:00 **und** Gehen 06:00 am
  selben Datum), wird sie ebenfalls erkannt – wieder nur innerhalb der Zwölf-
  Stunden-Grenze. Ein einzelnes »Gehen« ohne passendes »Kommen« bleibt
  unvollständig; daraus wird keine Schicht erfunden.

- **Die Pause wird über die ganze Schicht gerechnet, nicht je Hälfte.** Die
  Trennung an Mitternacht ist eine Zuordnung zu Kalendertagen, keine
  Unterbrechung der Arbeit. Abgezogen wird der Betrag vollständig auf der
  Hälfte, in der die Schicht **endet** – dort ist die Schwelle erreicht. Eine
  Nachtschicht von acht Stunden ergibt damit dasselbe wie acht Stunden am Tag.

  Bis 07.09.2026 wurde je Hälfte gerechnet: 22:00–06:00 zerfiel in 2 h + 6 h,
  beide unter der Schwelle, also **gar keine** Pause – dreiviertel Stunden mehr
  als bei derselben Arbeitszeit am Tag. Festgehalten in
  `scripts/dev/faelle/06_nachtschicht.php`, das Nacht- und Tagschicht gleicher
  Länge gegeneinander hält.

## 5. Tageswerte und Korrekturfelder

Für jede Kombination Mitarbeiter + Datum gibt es eine Zeile in
`tageswerte_mitarbeiter`. Ablauf je Tag: Blöcke bilden → Rundung je Block →
Pausenregeln je Block → IST je Block berechnen und aufsummieren.

Aggregierte Rohzeiten (nur für die schnelle Übersicht, **nicht** Grundlage
der IST-Berechnung): `kommen_roh` = erstes Kommen, `gehen_roh` = letztes Gehen.

Korrektur- und Auswertungsfelder:

- `kommen_korr` / `gehen_korr` (aggregiert, aus erstem/letztem Block)
- `pause_korr_minuten` (Summe über alle Blöcke, manuell überschreibbar)
- `ist_stunden` (Summe IST aller Blöcke nach Rundung und Pausenabzug)
- bezahlte Abwesenheiten je Tag:
  - `arzt_stunden`
  - `krank_lfz_stunden` + `kennzeichen_krank_lfz`
  - `krank_kk_stunden` + `kennzeichen_krank_kk`
  - `feiertag_stunden` + `kennzeichen_feiertag` – **nicht gespeichert:** keine
    Stelle der Anwendung schreibt diese zwei Spalten. Der Feiertag entsteht in
    `ReportService` je Anzeige aus dem Kalender (`feiertag`, bundesweit), mit
    Tagessoll als Stundenwert; hat der Tag Arbeitszeit, bleiben die
    Feiertagsstunden auf 0,00. Andere Kennzeichen (Arzt, Krank, Sonstiges)
    behalten Vorrang. Gefüllte Spalten im Bestand sind also Import- oder
    Handkorrekturdaten – genau darauf zielt die Feiertag+Arbeitszeit-Prüfung
    (P-2026-08-17-24).
  - `urlaub_stunden` + `kennzeichen_urlaub` (Betriebsferien zählen als Urlaub,
    i. d. R. 8,00 h/Tag)
  - `kurzarbeit_stunden` + `kennzeichen_kurzarbeit`
  - `sonstige_stunden` + `kennzeichen_sonstiges` (reine Stundenzahl; Kürzel
    bzw. Begründung steht im Feld `kommentar`, z. B. `BF`, `SoU`,
    `SoU: <Text>`)
  - **Geplant:** `sonderurlaub_stunden` + `kennzeichen_sonderurlaub` +
    `sonderurlaub_begruendung` (Migration nötig; bis dahin über
    `sonstige_stunden` abbilden)

### Fachregeln zu den Abwesenheiten

**Krank LFZ vs. Krank KK**

- LFZ = Lohnfortzahlung (typisch erste 6 Wochen), KK = Krankenkasse (danach).
- Pflegbar **pro Mitarbeiter** als Zeitraum/Krankfall (Backend-Maske) und
  zusätzlich als Tages-Override.
- Pro Tag darf nur **eine** Variante aktiv sein, nie beide.
- Die Anwendung darf den Wechsel nach 6 Wochen **vorschlagen**; die Umschaltung
  bleibt **manuell**.

**Kurzarbeit**

- Eigene Spalte im PDF (`kurzarbeit_stunden`).
- Pflegbar als Zeitraum-Plan (firmenweit oder mitarbeiterbezogen; einzelne Tage,
  Woche, ganzer Monat) und als Tages-Override in der Korrekturmaske.
- **Kurzarbeit zählt wie gearbeitete Zeit** und kürzt das Soll **nicht**. Die
  Stunden stehen in der eigenen Spalte, nicht in der IST-Spalte, gehen aber in
  die Monatssumme ein – dadurch entstehen keine Minusstunden durch Kurzarbeit.
  Siehe [auswertung_und_pdf.md](auswertung_und_pdf.md), Abschnitt 4.

**Sonderurlaub (SoU)**

- Wird als *Sonstiges* gebucht: `sonstige_stunden` (z. B. 8,00) +
  `kennzeichen_sonstiges = 1`.
- Kürzel/Grund im Feld `kommentar` (`SoU` bzw. `SoU: <Begruendung>`).
- In der Tagesmaske gibt es einen Schnell-Haken (setzt Default-Stunden auf 8,00
  bzw. Tages-Soll; Begründung optional oder Pflicht je Konfiguration).

### Flags „manuell geändert" (für die PDF-Markierung)

- `zeitbuchung.manuell_geaendert` – pro Rohbuchung
- `tageswerte_mitarbeiter.rohdaten_manuell_geaendert` – wenn an Rohbuchungen
  des Tages gearbeitet wurde
- `tageswerte_mitarbeiter.felder_manuell_geaendert` – wenn Tagesfelder
  (Pause, Abwesenheiten) manuell gesetzt oder überschrieben wurden

## 6. Backend-Korrekturmaske

Berechtigte (z. B. `Chef`, `Personalbuero`, Rollen mit Edit-Recht) können je
Mitarbeiter und Datum:

1. die aggregierten Rohzeiten einsehen,
2. die zugrunde liegenden `zeitbuchung`-Einträge sehen,
3. Einträge hinzufügen, ändern, löschen.

Zusätzlich gibt es **Tages-Checkboxen mit Stundenfeldern**:

- `Urlaub` (Default 8,00 bzw. Tages-Soll; Kürzel/Grund optional in `kommentar`)
- `Kurzarbeit` (Default aus dem Kurzarbeit-Plan, falls vorhanden)
- `Krank LFZ` / `Krank KK` – **gegenseitig ausschließend**, Umschaltung manuell
- `Sonstiges` (Stundenfeld) + Auswahl Grund (konfigurierbar, z. B. `SoU`) +
  Begründung → `sonstige_stunden` + `kennzeichen_sonstiges = 1`, Kürzel in
  `kommentar`
- optional Arzt / Feiertag, je nach Berechtigung

**Betriebsferien und Feiertage** werden aus dem Firmenkalender automatisch
gesetzt. Betriebsferien gelten als Urlaub (`BF`) und sind **kein** klickbarer
Tages-Haken; in der Tagesmaske erscheinen sie nur als Info/Badge (optional mit
Admin-Ausnahme).

Änderungen an Rohbuchungen setzen `zeitbuchung.manuell_geaendert = 1` (im PDF
rot markiert). Änderungen an Tagesfeldern setzen
`felder_manuell_geaendert = 1` (ebenfalls rot) und **müssen mit Begründung
geloggt werden**.

### Zeitraum-Assistenten (Routineformulare)

**Kurzarbeit-Plan** (firmenweit oder mitarbeiterbezogen): Zeitraum
`von_datum`–`bis_datum` (optional Wochentage), Modus `stunden` oder `prozent`,
Wert (z. B. 4,00 h oder 50 %), Kommentar. Der Recalc-Service wendet den Plan auf
Tage **ohne** Tages-Override an und befüllt `kurzarbeit_stunden` /
`kennzeichen_kurzarbeit`.

**Krankheits-Zeiträume (LFZ/KK) pro Mitarbeiter:** Zeitraum, Phase `LFZ` oder
`KK` (bei Wechsel zwei Zeiträume), Stunden pro Tag (Default 8,00 bzw.
Tages-Soll), optionaler Vorschlag „Wechsel nach 6 Wochen" (endgültig manuell).
Der Recalc-Service befüllt je Tag entweder `krank_lfz_*` oder `krank_kk_*`.

**Sonstiges-Zeiträume** (z. B. Sonderurlaub): Zeitraum + Grund-Code aus der
Konfiguration + Default-Stunden → schreibt `sonstige_stunden`,
`kennzeichen_sonstiges` und `kommentar`.

### Konfiguration „Sonstiges-Gründe"

Damit später weitere Fälle ohne Codeänderung dazukommen, gibt es eine
konfigurierbare Liste (Tabelle z. B. `sonstiges_grund`): `code` (kurz, z. B.
`SoU`), `titel`, `default_stunden`, `requires_begruendung` (0/1), `aktiv` (0/1),
Sortierung. Sie steuert die Schnell-Haken und Dropdowns in der Tagesmaske und
die Default-Befüllung von `sonstige_stunden` + `kommentar`.

## 7. Audit-Trail bei manuellen Korrekturen (Pflicht)

Rohdaten bleiben grundsätzlich erhalten. Jede manuelle Korrektur muss
**auditierbar** sein:

- wer geändert hat (Mitarbeiter-ID),
- wann,
- welche Felder (alt → neu),
- **Begründung als Pflichtfeld**.

UI und PDF müssen Korrekturen markieren (z. B. Sternchen oder Label
„korrigiert") und die Änderungsinfo abrufbar machen.

Empfohlenes DB-Design: `zeit_korrektur_log` mit `id`, `mitarbeiter_id`
(betroffen), `datum`, `feld`, `wert_alt`, `wert_neu`,
`geaendert_von_mitarbeiter_id`, `begruendung`, `geaendert_am` – alternativ
feldbasiert pro `zeitbuchung_id`.

`Ko.Korr` und `Ge.Korr` werden **nicht direkt** von Hand geändert, sondern nur
über die Rundung und über Änderungen an den Rohdaten beeinflusst.
