<?php
declare(strict_types=1);

/**
 * Faelle zu Kurzarbeit im Monatsreport.
 *
 * **Die Regel** (Ansage vom 06.09.2026, seither in
 * `docs/fachregeln/auswertung_und_pdf.md`, Abschnitt 4): Kurzarbeit zaehlt wie
 * gearbeitete Zeit. Sie geht in die Monatssumme ein und kuerzt das Soll
 * **nicht**. Auf dem Zettel steht sie in ihrer eigenen Spalte, nicht in der
 * IST-Spalte - dort bleibt nur, was gestempelt wurde.
 *
 * **Warum es diesen Fall gibt.** Der Code hat bis dahin *beides* getan: Er zog
 * die Kurzarbeitsstunden vom Soll ab **und** schrieb sie in der
 * Zusammenfassung gut. Jede Kurzarbeitsstunde wirkte damit doppelt. Beim
 * Versuch, das aufzuloesen, wurde am 06.09.2026 zuerst die falsche Haelfte
 * entfernt (P-2026-09-06-16, zurueckgenommen in -20), weil Fachregel und
 * Bugliste die falsche Aussage trugen. Dieser Fall haelt jetzt fest, was
 * wirklich gilt - damit die naechste Aenderung an derselben Rechnung nicht
 * wieder von der Dokumentation in die Irre gefuehrt wird.
 *
 * **Warum gemessen und nicht geraten wird.** Absolute Sollwerte haengen an
 * Arbeitstagen, Feiertagen und Wochenarbeitszeit des gewaehlten Monats; weicht
 * so eine Zahl ab, weiss niemand, ob der Code oder die Erwartung falsch ist.
 * Stattdessen wird derselbe Monat zweimal gerechnet - einmal ohne, einmal mit
 * Kurzarbeit - und die *Aenderung* geprueft:
 *
 *   - `sollstunden` bleibt gleich  (Kurzarbeit kuerzt das Soll nicht),
 *   - `iststunden` bleibt gleich   (die IST-Spalte zeigt nur Gestempeltes),
 *   - `kurzarbeit` weist die Stunden aus,
 *   - `summen` steigt um genau diese Stunden,
 *   - `differenz` verbessert sich um genau diese Stunden - einfach, nicht
 *     doppelt und nicht gar nicht,
 *   - `differenz` = `summen` - `sollstunden`, in beiden Laeufen.
 *
 * Dazu drei Faelle, die die **zweite** Rechnung derselben Seite gegen die
 * erste halten: `monatswerte` speist die Kopfzeile der Monatsuebersicht und
 * den Wert, den der Monatsabschluss ins Stundenkonto bucht. Genau dort lagen
 * die beiden Zahlen am 06.09.2026 auseinander.
 */

return static function (Pruefgruppe $gruppe): void {
    $db = Database::getInstanz();
    $report = ReportService::getInstanz();

    $personalnummer = 'PRUEF-T140-KURZARBEIT';

    // Ein Monat ohne gesetzliche Feiertage und weit genug weg, dass ihn
    // niemand versehentlich abschliesst.
    $jahr  = 2028;
    $monat = 3;

    $arbeitstag     = sprintf('%04d-%02d-02', $jahr, $monat); // Donnerstag
    $kurzarbeitstag = sprintf('%04d-%02d-03', $jahr, $monat); // Freitag

    $kurzarbeitStunden = 4.00;

    // -----------------------------------------------------------------
    // Probe-Mitarbeiter frisch aufsetzen
    // -----------------------------------------------------------------
    $altId = $db->fetchEine(
        'SELECT id FROM mitarbeiter WHERE personalnummer = :pnr',
        ['pnr' => $personalnummer]
    );
    if (is_array($altId) && isset($altId['id'])) {
        $mid = (int)$altId['id'];
        $db->ausfuehren('DELETE FROM zeitbuchung WHERE mitarbeiter_id = :mid', ['mid' => $mid]);
        $db->ausfuehren('DELETE FROM tageswerte_mitarbeiter WHERE mitarbeiter_id = :mid', ['mid' => $mid]);
        $db->ausfuehren('DELETE FROM monatswerte_mitarbeiter WHERE mitarbeiter_id = :mid', ['mid' => $mid]);
        $db->ausfuehren('DELETE FROM mitarbeiter WHERE id = :mid', ['mid' => $mid]);
    }

    $db->ausfuehren(
        'INSERT INTO mitarbeiter
            (personalnummer, vorname, nachname, eintrittsdatum, wochenarbeitszeit,
             urlaub_monatsanspruch, aktiv, ist_login_berechtigt)
         VALUES (:pnr, \'Probe\', \'Kurzarbeit\', \'2025-01-01\', 40.00, 2.50, 1, 0)',
        ['pnr' => $personalnummer]
    );
    $mitarbeiterId = (int)$db->letzteInsertId();

    if ($mitarbeiterId <= 0) {
        $gruppe->fehler('Probe-Mitarbeiter anlegen', 'Keine Insert-ID erhalten.');

        return;
    }

    /**
     * Liest die Monatszusammenfassung als Gleitkommazahlen.
     *
     * @return array{soll:float,ist:float,summen:float,differenz:float,kurzarbeit:float}
     */
    $lies = static function () use ($report, $mitarbeiterId, $jahr, $monat): array {
        $daten = $report->holeMonatsdatenFuerMitarbeiter($mitarbeiterId, $jahr, $monat);
        $z = $daten['monatszusammenfassung'] ?? [];

        $zahl = static fn (string $schluessel): float =>
            (float)str_replace(',', '.', (string)($z[$schluessel] ?? '0'));

        // `monatswerte` ist die zweite Rechnung derselben Seite: Aus ihr kommt
        // die Kopfzeile der Monatsuebersicht **und** der Wert, den der
        // Monatsabschluss ins Stundenkonto bucht. Sie muss dasselbe sagen wie
        // die Zusammenfassung - sonst steht auf einer Seite zweierlei und das
        // Stundenkonto bekommt die andere Zahl.
        $mw = $daten['monatswerte'] ?? [];
        $mwZahl = static fn (string $schluessel): float =>
            (float)str_replace(',', '.', (string)($mw[$schluessel] ?? '0'));

        return [
            'soll'       => $zahl('sollstunden'),
            'ist'        => $zahl('iststunden'),
            'summen'     => $zahl('summen'),
            'differenz'  => $zahl('differenz'),
            'kurzarbeit' => $zahl('kurzarbeit'),
            'mw_soll'    => $mwZahl('sollstunden'),
            'mw_summe'   => $mwZahl('iststunden'),
            'mw_diff'    => $mwZahl('differenzstunden'),
        ];
    };

    $auf2 = static fn (float $wert): float => round($wert, 2);

    // -----------------------------------------------------------------
    // Lauf 1: ein normaler Arbeitstag, keine Kurzarbeit
    // -----------------------------------------------------------------
    // Echte Buchungen, nicht nur ein Tageswert: Die IST-Summe entsteht in
    // `holeMonatsdatenFuerMitarbeiter()` aus den Arbeitsbloecken, und die
    // stammen aus `zeitbuchung`. Eine Zeile in `tageswerte_mitarbeiter` allein
    // zaehlt dort nicht mit - dann waere die Ausgangslage 0,00 und der
    // Vergleich weiter unten wertlos.
    $db->ausfuehren(
        'INSERT INTO zeitbuchung (mitarbeiter_id, typ, zeitstempel, quelle, manuell_geaendert)
         VALUES (:mid, \'kommen\', :kommen, \'import\', 0),
                (:mid2, \'gehen\', :gehen, \'import\', 0)',
        [
            'mid'    => $mitarbeiterId,
            'mid2'   => $mitarbeiterId,
            'kommen' => $arbeitstag . ' 07:00:00',
            'gehen'  => $arbeitstag . ' 15:00:00',
        ]
    );

    $ohne = $lies();

    // Bewusst keine feste Zahl: Aus 07:00-15:00 werden nicht 8,00, sondern
    // 7,50 - die Pausenregel zieht eine halbe Stunde ab. Welche Zahl dabei
    // herauskommt, gehoert zu den Pausenfaellen (02_pausen). Hier zaehlt nur,
    // dass die Ausgangslage nicht 0,00 ist.
    $gruppe->pruefe(
        'Ohne Kurzarbeit: der Arbeitstag steht ueberhaupt in den Summen',
        true,
        $ohne['summen'] > 0.0
    );
    $gruppe->pruefe(
        'Ohne Kurzarbeit: Differenz ist Summen minus Soll',
        $auf2($ohne['summen'] - $ohne['soll']),
        $auf2($ohne['differenz'])
    );
    $gruppe->pruefe(
        'Ohne Kurzarbeit: keine Kurzarbeitsstunden ausgewiesen',
        0.0,
        $auf2($ohne['kurzarbeit'])
    );

    // -----------------------------------------------------------------
    // Lauf 2: derselbe Monat, ein Tag mit Kurzarbeit dazu
    // -----------------------------------------------------------------
    $db->ausfuehren(
        'INSERT INTO tageswerte_mitarbeiter
            (mitarbeiter_id, datum, ist_stunden, kurzarbeit_stunden, kennzeichen_kurzarbeit)
         VALUES (:mid, :datum, 0.00, :ka, 1)',
        ['mid' => $mitarbeiterId, 'datum' => $kurzarbeitstag, 'ka' => $kurzarbeitStunden]
    );

    $mit = $lies();

    $gruppe->pruefe(
        'Kurzarbeitsstunden werden in der eigenen Zeile ausgewiesen',
        $auf2($kurzarbeitStunden),
        $auf2($mit['kurzarbeit'])
    );
    $gruppe->pruefe(
        'Kurzarbeit kuerzt das Soll nicht',
        $auf2($ohne['soll']),
        $auf2($mit['soll'])
    );
    $gruppe->pruefe(
        'Kurzarbeit steht nicht in der IST-Spalte',
        $auf2($ohne['ist']),
        $auf2($mit['ist'])
    );
    $gruppe->pruefe(
        'Kurzarbeit zaehlt wie gearbeitete Zeit: Summen steigen um ihre Stunden',
        $auf2($ohne['summen'] + $kurzarbeitStunden),
        $auf2($mit['summen'])
    );
    $gruppe->pruefe(
        'Kurzarbeit verbessert die Differenz einfach, nicht doppelt',
        $auf2($ohne['differenz'] + $kurzarbeitStunden),
        $auf2($mit['differenz'])
    );
    $gruppe->pruefe(
        'Mit Kurzarbeit: Differenz bleibt Summen minus Soll',
        $auf2($mit['summen'] - $mit['soll']),
        $auf2($mit['differenz'])
    );

    // Die zweite Rechnung derselben Seite muss dasselbe sagen.
    $gruppe->pruefe(
        'Kopfzeile und Zusammenfassung nennen dasselbe Soll',
        $auf2($mit['soll']),
        $auf2($mit['mw_soll'])
    );
    $gruppe->pruefe(
        'Kopfzeile und Zusammenfassung nennen dieselbe Summe',
        $auf2($mit['summen']),
        $auf2($mit['mw_summe'])
    );
    $gruppe->pruefe(
        'Kopfzeile und Zusammenfassung nennen dieselbe Differenz',
        $auf2($mit['differenz']),
        $auf2($mit['mw_diff'])
    );

    // -----------------------------------------------------------------
    // Aufraeumen: Der naechste Lauf soll dieselbe Ausgangslage vorfinden.
    // -----------------------------------------------------------------
    $db->ausfuehren('DELETE FROM zeitbuchung WHERE mitarbeiter_id = :mid', ['mid' => $mitarbeiterId]);
    $db->ausfuehren('DELETE FROM tageswerte_mitarbeiter WHERE mitarbeiter_id = :mid', ['mid' => $mitarbeiterId]);
    $db->ausfuehren('DELETE FROM monatswerte_mitarbeiter WHERE mitarbeiter_id = :mid', ['mid' => $mitarbeiterId]);
    $db->ausfuehren('DELETE FROM mitarbeiter WHERE id = :mid', ['mid' => $mitarbeiterId]);
};
