<?php
declare(strict_types=1);

/**
 * Faelle fuer Schichten ueber Mitternacht.
 *
 * **Die Regel** (`docs/fachregeln/zeit_rundung_pausen.md`, Abschnitt 4a): Die
 * Auswertung trennt eine Nachtschicht an Mitternacht, damit jede Stunde einem
 * Kalendertag gehoert. Die **Pause** wird trotzdem ueber die ganze Schicht
 * gerechnet und faellt auf die Haelfte, in der die Schicht endet.
 *
 * **Warum es diesen Fall gibt.** Bis zum 07.09.2026 wurde die Pause je Haelfte
 * gerechnet. Eine Nachtschicht von 22:00 bis 06:00 zerfaellt in 2 h + 6 h -
 * beide unter der Sechs-Stunden-Schwelle, also **gar keine** Pause. Dieselben
 * acht Stunden am Tag kosteten 45 Minuten. Der Nachtarbeiter bekam fuer
 * dieselbe Arbeitszeit dreiviertel Stunden mehr bezahlt.
 *
 * **Was hier geprueft wird.** Nicht die absolute Pausenlaenge - die haengt an
 * Schwellen und Fenstern und gehoert zu `02_pausen`. Geprueft wird die
 * Gleichbehandlung: **Nachtschicht und Tagschicht derselben Laenge muessen
 * dasselbe ergeben.** Diese Aussage bleibt richtig, auch wenn jemand spaeter
 * die Schwellen aendert.
 */

return static function (Pruefgruppe $gruppe): void {
    $db = Database::getInstanz();
    $report = ReportService::getInstanz();

    // Ohne betriebliche Fenster: Sie liegen zu festen Uhrzeiten und traefen
    // Tag- und Nachtschicht verschieden - das waere ein anderer Fall.
    $db->ausfuehren('DELETE FROM pausenfenster');

    $jahr  = 2028;
    $monat = 3;

    /**
     * Legt einen Probe-Mitarbeiter mit genau diesen Buchungen an und liefert
     * die Summe aus Ist und Pause ueber alle Bloecke des Monats.
     *
     * @param array<int,array{0:string,1:string}> $buchungen typ + Zeitstempel
     * @return array{ist:float,pause:float,bloecke:int}
     */
    $messe = static function (array $buchungen) use ($db, $report, $jahr, $monat): array {
        $pnr = 'PRUEF-T140-NACHT';

        $alt = $db->fetchEine('SELECT id FROM mitarbeiter WHERE personalnummer = :p', ['p' => $pnr]);
        if (is_array($alt) && isset($alt['id'])) {
            $altId = (int)$alt['id'];
            foreach (['zeitbuchung', 'tageswerte_mitarbeiter', 'monatswerte_mitarbeiter'] as $tabelle) {
                $db->ausfuehren("DELETE FROM {$tabelle} WHERE mitarbeiter_id = :m", ['m' => $altId]);
            }
            $db->ausfuehren('DELETE FROM mitarbeiter WHERE id = :m', ['m' => $altId]);
        }

        $db->ausfuehren(
            'INSERT INTO mitarbeiter
                (personalnummer, vorname, nachname, eintrittsdatum, wochenarbeitszeit,
                 urlaub_monatsanspruch, aktiv, ist_login_berechtigt)
             VALUES (:p, \'Probe\', \'Nacht\', \'2025-01-01\', 40.00, 2.50, 1, 0)',
            ['p' => $pnr]
        );
        $mid = (int)$db->letzteInsertId();

        foreach ($buchungen as $b) {
            $db->ausfuehren(
                'INSERT INTO zeitbuchung (mitarbeiter_id, typ, zeitstempel, quelle, manuell_geaendert)
                 VALUES (:m, :t, :z, \'import\', 0)',
                ['m' => $mid, 't' => $b[0], 'z' => $b[1]]
            );
        }

        $daten = $report->holeMonatsdatenFuerMitarbeiter($mid, $jahr, $monat);

        $ist = 0.0;
        $pause = 0.0;
        $anzahl = 0;
        foreach (($daten['tageswerte'] ?? []) as $tag) {
            foreach (($tag['arbeitsbloecke'] ?? []) as $block) {
                if (!is_array($block) || !isset($block['ist_stunden']) || $block['ist_stunden'] === null) {
                    continue;
                }
                $ist   += (float)$block['ist_stunden'];
                $pause += (float)($block['pause_stunden'] ?? 0);
                $anzahl++;
            }
        }

        foreach (['zeitbuchung', 'tageswerte_mitarbeiter', 'monatswerte_mitarbeiter'] as $tabelle) {
            $db->ausfuehren("DELETE FROM {$tabelle} WHERE mitarbeiter_id = :m", ['m' => $mid]);
        }
        $db->ausfuehren('DELETE FROM mitarbeiter WHERE id = :m', ['m' => $mid]);

        return ['ist' => round($ist, 2), 'pause' => round($pause, 2), 'bloecke' => $anzahl];
    };

    $auf2 = static fn (float $wert): float => round($wert, 2);

    // -----------------------------------------------------------------
    // Acht Stunden, einmal nachts, einmal tags
    // -----------------------------------------------------------------
    $nacht8 = $messe([
        ['kommen', sprintf('%04d-%02d-08 22:00:00', $jahr, $monat)],
        ['gehen',  sprintf('%04d-%02d-09 06:00:00', $jahr, $monat)],
    ]);
    $tag8 = $messe([
        ['kommen', sprintf('%04d-%02d-08 07:00:00', $jahr, $monat)],
        ['gehen',  sprintf('%04d-%02d-08 15:00:00', $jahr, $monat)],
    ]);

    $gruppe->pruefe(
        'Nachtschicht wird an Mitternacht in zwei Bloecke geteilt',
        2,
        $nacht8['bloecke']
    );
    $gruppe->pruefe(
        'Tagschicht bleibt ein Block',
        1,
        $tag8['bloecke']
    );
    $gruppe->pruefe(
        '8h nachts ergeben dieselbe Pause wie 8h tags',
        $auf2($tag8['pause']),
        $auf2($nacht8['pause'])
    );
    $gruppe->pruefe(
        '8h nachts ergeben dieselbe Arbeitszeit wie 8h tags',
        $auf2($tag8['ist']),
        $auf2($nacht8['ist'])
    );
    $gruppe->pruefe(
        '8h nachts: ueberhaupt eine Pause abgezogen',
        true,
        $nacht8['pause'] > 0.0
    );

    // -----------------------------------------------------------------
    // Zehn Stunden - die zweite Schwelle muss ueber die ganze Schicht greifen
    // -----------------------------------------------------------------
    $nacht10 = $messe([
        ['kommen', sprintf('%04d-%02d-08 20:00:00', $jahr, $monat)],
        ['gehen',  sprintf('%04d-%02d-09 06:00:00', $jahr, $monat)],
    ]);
    $tag10 = $messe([
        ['kommen', sprintf('%04d-%02d-08 06:00:00', $jahr, $monat)],
        ['gehen',  sprintf('%04d-%02d-08 16:00:00', $jahr, $monat)],
    ]);

    $gruppe->pruefe(
        '10h nachts ergeben dieselbe Pause wie 10h tags',
        $auf2($tag10['pause']),
        $auf2($nacht10['pause'])
    );
    $gruppe->pruefe(
        '10h nachts: mehr Pause als bei 8h (zweite Schwelle greift)',
        true,
        $nacht10['pause'] > $nacht8['pause']
    );

    // -----------------------------------------------------------------
    // Kurze Nachtschicht - unter der Schwelle bleibt es bei null
    // -----------------------------------------------------------------
    $nacht3 = $messe([
        ['kommen', sprintf('%04d-%02d-08 23:00:00', $jahr, $monat)],
        ['gehen',  sprintf('%04d-%02d-09 02:00:00', $jahr, $monat)],
    ]);

    $gruppe->pruefe(
        '3h nachts: keine Pause',
        0.0,
        $auf2($nacht3['pause'])
    );
    $gruppe->pruefe(
        '3h nachts: die vollen drei Stunden zaehlen',
        3.0,
        $auf2($nacht3['ist'])
    );

    // -----------------------------------------------------------------
    // Nachtschicht, die versehentlich ganz auf einem Datum steht
    // -----------------------------------------------------------------
    // Kommen 22:00 und Gehen 06:00 am **selben** Tag - so entsteht es, wenn
    // jemand eine Schicht von Hand nachtraegt. Bis 07.09.2026 ergab der Tag
    // 0,00 h: Die Buchungen kommen nach Zeit sortiert, das fruehe Gehen lag
    // also vor dem Kommen und galt als verwaist.
    $falschesDatum = $messe([
        ['kommen', sprintf('%04d-%02d-08 22:00:00', $jahr, $monat)],
        ['gehen',  sprintf('%04d-%02d-08 06:00:00', $jahr, $monat)],
    ]);

    $gruppe->pruefe(
        'Nachtschicht mit falschem Datum ergibt dieselbe Arbeitszeit',
        $auf2($nacht8['ist']),
        $auf2($falschesDatum['ist'])
    );
    $gruppe->pruefe(
        'Nachtschicht mit falschem Datum ergibt dieselbe Pause',
        $auf2($nacht8['pause']),
        $auf2($falschesDatum['pause'])
    );

    // Gegenprobe 1: Ein vergessenes Einstempeln darf **nicht** repariert
    // werden - ein Gehen allein ist keine Nachtschicht.
    $nurGehen = $messe([
        ['gehen', sprintf('%04d-%02d-08 15:00:00', $jahr, $monat)],
    ]);
    $gruppe->pruefe(
        'Nur ein Gehen bleibt unvollstaendig (keine erfundene Schicht)',
        0.0,
        $auf2($nurGehen['ist'])
    );

    // Gegenprobe 2: Liegen die beiden zu weit auseinander (hier 14 Stunden),
    // ist es keine Schicht, sondern zwei Fehler.
    $zuWeitAuseinander = $messe([
        ['gehen',  sprintf('%04d-%02d-08 06:00:00', $jahr, $monat)],
        ['kommen', sprintf('%04d-%02d-08 16:00:00', $jahr, $monat)],
    ]);
    $gruppe->pruefe(
        '14 Stunden Abstand werden nicht zur Schicht zusammengezogen',
        0.0,
        $auf2($zuWeitAuseinander['ist'])
    );
};
