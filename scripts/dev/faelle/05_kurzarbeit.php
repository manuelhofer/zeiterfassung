<?php
declare(strict_types=1);

/**
 * Faelle zu Kurzarbeit im Monatsreport (B-038).
 *
 * **Die Regel** (`docs/fachregeln/auswertung_und_pdf.md`): Kurzarbeit zaehlt
 * nicht als IST, sie reduziert das Soll. Beides gleichzeitig waere doppelt
 * gezaehlt - jede Kurzarbeitsstunde verbessert die Differenz dann um zwei
 * Stunden statt um eine.
 *
 * **Warum es diesen Fall gibt.** Genau das war am 06.09.2026 der Zustand:
 * Die Kopfzeile der Monatsuebersicht rechnete richtig (B-038 war dort
 * behoben), das Monats-PDF und die Monatszusammenfassung daneben zaehlten
 * Kurzarbeit zusaetzlich als geleistete Zeit. Auf einer Seite standen zwei
 * Differenzen, und die im PDF - dem Dokument, das den Betrieb verlaesst - war
 * die falsche.
 *
 * **Warum hier gemessen und nicht geraten wird.** Absolute Sollwerte
 * ("Differenz -124,70") haengen an Sollstunden-Berechnung, Feiertagen und
 * Arbeitstagen des gewaehlten Monats; weicht so eine Zahl ab, weiss niemand,
 * ob der Code oder die Erwartung falsch ist. Stattdessen wird derselbe Monat
 * zweimal gerechnet - einmal ohne, einmal mit Kurzarbeit - und die *Aenderung*
 * geprueft. Die haelt die Regel fest, ohne eine einzige Zahl vorwegzunehmen:
 *
 *   - `summen` bleibt gleich  (Kurzarbeit ist kein IST),
 *   - `sollstunden` sinkt um genau die Kurzarbeitsstunden,
 *   - `differenz` steigt um genau die Kurzarbeitsstunden (nicht um das
 *     Doppelte - das war der Fehler),
 *   - `differenz` = `summen` - `sollstunden`, in beiden Laeufen.
 *
 * Ein Probe-Mitarbeiter, der nur diesen Faellen gehoert, und ein Monat weit in
 * der Zukunft: So stoert der Fall keine anderen Daten und wird von keinem
 * Monatsabschluss beruehrt.
 */

return static function (Pruefgruppe $gruppe): void {
    $db = Database::getInstanz();
    $report = ReportService::getInstanz();

    $personalnummer = 'PRUEF-T140-KURZARBEIT';

    // Ein Monat ohne Feiertage in Deutschland und weit genug weg, dass ihn
    // niemand versehentlich abschliesst.
    $jahr  = 2028;
    $monat = 3;

    $arbeitstag   = sprintf('%04d-%02d-02', $jahr, $monat); // Donnerstag
    $kurzarbeitstag = sprintf('%04d-%02d-03', $jahr, $monat); // Freitag

    $istStunden        = 8.00;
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
     * @return array{soll:float,summen:float,differenz:float,kurzarbeit:float}
     */
    $lies = static function () use ($report, $mitarbeiterId, $jahr, $monat): array {
        $daten = $report->holeMonatsdatenFuerMitarbeiter($mitarbeiterId, $jahr, $monat);
        $z = $daten['monatszusammenfassung'] ?? [];

        $zahl = static fn (string $schluessel): float =>
            (float)str_replace(',', '.', (string)($z[$schluessel] ?? '0'));

        return [
            'soll'       => $zahl('sollstunden'),
            'summen'     => $zahl('summen'),
            'differenz'  => $zahl('differenz'),
            'kurzarbeit' => $zahl('kurzarbeit'),
        ];
    };

    $auf2 = static fn (float $wert): float => round($wert, 2);

    // -----------------------------------------------------------------
    // Lauf 1: ein normaler Arbeitstag, keine Kurzarbeit
    // -----------------------------------------------------------------
    // Echte Buchungen, nicht nur ein Tageswert: Die IST-Summe entsteht in
    // `holeMonatsdatenFuerMitarbeiter()` aus den Arbeitsbloecken, und die
    // stammen aus `zeitbuchung` (`holeArbeitsbloeckeProTagFuerMonat()`). Eine
    // Zeile in `tageswerte_mitarbeiter` allein zaehlt dort **nicht** mit -
    // dann waere die Ausgangslage 0,00 und der Fall schwaecher als noetig.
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
    // herauskommt, gehoert zu den Pausenfaellen (02_pausen) und nicht hierher.
    // Fuer diesen Fall zaehlt nur, dass die Ausgangslage nicht 0,00 ist:
    // sonst waere „Summen bleiben unveraendert" weiter unten wertlos.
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
        'Kurzarbeitsstunden werden ausgewiesen',
        $auf2($kurzarbeitStunden),
        $auf2($mit['kurzarbeit'])
    );
    $gruppe->pruefe(
        'Kurzarbeit zaehlt nicht als IST: Summen bleiben unveraendert',
        $auf2($ohne['summen']),
        $auf2($mit['summen'])
    );
    $gruppe->pruefe(
        'Kurzarbeit reduziert das Soll um genau ihre Stunden',
        $auf2($ohne['soll'] - $kurzarbeitStunden),
        $auf2($mit['soll'])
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

    // -----------------------------------------------------------------
    // Aufraeumen: Der naechste Lauf soll dieselbe Ausgangslage vorfinden.
    // -----------------------------------------------------------------
    $db->ausfuehren('DELETE FROM zeitbuchung WHERE mitarbeiter_id = :mid', ['mid' => $mitarbeiterId]);
    $db->ausfuehren('DELETE FROM tageswerte_mitarbeiter WHERE mitarbeiter_id = :mid', ['mid' => $mitarbeiterId]);
    $db->ausfuehren('DELETE FROM monatswerte_mitarbeiter WHERE mitarbeiter_id = :mid', ['mid' => $mitarbeiterId]);
    $db->ausfuehren('DELETE FROM mitarbeiter WHERE id = :mid', ['mid' => $mitarbeiterId]);
};
