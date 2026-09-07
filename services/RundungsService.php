<?php
declare(strict_types=1);

/**
 * RundungsService
 *
 * Wendet konfigurierbare Rundungsregeln aus der Tabelle `zeit_rundungsregel`
 * auf Zeitstempel (Kommen/Gehen) an.
 *
 * Wichtig:
 * - Es wird nichts fest "hart" kodiert; alle Regeln kommen aus der Datenbank.
 * - Pro Aufruf wird die erste passende Regel (niedrigste Priorität zuerst) verwendet.
 */
class RundungsService
{
    private static ?RundungsService $instanz = null;

    private ZeitRundungsregelModel $regelModel;

    /** @var array<int,array<string,mixed>> */
    private array $regelnCache = [];

    private function __construct()
    {
        $this->regelModel = new ZeitRundungsregelModel();
        $this->ladeRegeln();
    }

    public static function getInstanz(): RundungsService
    {
        if (self::$instanz === null) {
            self::$instanz = new self();
        }

        return self::$instanz;
    }

    /**
     * Liest die Regeln neu aus der Datenbank.
     *
     * Im Web spielt das keine Rolle - jede Anfrage baut den Dienst neu auf.
     * Gebraucht wird es dort, wo ein Prozess länger lebt als eine Anfrage und
     * die Regeln zwischendurch geändert werden: im Fachlogik-Prüfskript, das
     * mehrere Regelsätze nacheinander durchrechnet.
     */
    public function regelnNeuLaden(): void
    {
        $this->ladeRegeln();
    }

    /**
     * Lädt alle aktiven Regeln in den Cache.
     */
    private function ladeRegeln(): void
    {
        try {
            $this->regelnCache = $this->regelModel->holeAktiveRegeln();

            // Wenn keine Regeln vorhanden sind, legen wir einmalig sinnvolle Defaults an.
            // (Idempotent: es wird nur geseedet, wenn die Tabelle leer ist.)
            if (empty($this->regelnCache)) {
                if ($this->seedDefaultRegelnWennLeer()) {
                    $this->regelnCache = $this->regelModel->holeAktiveRegeln();
                }
            }
        } catch (\Throwable $e) {
            $this->regelnCache = [];
            Logger::error('Fehler beim Laden der Zeit-Rundungsregeln', [
                'exception' => $e->getMessage(),
            ], null, null, 'rundung');
        }
    }


    /**
     * Legt Default-Rundungsregeln an, wenn die Tabelle `zeit_rundungsregel` leer ist.
     *
     * Default (betriebliche Regel, siehe
     * `docs/fachregeln/zeit_rundung_pausen.md`, Abschnitt 2):
     * - 00:00–07:00 → 30 Minuten, **Kommen auf, Gehen ab**
     * - 07:00–24:00 → 15 Minuten, **Kommen auf, Gehen ab**
     *
     * Beispiele: Ankunft 05:02 → bezahlt ab 05:30; Ankunft 07:02 → ab 07:15;
     * Feierabend 15:14 → 15:00.
     *
     * Bis 07.09.2026 stand hier für beide Bereiche `naechstgelegen`. Damit
     * wurde 05:02 zu 05:00 und 15:14 zu 15:15 – das Gegenteil der Regel, und
     * pro Tag rund 45 Minuten mehr als vorgesehen. Aufgefallen ist es, weil
     * die Fachregel ihr Beispiel nannte und das Programm es nicht erfüllte.
     *
     * **Diese Werte gelten nur für eine leere Tabelle.** Eine bestehende
     * Installation behält ihre Regeln; dort wird unter »Verwaltung →
     * Rundungsregeln« geändert.
     *
     * Hinweis:
     * - Für den letzten Bereich wird `bis_uhrzeit = 23:59:59` genutzt.
     *   Das ist im Formular weiterhin als 23:59 editierbar, und wird bei der
     *   Regelprüfung (exklusives Ende) korrekt als Tagesende interpretiert.
     */
    private function seedDefaultRegelnWennLeer(): bool
    {
        try {
            $db = Database::getInstanz();

            $row = $db->fetchEine('SELECT COUNT(*) AS cnt FROM zeit_rundungsregel');
            $cnt = (int)($row['cnt'] ?? 0);

            if ($cnt > 0) {
                return false;
            }

            // Je Bereich zwei Regeln: eine fuers Kommen, eine fuers Gehen. Die
            // Richtung ist der ganze Punkt - mit `beide` liesse sie sich nicht
            // gegenlaeufig setzen.
            $defaults = [
                ['00:00:00', '07:00:00', 30, 'auf', 'kommen', 1,
                 'Standard: Kommen vor 07:00 auf die nächste halbe Stunde aufrunden (05:02 → 05:30)'],
                ['00:00:00', '07:00:00', 30, 'ab', 'gehen', 2,
                 'Standard: Gehen vor 07:00 auf die halbe Stunde abrunden'],
                ['07:00:00', '23:59:59', 15, 'auf', 'kommen', 3,
                 'Standard: Kommen ab 07:00 auf die nächste Viertelstunde aufrunden (07:02 → 07:15)'],
                ['07:00:00', '23:59:59', 15, 'ab', 'gehen', 4,
                 'Standard: Gehen ab 07:00 auf die Viertelstunde abrunden (15:14 → 15:00)'],
            ];

            foreach ($defaults as [$von, $bis, $einheit, $richtung, $giltFuer, $prio, $beschreibung]) {
                $db->ausfuehren(
                    'INSERT INTO zeit_rundungsregel
                        (von_uhrzeit, bis_uhrzeit, einheit_minuten, richtung, gilt_fuer, prioritaet, aktiv, beschreibung)
                     VALUES (:von, :bis, :einheit, :richtung, :gilt, :prio, 1, :beschreibung)',
                    [
                        'von'          => $von,
                        'bis'          => $bis,
                        'einheit'      => $einheit,
                        'richtung'     => $richtung,
                        'gilt'         => $giltFuer,
                        'prio'         => $prio,
                        'beschreibung' => $beschreibung,
                    ]
                );
            }

            Logger::info('Default-Zeit-Rundungsregeln wurden automatisch angelegt (Tabelle war leer).', [], null, null, 'rundung');

            return true;
        } catch (\Throwable $e) {
            Logger::warn('Default-Zeit-Rundungsregeln konnten nicht automatisch angelegt werden.', [
                'exception' => $e->getMessage(),
            ], null, null, 'rundung');

            return false;
        }
    }

    /**
     * Rundet einen Zeitstempel anhand der konfigurierten Rundungsregeln.
     *
     * @param \DateTimeInterface $zeitstempel
     * @param string              $typ          'kommen' oder 'gehen'
     */
    public function rundeZeitstempel(\DateTimeInterface $zeitstempel, string $typ): \DateTimeImmutable
    {
        $typ = strtolower($typ);
        if ($typ !== 'kommen' && $typ !== 'gehen') {
            // Fallback: keine Rundung
            return \DateTimeImmutable::createFromInterface($zeitstempel);
        }

        $minutenSeitMitternacht = $this->berechneMinutenSeitMitternacht($zeitstempel);

        $regel = $this->findePassendeRegel($minutenSeitMitternacht, $typ);
        if ($regel === null) {
            // Keine passende Regel → keine Rundung
            return \DateTimeImmutable::createFromInterface($zeitstempel);
        }

        $gerundeteMinuten = $this->wendeRegelAn($minutenSeitMitternacht, $regel);

        // Auf gleichen Kalendertag anwenden
        $datum = $zeitstempel->format('Y-m-d');

        $stunden = intdiv($gerundeteMinuten, 60);
        $min     = $gerundeteMinuten % 60;

        $zeitString = sprintf('%s %02d:%02d:00', $datum, $stunden, $min);

        try {
            return new \DateTimeImmutable($zeitString, $zeitstempel->getTimezone());
        } catch (\Throwable $e) {
            // Fallback: ursprünglichen Zeitstempel zurückgeben
            Logger::warn('Fehler bei der Anwendung der Rundungsregel, verwende Originalzeit', [
                'zeit_original' => $zeitstempel->format(DATE_ATOM),
                'zeit_string'   => $zeitString,
                'exception'     => $e->getMessage(),
            ], null, null, 'rundung');

            return \DateTimeImmutable::createFromInterface($zeitstempel);
        }
    }

    /**
     * Findet die erste passende Rundungsregel für eine Tageszeit und Kommen/Gehen-Typ.
     *
     * @param int    $minutenSeitMitternacht
     * @param string $typ                    'kommen' oder 'gehen'
     *
     * @return array<string,mixed>|null
     */
    private function findePassendeRegel(int $minutenSeitMitternacht, string $typ): ?array
    {
        foreach ($this->regelnCache as $regel) {
            $giltFuer = (string)($regel['gilt_fuer'] ?? 'beide');
            if ($giltFuer !== 'beide' && $giltFuer !== $typ) {
                continue;
            }

            $vonZeit = (string)($regel['von_uhrzeit'] ?? '00:00:00');
            $bisZeit = (string)($regel['bis_uhrzeit'] ?? '23:59:59');

            $vonMin = $this->zeitstringZuMinuten($vonZeit);
            $bisMin = $this->zeitstringZuMinuten($bisZeit);

            // Zeitbereich inkl. Start, exklusiv Ende (Standard)
            if ($minutenSeitMitternacht < $vonMin || $minutenSeitMitternacht >= $bisMin) {
                continue;
            }

            return $regel;
        }

        return null;
    }

    /**
     * Wendet eine konkrete Regel auf die Minuten seit Mitternacht an.
     */
    private function wendeRegelAn(int $minutenSeitMitternacht, array $regel): int
    {
        $einheit = (int)($regel['einheit_minuten'] ?? 0);
        if ($einheit <= 0) {
            // Ungültige Konfiguration → keine Rundung
            return $minutenSeitMitternacht;
        }

        $richtung = (string)($regel['richtung'] ?? 'naechstgelegen');

        $wert = $minutenSeitMitternacht / $einheit;

        if ($richtung === 'auf') {
            $faktor = (int)ceil($wert);
        } elseif ($richtung === 'ab') {
            $faktor = (int)floor($wert);
        } else {
            // nächstgelegen
            $faktor = (int)round($wert);
        }

        $gerundet = $faktor * $einheit;

        // Sicherheitshalber in 0..(24*60-1) clampen
        $maxMinuten = 24 * 60 - 1;
        if ($gerundet < 0) {
            $gerundet = 0;
        } elseif ($gerundet > $maxMinuten) {
            $gerundet = $maxMinuten;
        }

        return $gerundet;
    }

    /**
     * Berechnet Minuten seit Mitternacht für einen Zeitstempel.
     */
    private function berechneMinutenSeitMitternacht(\DateTimeInterface $zeit): int
    {
        $stunden = (int)$zeit->format('H');
        $min     = (int)$zeit->format('i');

        return $stunden * 60 + $min;
    }

    /**
     * Konvertiert einen TIME-String (HH:MM:SS) in Minuten seit Mitternacht.
     */
    private function zeitstringZuMinuten(string $time): int
    {
        $teile = explode(':', $time);
        $h = isset($teile[0]) ? (int)$teile[0] : 0;
        $m = isset($teile[1]) ? (int)$teile[1] : 0;
        $s = isset($teile[2]) ? (int)$teile[2] : 0;

        $min = $h * 60 + $m;

        // Wenn Sekunden gesetzt sind (z.B. 23:59:59), interpretieren wir das als
        // "bis Ende dieser Minute" und runden für die Bereichsprüfung auf die nächste Minute.
        if ($s > 0) {
            $min += 1;
        }

        // Clamp in sinnvollen Bereich 0..1440
        if ($min < 0) {
            $min = 0;
        } elseif ($min > 24 * 60) {
            $min = 24 * 60;
        }

        return $min;
    }
}
