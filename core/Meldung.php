<?php
declare(strict_types=1);

/**
 * ===========================================================================
 *  Meldungsseiten - eine Sackgasse mit Ausgang
 * ===========================================================================
 *
 *  Wofuer:
 *      Bis 06.09.2026 antworteten 47 Stellen in den Controllern mit einem
 *      nackten `echo '<p>...</p>'`: kein Kopf, keine Navigation, kein Weg
 *      zurueck. Wer einem Verweis folgte, den er nicht oeffnen darf, sah eine
 *      weisse Seite mit einem Satz in der Standardschrift des Browsers und
 *      kam nur mit dem Zurueck-Knopf wieder heraus. Funktioniert hat es -
 *      erklaert hat es nichts.
 *
 *      Diese Klasse rendert stattdessen eine vollstaendige Seite: dieselbe
 *      Kopfzeile und Navigation wie ueberall, eine Ueberschrift, die sagt,
 *      **was** los ist, der Satz, der sagt **warum**, und mindestens ein
 *      Verweis, der weiterfuehrt.
 *
 *  Vorbild:
 *      `views/arbeitsschritt_katalog/kein_recht.php` - eine Maske, die das
 *      schon immer richtig gemacht hat. Diese Klasse verallgemeinert sie.
 *
 *  Aufruf (benannte Argumente, damit die Aufrufstelle lesbar bleibt):
 *
 *      Meldung::zeige(
 *          ueberschrift: 'Keine Berechtigung',
 *          text: 'Sie haben keine Berechtigung, die Feiertage zu verwalten.',
 *          status: 403,
 *          zurueck: ['?seite=dashboard' => 'Zum Dashboard'],
 *      );
 *
 *  Warum kein Basis-Controller:
 *      Die Controller sind bewusst flach und ohne gemeinsame Oberklasse. Eine
 *      einzufuehren waere ein Umbau von zwanzig Dateien fuer einen Satz Text.
 *      Eine statische Klasse neben `Csrf` und `Logger` passt zum Haus.
 * ===========================================================================
 */
final class Meldung
{
    /**
     * Rendert eine vollstaendige Meldungsseite.
     *
     * @param string                $ueberschrift Was ist los (kurz, als Titel geeignet).
     * @param string                $text         Warum, in einem Satz.
     * @param int                   $status       HTTP-Status; 0 laesst ihn unveraendert.
     * @param array<string,string>  $zurueck      URL => Beschriftung. Leer = nur Dashboard.
     * @param string                $art          'fehler' oder 'hinweis' - steuert nur die Farbe.
     * @param string                $zusatz       Optionaler zweiter Satz (z. B. welches Recht fehlt).
     */
    public static function zeige(
        string $ueberschrift,
        string $text,
        int $status = 0,
        array $zurueck = [],
        string $art = 'fehler',
        string $zusatz = ''
    ): void {
        // Notausgang: Wurde schon etwas ausgeliefert - etwa weil die Meldung
        // mitten in einer Seite oder hinter PDF-Kopfzeilen entsteht -, dann
        // waere ein zweiter Seitenkopf schlimmer als der nackte Satz.
        if (headers_sent()) {
            echo '<p>' . htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</p>';

            return;
        }

        if ($status > 0) {
            http_response_code($status);
        }

        if ($zurueck === []) {
            $zurueck = ['?seite=dashboard' => 'Zum Dashboard'];
        }

        // Die Namen sind bewusst lang: Sie landen im Gueltigkeitsbereich der
        // Maske, in dem auch der Seitenkopf seine Variablen hat.
        $meldungUeberschrift = $ueberschrift;
        $meldungText         = $text;
        $meldungZusatz       = $zusatz;
        $meldungArt          = ($art === 'hinweis') ? 'notice' : 'error';
        $meldungZurueck      = $zurueck;

        require __DIR__ . '/../views/layout/meldung.php';
    }

    /**
     * Der haeufigste Fall: ein fehlendes Recht.
     *
     * `$was` beschreibt die Sache in der Grundform, so dass daraus ein Satz
     * wird: `zeigeKeinRecht('die Feiertage zu verwalten')` ergibt
     * "Sie haben keine Berechtigung, die Feiertage zu verwalten."
     *
     * `$recht` ist der Rechtecode. Er steht in der Meldung, weil die Antwort
     * auf "warum darf ich das nicht" sonst niemand hat - weder der Anwender
     * noch derjenige, den er fragt.
     */
    public static function zeigeKeinRecht(string $was, string $recht = '', array $zurueck = []): void
    {
        $zusatz = '';
        if ($recht !== '') {
            $zusatz = 'Dafür wird das Recht ' . $recht . ' benötigt. '
                . 'Wer es vergeben darf, findet es unter »Mitarbeiter → Rollen & Rechte«.';
        }

        self::zeige(
            ueberschrift: 'Keine Berechtigung',
            text: 'Sie haben keine Berechtigung, ' . $was . '.',
            status: 403,
            zurueck: $zurueck,
            zusatz: $zusatz
        );
    }
}
