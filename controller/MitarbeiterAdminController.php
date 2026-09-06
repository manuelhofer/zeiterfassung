<?php
declare(strict_types=1);

/**
 * MitarbeiterAdminController
 *
 * Backend-Controller für das Verwalten von Mitarbeitern:
 * - Liste
 * - Detailansicht
 * - Anlegen/Bearbeiten (Platzhalter)
 */
class MitarbeiterAdminController
{
    /**
     * Dürfen abteilungsbezogene Rollen zugewiesen werden? **Ja, seit
     * P-2026-08-11-06** – aber mit begrenzter Wirkung.
     *
     * Ausgewertet wird der Abteilungsbezug ausschließlich für das Recht
     * `URLAUB_GENEHMIGEN` (`UrlaubGenehmigungService`,
     * `docs/spezifikation_abteilungsrechte.md`). Alle übrigen Rechte einer so
     * zugewiesenen Rolle greifen **nicht** – deshalb sagt der Abschnitt in
     * `views/mitarbeiter/formular.php` genau das, und deshalb bleibt diese
     * Konstante stehen: Kommt ein zweiter Anwendungsfall dazu, ist hier der
     * Ort, an dem der Stand dokumentiert ist.
     *
     * Die Sperre aus P-2026-08-10-25 war nötig, solange der Abteilungsbezug
     * gar nichts bewirkte.
     */
    private const SCOPE_ABTEILUNG_AKTIV = true;

    /**
     * Bereichsname für `Csrf` – siehe `core/Csrf.php`.
     *
     * Alle sechs Formulare dieses Bereichs schicken an dieselbe Route
     * (`?seite=mitarbeiter_admin_speichern`), deshalb genügt **ein** Bereich.
     * Die Views bauen ihr Feld selbst und bekommen dafür `$csrfBereich`, damit
     * der Name nicht ein zweites Mal irgendwo steht.
     */
    private const CSRF_BEREICH = 'mitarbeiter_admin';

    private AuthService $authService;
    private MitarbeiterModel $mitarbeiterModel;

    public function __construct()
    {
        $this->authService      = AuthService::getInstanz();
        $this->mitarbeiterModel = new MitarbeiterModel();
    }

    /**
     * Prüft, ob der aktuell angemeldete Benutzer die Mitarbeiterverwaltung nutzen darf.
     *
     * Erlaubt sind derzeit die Rollen "Chef" oder "Personalbüro".
     * Bei fehlender Anmeldung wird eine Hinweisnachricht ausgegeben,
     * bei fehlender Berechtigung ein HTTP-Status 403 gesetzt.
     */
    private function pruefeZugriff(): bool
    {
        if (!$this->authService->istAngemeldet()) {
            Meldung::zeige(
                ueberschrift: 'Nicht angemeldet',
                text: 'Bitte melden Sie sich zuerst im Backend an.',
                status: 401,
                zurueck: ['?seite=login' => 'Zur Anmeldung'],
                art: 'hinweis'
            );
            return false;
        }

        // Primär: Recht (neues System)
        try {
            if ($this->authService->hatRecht('MITARBEITER_VERWALTEN')) {
                return true;
            }
        } catch (\Throwable) {
            // Fallback unten
        }

        $erlaubteRollen = ['Chef', 'Personalbüro', 'Personalbuero'];

        foreach ($erlaubteRollen as $rollenName) {
            if ($this->authService->hatRolle($rollenName)) {
                return true;
            }
        }

        Meldung::zeigeKeinRecht('die Mitarbeiterverwaltung zu nutzen', 'MITARBEITER_VERWALTEN');

        return false;
    }

    /**
     * Rendert das Mitarbeiter-Formular inkl. rekonstruierter POST-Daten.
     *
     * Hintergrund: Bei Validierungsfehlern sollen Eingaben nicht verloren gehen.
     * Diese Hilfsroutine vermeidet Code-Duplikate im Save-Flow.
     *
     * @param array<string,mixed> $mitarbeiter
     * @param array<int,int> $rollenIdsAusgewaehlt
     */
    /**
     * Lädt die Rechte-Liste für die Override-Auswahl im Mitarbeiterformular.
     *
     * Scheitert sie, bekommt die Maske eine Meldung statt einer leeren Liste –
     * und blendet die Auswahl aus (T-136). Das ist hier nicht nur Kosmetik:
     * Beim Speichern werden die Overrides eines Mitarbeiters gelöscht und aus
     * dem POST neu geschrieben. Ohne angezeigte Kästchen kommt nichts im POST
     * an, und der Mitarbeiter verlöre alle Overrides, obwohl nur die Anzeige
     * kaputt war.
     *
     * Phase 1b (Rechte-Roadmap): Inaktive (Legacy-)Rechte werden ausgeblendet,
     * damit die Override-UI keine doppelten/alten Codes mehr anzeigt.
     *
     * @return array{0:array<int,array<string,mixed>>, 1:string|null}
     */
    private function ladeRechteAuswahl(?int $mitarbeiterId): array
    {
        try {
            return [(new RolleModel())->holeAlleRechte(true), null];
        } catch (\Throwable $e) {
            Logger::error('Rechte-Liste für die Mitarbeitermaske konnte nicht geladen werden', [
                'mitarbeiter_id' => $mitarbeiterId,
                'exception'      => $e->getMessage(),
            ], $mitarbeiterId, null, 'recht');

            return [[], 'Die Rechte konnten nicht geladen werden. Die Auswahl bleibt deshalb '
                . 'ausgeblendet; alles andere lässt sich speichern, die vorhandenen '
                . 'Rechte-Overrides bleiben dabei unverändert.'];
        }
    }

    /**
     * Lädt die Rollenliste für die Auswahl im Mitarbeiterformular.
     *
     * Dasselbe wie `ladeRechteAuswahl()`, eine Liste weiter – und mit derselben
     * Folge, wenn sie fehlschlägt: Das Speichern schreibt die Rollen eines
     * Mitarbeiters aus dem POST neu; ohne angezeigte Kästchen kommt nichts an,
     * und der Mitarbeiter verlöre alle Rollen (T-136).
     *
     * @return array{0:array<int,array<string,mixed>>, 1:string|null}
     */
    private function ladeRollenAuswahl(?int $mitarbeiterId): array
    {
        try {
            return [(new RolleModel())->holeAlleAktiven(), null];
        } catch (\Throwable $e) {
            Logger::error('Rollen-Liste für die Mitarbeitermaske konnte nicht geladen werden', [
                'mitarbeiter_id' => $mitarbeiterId,
                'exception'      => $e->getMessage(),
            ], $mitarbeiterId, null, 'rolle');

            return [[], 'Die Rollen konnten nicht geladen werden. Die Auswahl bleibt deshalb '
                . 'ausgeblendet; alles andere lässt sich speichern, die vorhandenen Rollen '
                . 'dieses Mitarbeiters bleiben dabei unverändert.'];
        }
    }

    private function renderFormMitFehler(array $mitarbeiter, string $fehlermeldung, array $rollenIdsAusgewaehlt): void
    {
        $rollen = [];
        $rollenIdsAusgewaehlt = array_map('intval', $rollenIdsAusgewaehlt);

        $id = (int)($mitarbeiter['id'] ?? 0);

        // Genehmiger aus POST rekonstruieren, damit Eingaben bei Validierungsfehler nicht verloren gehen
        $genehmigerIds        = $_POST['genehmiger_id'] ?? [];
        $genehmigerPrioritaet = $_POST['genehmiger_prio'] ?? [];
        $genehmigerBeschr     = $_POST['genehmiger_beschreibung'] ?? [];

        if (!is_array($genehmigerIds)) {
            $genehmigerIds = [];
        }
        if (!is_array($genehmigerPrioritaet)) {
            $genehmigerPrioritaet = [];
        }
        if (!is_array($genehmigerBeschr)) {
            $genehmigerBeschr = [];
        }

        $genehmiger = [];
        foreach ($genehmigerIds as $index => $gidRoh) {
            $gid = (int)$gidRoh;
            $prioRoh = $genehmigerPrioritaet[$index] ?? null;
            $prio    = $prioRoh !== null && $prioRoh !== '' ? (int)$prioRoh : 0;
            $besch   = $genehmigerBeschr[$index] ?? null;

            $genehmiger[] = [
                'genehmiger_mitarbeiter_id' => $gid,
                'prioritaet'                => $prio,
                'kommentar'                => $besch,
            ];
        }

        // Rollen-Liste (alle aktiven Rollen) laden
        [$alleRollen, $rollenLadefehler] = $this->ladeRollenAuswahl(
            isset($mitarbeiter['id']) ? (int)$mitarbeiter['id'] : null
        );

        // Alle aktiven Mitarbeiter für die Genehmiger-Auswahlliste laden (auch im Validierungsfehler-Fall)
        $alleMitarbeiterGenehmiger = [];
        try {
            $alleMitarbeiterGenehmiger = $this->mitarbeiterModel->holeAlleAktiven();
        } catch (\Throwable $e) {
            $alleMitarbeiterGenehmiger = [];
            Logger::error('Mitarbeiterliste für Genehmiger-Auswahl konnte nicht geladen werden (Validierungsfehler)', [
                'mitarbeiter_id' => isset($mitarbeiter['id']) ? (int)$mitarbeiter['id'] : null,
                'exception'      => $e->getMessage(),
            ], isset($mitarbeiter['id']) ? (int)$mitarbeiter['id'] : null, null, 'genehmiger');
        }

        // Rechte-Overrides (Allow/Deny pro Mitarbeiter) aus POST rekonstruieren, damit Eingaben bei Validierungsfehler nicht verloren gehen.
        [$alleRechte, $rechteLadefehler] = $this->ladeRechteAuswahl(
            isset($mitarbeiter['id']) ? (int)$mitarbeiter['id'] : null
        );

        $rechteOverrides = [];
        $overridePost = $_POST['recht_override'] ?? [];
        if (is_array($overridePost)) {
            foreach ($overridePost as $rechtIdRoh => $wert) {
                $rid = (int)$rechtIdRoh;
                if ($rid <= 0) {
                    continue;
                }

                $v = is_string($wert) ? trim($wert) : (is_int($wert) ? (string)$wert : '');
                if ($v === '') {
                    continue; // vererbt
                }
                if ($v === '1') {
                    $rechteOverrides[$rid] = 1; // erlauben
                } elseif ($v === '0') {
                    $rechteOverrides[$rid] = 0; // entziehen
                }
            }
        }

        // Effektive Rechte für Anzeige berechnen (Rollen + Overrides)
        $rechteVererbt  = [];
        $rechteEffektiv = [];
        try {
            $sets = $this->berechneRechteVererbtUndEffektiv($rollenIdsAusgewaehlt, $rechteOverrides, $alleRechte);
            $rechteVererbt  = $sets['vererbt'] ?? [];
            $rechteEffektiv = $sets['effektiv'] ?? [];
        } catch (\Throwable) {
            $rechteVererbt  = [];
            $rechteEffektiv = [];
        }

        
        // Abteilungen für scoped Rollen laden (Phase 1)
        // `holeAlleAktiven()` fängt selbst ab und liefert `[]`; der `catch` hier
        // konnte nie greifen (T-112).
        $abteilungModel  = new AbteilungModel();
        $alleAbteilungen = $abteilungModel->holeAlleAktiven();

        // Scoped Rollen (abteilung) laden (Phase 1)
        $rollenScopesAbteilung = [];
        if ($id > 0 && $mitarbeiter !== null) {
            try {
                $pdo = Database::getInstanz()->getVerbindung();
                $pdo->query('SELECT 1 FROM mitarbeiter_hat_rolle_scope LIMIT 1');

                $stmt = $pdo->prepare(
                    "SELECT id, rolle_id, scope_id, gilt_unterbereiche
                     FROM mitarbeiter_hat_rolle_scope
                     WHERE mitarbeiter_id = :mid
                       AND scope_typ = 'abteilung'
                     ORDER BY scope_id ASC, rolle_id ASC"
                );
                $stmt->execute([':mid' => $id]);
                $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);

                if (is_array($rows)) {
                    $rollenScopesAbteilung = $rows;
                }
            } catch (\Throwable) {
                $rollenScopesAbteilung = [];
            }
        }



        // Abteilungs-Mitgliedschaften aus POST rekonstruieren (optional, Mehrfach möglich)
        $abteilungenIdsPost = $_POST['abteilungen_ids'] ?? [];
        if (!is_array($abteilungenIdsPost)) {
            $abteilungenIdsPost = [];
        }
        $tmpAbt = [];
        foreach ($abteilungenIdsPost as $aidRoh) {
            $aid = (int)$aidRoh;
            if ($aid > 0) {
                $tmpAbt[$aid] = true;
            }
        }
        $stammIdPost = (int)($_POST['stammabteilung_id'] ?? 0);
        if ($stammIdPost > 0) {
            $tmpAbt[$stammIdPost] = true;
        }
        $mitarbeiter['abteilungen_ids'] = array_keys($tmpAbt);

        $csrfBereich = self::CSRF_BEREICH;
        require __DIR__ . '/../views/mitarbeiter/formular.php';
    }

    /**
     * Liste der aktiven oder inaktiven Mitarbeiter.
     */
    public function index(): void
    {
        if (!$this->pruefeZugriff()) {
            return;
        }

        $fehlermeldung    = null;
        $mitarbeiterListe = [];
        // Nur ein Lesefehler erklärt die leere Liste.
        $ladefehler       = false;
        $listenStatus = (string)($_GET['status'] ?? 'aktiv');
        if ($listenStatus !== 'inaktiv') {
            $listenStatus = 'aktiv';
        }

        try {
            $mitarbeiterListe = $listenStatus === 'inaktiv'
                ? $this->mitarbeiterModel->holeAlleInaktiven()
                : $this->mitarbeiterModel->holeAlleAktiven();
            // Resturlaub des laufenden Jahres dazu. Die Frage „wie viel hat der
            // noch?" wird oft hier gestellt, wo man ohnehin nach der Person
            // sucht – und nicht erst in der Urlaubsverwaltung.
            $urlaubJahr = (int)date('Y');
            $urlaubService = UrlaubService::getInstanz();
            foreach ($mitarbeiterListe as &$eintrag) {
                $eintrag['urlaub_uebrig'] = null;
                $mid = (int)($eintrag['id'] ?? 0);
                if ($mid <= 0) {
                    continue;
                }

                try {
                    $s = $urlaubService->berechneUrlaubssaldoFuerJahr($mid, $urlaubJahr);
                    if (is_array($s) && isset($s['verbleibend'])) {
                        $eintrag['urlaub_uebrig'] = (string)$s['verbleibend'];
                    }
                } catch (\Throwable $e) {
                    // Ohne Zahl bleibt die Spalte leer.
                }
            }
            unset($eintrag);
        } catch (\Throwable $e) {
            $fehlermeldung = 'Die Mitarbeiterliste konnte nicht geladen werden.';
            $ladefehler    = true;
            Logger::error('Fehler beim Laden der Mitarbeiterliste im Admin', [
                'exception' => $e->getMessage(),
            ], null, null, 'mitarbeiter');
        }

        $urlaubJahr = $urlaubJahr ?? (int)date('Y');

        require __DIR__ . '/../views/mitarbeiter/liste.php';
    }

    /**
     * Lädt die bestehenden Stundenkonto-Anzeigedaten für einen Mitarbeiter.
     *
     * @return array{saldo_text:?string,korrekturen:array<int,array<string,mixed>>,batches:array<int,array<string,mixed>>}
     */
    private function ladeStundenkontoDaten(int $mitarbeiterId): array
    {
        $saldoText = null;
        $korrekturen = [];
        $batches = [];

        if ($mitarbeiterId <= 0) {
            return [
                'saldo_text' => null,
                'korrekturen' => [],
                'batches' => [],
            ];
        }

        try {
            // "Stand heute" = alle Korrekturen mit wirksam_datum < morgen
            $morgen = (new \DateTimeImmutable('today'))->modify('+1 day')->format('Y-m-d');
            $svc = StundenkontoService::getInstanz();
            $saldoMinuten = $svc->holeSaldoMinutenBisDatumExklusiv($mitarbeiterId, $morgen);
            $saldoText = $this->formatStundenkontoMinuten($saldoMinuten);

            $db = Database::getInstanz();
            $korrekturen = $db->fetchAlle(
                "SELECT k.wirksam_datum, k.delta_minuten, k.typ, k.begruendung, k.erstellt_am,
                        m.vorname AS erstellt_von_vorname, m.nachname AS erstellt_von_nachname
                 FROM stundenkonto_korrektur k
                 LEFT JOIN mitarbeiter m ON m.id = k.erstellt_von_mitarbeiter_id
                 WHERE k.mitarbeiter_id = :mid
                   AND k.stealth = 0
                 ORDER BY k.wirksam_datum DESC, k.id DESC
                 LIMIT 10",
                ['mid' => $mitarbeiterId]
            );

            $batches = $db->fetchAlle(
                "SELECT b.id, b.modus, b.von_datum, b.bis_datum, b.gesamt_minuten, b.minuten_pro_tag, b.nur_arbeitstage, b.begruendung, b.erstellt_am,
                        m.vorname AS erstellt_von_vorname, m.nachname AS erstellt_von_nachname,
                        (SELECT COUNT(1) FROM stundenkonto_korrektur k2 WHERE k2.batch_id = b.id AND k2.stealth = 0) AS anzahl_tage
                 FROM stundenkonto_batch b
                 LEFT JOIN mitarbeiter m ON m.id = b.erstellt_von_mitarbeiter_id
                 WHERE b.mitarbeiter_id = :mid
                   AND b.stealth = 0
                 ORDER BY b.erstellt_am DESC, b.id DESC
                 LIMIT 10",
                ['mid' => $mitarbeiterId]
            );
        } catch (\Throwable) {
            // Tabellen können in Legacy/Setup fehlen; dann einfach nichts anzeigen.
            $saldoText = null;
            $korrekturen = [];
            $batches = [];
        }

        return [
            'saldo_text' => $saldoText,
            'korrekturen' => $korrekturen,
            'batches' => $batches,
        ];
    }

    private function formatStundenkontoMinuten(?int $minuten): string
    {
        if ($minuten === null) {
            return '---';
        }

        $sign = $minuten < 0 ? '-' : '+';
        $abs = abs($minuten);
        $h = intdiv($abs, 60);
        $m = $abs % 60;

        return sprintf('%s%d:%02d', $sign, $h, $m);
    }

    private function stundenkontoRuecksprungUrl(int $mitarbeiterId): string
    {
        $returnTo = isset($_POST['return_to']) ? trim((string)$_POST['return_to']) : '';
        if ($returnTo === 'stundenkonto') {
            $url = '?seite=mitarbeiter_stundenkonto&mitarbeiter_id=' . (int)$mitarbeiterId;
            $returnAnsicht = isset($_POST['return_ansicht']) ? trim((string)$_POST['return_ansicht']) : '';
            if ($returnAnsicht === 'sammelumbuchung') {
                $url .= '&ansicht=sammelumbuchung';
                $jahr = isset($_POST['return_umbuchung_jahr']) ? (int)$_POST['return_umbuchung_jahr'] : 0;
                $monat = isset($_POST['return_umbuchung_monat']) ? (int)$_POST['return_umbuchung_monat'] : 0;
                if ($monat >= 1 && $monat <= 12) {
                    $url .= '&umbuchung_monat=' . $monat;
                }
                if ($jahr >= 1900 && $jahr <= 2200) {
                    $url .= '&umbuchung_jahr=' . $jahr;
                }
            }
            if (isset($_POST['stundenkonto_stealth']) && (string)$_POST['stundenkonto_stealth'] === '1') {
                $url .= '&mode=stealth';
            }
            return $url;
        }

        return '?seite=mitarbeiter_admin_bearbeiten&id=' . (int)$mitarbeiterId;
    }

    public function stundenkonto(): void
    {
        if (!$this->pruefeZugriff()) {
            return;
        }

        $fehlermeldung = null;
        $successmeldung = null;

        if (isset($_SESSION['mitarbeiter_admin_flash_error'])) {
            $fehlermeldung = (string)$_SESSION['mitarbeiter_admin_flash_error'];
            unset($_SESSION['mitarbeiter_admin_flash_error']);
        }

        if (isset($_SESSION['mitarbeiter_admin_flash_success'])) {
            $successmeldung = (string)$_SESSION['mitarbeiter_admin_flash_success'];
            unset($_SESSION['mitarbeiter_admin_flash_success']);
        }

        $mitarbeiterListe = [];
        try {
            $mitarbeiterListe = $this->mitarbeiterModel->holeAlleAktiven();
        } catch (\Throwable $e) {
            $mitarbeiterListe = [];
            $fehlermeldung = $fehlermeldung ?? 'Die Mitarbeiterliste konnte nicht geladen werden.';
            Logger::error('Stundenkonto: Mitarbeiterliste konnte nicht geladen werden', [
                'exception' => $e->getMessage(),
            ], null, null, 'stundenkonto');
        }

        $id = isset($_GET['mitarbeiter_id']) ? (int)$_GET['mitarbeiter_id'] : 0;
        $mitarbeiter = null;
        if ($id > 0) {
            $mitarbeiter = $this->mitarbeiterModel->holeNachId($id);
            if ($mitarbeiter === null) {
                $fehlermeldung = $fehlermeldung ?? 'Der ausgewählte Mitarbeiter wurde nicht gefunden.';
                $id = 0;
            }
        }

        $stundenkontoDarfVerwalten = $this->authService->hatRecht('STUNDENKONTO_VERWALTEN');
        $stundenkontoStealthMode = isset($_GET['mode']) && (string)$_GET['mode'] === 'stealth';
        $stundenkontoAnsicht = (isset($_GET['ansicht']) && (string)$_GET['ansicht'] === 'sammelumbuchung')
            ? 'sammelumbuchung'
            : 'konto';
        $stundenkontoSaldoAktuellText = null;
        $stundenkontoLetzteKorrekturen = [];
        $stundenkontoLetzteBatches = [];
        $stundenkontoUmbuchungTageswerte = [];
        $stundenkontoUmbuchungMonatswerte = null;
        $stundenkontoUmbuchungZusammenfassung = null;
        $stundenkontoUmbuchungFehler = null;

        $stundenkontoUmbuchungJahr = isset($_GET['umbuchung_jahr']) ? (int)$_GET['umbuchung_jahr'] : (int)date('Y');
        $stundenkontoUmbuchungMonat = isset($_GET['umbuchung_monat']) ? (int)$_GET['umbuchung_monat'] : (int)date('n');
        if ($stundenkontoUmbuchungMonat < 1) {
            $stundenkontoUmbuchungMonat = 1;
        } elseif ($stundenkontoUmbuchungMonat > 12) {
            $stundenkontoUmbuchungMonat = 12;
        }
        if ($stundenkontoUmbuchungJahr < 1900 || $stundenkontoUmbuchungJahr > 2200) {
            $stundenkontoUmbuchungJahr = (int)date('Y');
        }
        try {
            $stundenkontoUmbuchungStart = new \DateTimeImmutable(sprintf('%04d-%02d-01', $stundenkontoUmbuchungJahr, $stundenkontoUmbuchungMonat));
        } catch (\Throwable) {
            $stundenkontoUmbuchungStart = new \DateTimeImmutable('first day of this month');
        }
        $stundenkontoUmbuchungJahr = (int)$stundenkontoUmbuchungStart->format('Y');
        $stundenkontoUmbuchungMonat = (int)$stundenkontoUmbuchungStart->format('n');
        $stundenkontoUmbuchungPrev = $stundenkontoUmbuchungStart->modify('-1 month');
        $stundenkontoUmbuchungNext = $stundenkontoUmbuchungStart->modify('+1 month');
        $stundenkontoUmbuchungPrevJahr = (int)$stundenkontoUmbuchungPrev->format('Y');
        $stundenkontoUmbuchungPrevMonat = (int)$stundenkontoUmbuchungPrev->format('n');
        $stundenkontoUmbuchungNextJahr = (int)$stundenkontoUmbuchungNext->format('Y');
        $stundenkontoUmbuchungNextMonat = (int)$stundenkontoUmbuchungNext->format('n');

        if ($id > 0 && $mitarbeiter !== null) {
            $stundenkontoDaten = $this->ladeStundenkontoDaten($id);
            $stundenkontoSaldoAktuellText = $stundenkontoDaten['saldo_text'];
            $stundenkontoLetzteKorrekturen = $stundenkontoDaten['korrekturen'];
            $stundenkontoLetzteBatches = $stundenkontoDaten['batches'];

            if ($stundenkontoAnsicht === 'sammelumbuchung') {
                try {
                    $reportDaten = ReportService::getInstanz()->holeMonatsdatenFuerMitarbeiter(
                        $id,
                        $stundenkontoUmbuchungJahr,
                        $stundenkontoUmbuchungMonat
                    );
                    $stundenkontoUmbuchungTageswerte = is_array($reportDaten['tageswerte'] ?? null)
                        ? $reportDaten['tageswerte']
                        : [];
                    $stundenkontoUmbuchungMonatswerte = is_array($reportDaten['monatswerte'] ?? null)
                        ? $reportDaten['monatswerte']
                        : null;
                    $stundenkontoUmbuchungZusammenfassung = is_array($reportDaten['monatszusammenfassung'] ?? null)
                        ? $reportDaten['monatszusammenfassung']
                        : null;
                } catch (\Throwable $e) {
                    $stundenkontoUmbuchungTageswerte = [];
                    $stundenkontoUmbuchungMonatswerte = null;
                    $stundenkontoUmbuchungZusammenfassung = null;
                    $stundenkontoUmbuchungFehler = 'Die Monatsdaten für die Sammelumbuchung konnten nicht geladen werden.';
                    Logger::warn('Stundenkonto: Monatsdaten für Sammelumbuchung konnten nicht geladen werden', [
                        'mitarbeiter_id' => $id,
                        'jahr'           => $stundenkontoUmbuchungJahr,
                        'monat'          => $stundenkontoUmbuchungMonat,
                        'exception'      => $e->getMessage(),
                    ], $id, null, 'stundenkonto');
                }
            }
        }

        $csrfBereich = self::CSRF_BEREICH;
        require __DIR__ . '/../views/mitarbeiter/stundenkonto.php';
    }


    /**
     * Formular zum Anlegen/Bearbeiten eines Mitarbeiters anzeigen.
     */
    public function bearbeiten(): void
    {
        if (!$this->pruefeZugriff()) {
            return;
        }

        $id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
        $formularModus = (isset($_GET['rechte_modus']) && (string)$_GET['rechte_modus'] === '1') ? 'rechte' : 'stammdaten';

        $mitarbeiter   = null;
        $fehlermeldung = null;

        $successmeldung = null;

        $flashFehler = null;
        if (isset($_SESSION['mitarbeiter_admin_flash_error'])) {
            $flashFehler = (string)$_SESSION['mitarbeiter_admin_flash_error'];
            unset($_SESSION['mitarbeiter_admin_flash_error']);
        }

        $flashOk = null;
        if (isset($_SESSION['mitarbeiter_admin_flash_success'])) {
            $flashOk = (string)$_SESSION['mitarbeiter_admin_flash_success'];
            unset($_SESSION['mitarbeiter_admin_flash_success']);
        }

        if ($flashOk !== null && $flashOk !== '') {
            $successmeldung = $flashOk;
        }

        if ($formularModus === 'rechte' && $id <= 0) {
            $mitarbeiterListe = [];
            try {
                $mitarbeiterListe = $this->mitarbeiterModel->holeAlleAktiven();
            } catch (\Throwable $e) {
                $fehlermeldung = 'Die Mitarbeiterliste konnte nicht geladen werden.';
                Logger::error('Fehler beim Laden der Mitarbeiterliste für Rollen/Rechte', [
                    'exception' => $e->getMessage(),
                ], null, null, 'mitarbeiter');
            }

            require __DIR__ . '/../views/mitarbeiter/rechte_auswahl.php';
            return;
        }

        $alleMitarbeiterGenehmiger = [];

        if ($id > 0) {
            $mitarbeiter = $this->mitarbeiterModel->holeNachId($id);

            // Sicherheitscheck: Wenn ein anderer Datensatz als angefordert geliefert wird,
            // brechen wir ab, statt einen falschen Mitarbeiter zu bearbeiten.
            if ($mitarbeiter !== null && (int)($mitarbeiter['id'] ?? 0) !== $id) {
                Logger::error('Inkonsistente Mitarbeiter-ID beim Bearbeiten', [
                    'angeforderte_id' => $id,
                    'gefunden_id'     => isset($mitarbeiter['id']) ? (int)$mitarbeiter['id'] : null,
                ], null, null, 'mitarbeiter');
                $mitarbeiter   = null;
                $fehlermeldung = 'Der ausgewählte Mitarbeiter konnte nicht eindeutig geladen werden.';
            } elseif ($mitarbeiter === null) {
                $fehlermeldung = 'Der ausgewählte Mitarbeiter wurde nicht gefunden.';
            }
        }

        if ($fehlermeldung === null && $flashFehler !== null && $flashFehler !== '') {
            $fehlermeldung = $flashFehler;
        }

        // Rollen & Genehmiger für das Formular vorbereiten
        $rollen                = [];
        $alleRollen            = [];
        $rollenIdsAusgewaehlt  = [];
        $genehmiger            = [];

        // Rechte-Overrides: Liste aller Rechte + aktuelle Overrides dieses Mitarbeiters
        $alleRechte       = [];
        $rechteOverrides  = [];
        $rechteVererbt    = [];
        $rechteEffektiv   = [];

        // Rollen-Liste (alle aktiven Rollen) + Rechte-Liste (alle Rechte) laden
        [$alleRollen, $rollenLadefehler] = $this->ladeRollenAuswahl($id > 0 ? $id : null);
        [$alleRechte, $rechteLadefehler] = $this->ladeRechteAuswahl($id > 0 ? $id : null);

        // Ausgewählte Rollen eines bestehenden Mitarbeiters laden
        if ($id > 0 && $mitarbeiter !== null) {
            $rollenIdsAusgewaehlt = [];

            // Primär: scoped Rollen (global) aus `mitarbeiter_hat_rolle_scope` lesen.
            // Fail-safe: wenn Tabelle noch nicht existiert, wird unten auf Legacy zurückgefallen.
            try {
                $pdo = Database::getInstanz()->getVerbindung();
                $pdo->query('SELECT 1 FROM mitarbeiter_hat_rolle_scope LIMIT 1');

                $stmt = $pdo->prepare(
                    "SELECT rolle_id FROM mitarbeiter_hat_rolle_scope
                     WHERE mitarbeiter_id = :mid
                       AND scope_typ = 'global'
                       AND scope_id = 0"
                );
                $stmt->execute([':mid' => $id]);
                $rows = $stmt->fetchAll(\PDO::FETCH_COLUMN);

                if (is_array($rows) && count($rows) > 0) {
                    $tmp = [];
                    foreach ($rows as $rid) {
                        $rid = (int)$rid;
                        if ($rid > 0) {
                            $tmp[$rid] = true;
                        }
                    }
                    $rollenIdsAusgewaehlt = array_keys($tmp);
                }
            } catch (\Throwable) {
                // ignorieren
            }

            // Legacy-Fallback: alte Zuordnungstabelle `mitarbeiter_hat_rolle`
            if (count($rollenIdsAusgewaehlt) === 0) {
                // `holeRollenIdsFuerMitarbeiter()` fängt selbst ab,
                // protokolliert und liefert `[]` – der `catch` hier konnte nie
                // greifen (T-112).
                $rollenZuordnungModel = new MitarbeiterHatRolleModel();
                $rollenIdsAusgewaehlt = $rollenZuordnungModel->holeRollenIdsFuerMitarbeiter($id);
            }
        }


        // Genehmiger für bestehenden Mitarbeiter laden
        if ($id > 0 && $mitarbeiter !== null) {
            try {
                $genehmigerModel = new MitarbeiterGenehmigerModel();
                $genehmiger      = $genehmigerModel->holeGenehmigerFuerMitarbeiter($id);
            } catch (\Throwable $e) {
                Logger::error('Genehmiger für Mitarbeiter konnten nicht geladen werden', [
                    'mitarbeiter_id' => $id,
                    'exception'      => $e->getMessage(),
                ], $id, null, 'genehmiger');
                $genehmiger = [];
            }
        }

        // Rechte-Overrides für bestehenden Mitarbeiter laden
        if ($id > 0 && $mitarbeiter !== null) {
            try {
                $db = Database::getInstanz();
                // Schema-SoT: Spalte heißt `erlaubt` (Migration 15).
                $rows = $db->fetchAlle(
                    'SELECT recht_id, erlaubt FROM mitarbeiter_hat_recht WHERE mitarbeiter_id = :mid',
                    ['mid' => $id]
                );

                foreach ($rows as $row) {
                    $rid = (int)($row['recht_id'] ?? 0);
                    if ($rid <= 0) {
                        continue;
                    }
                    $rechteOverrides[$rid] = (int)($row['erlaubt'] ?? 1) === 1 ? 1 : 0;
                }
            } catch (\Throwable $e) {
                $rechteOverrides = [];
                Logger::error('Rechte-Overrides für Mitarbeiter konnten nicht geladen werden', [
                    'mitarbeiter_id' => $id,
                    'exception'      => $e->getMessage(),
                ], $id, null, 'recht');
            }
        }

        // Effektive Rechte für Anzeige berechnen (Rollen + Overrides)
        try {
            $sets = $this->berechneRechteVererbtUndEffektiv($rollenIdsAusgewaehlt, $rechteOverrides, $alleRechte);
            $rechteVererbt  = $sets['vererbt'] ?? [];
            $rechteEffektiv = $sets['effektiv'] ?? [];
        } catch (\Throwable) {
            $rechteVererbt  = [];
            $rechteEffektiv = [];
        }


        // Alle aktiven Mitarbeiter für die Genehmiger-Auswahlliste laden
        try {
            $alleMitarbeiterGenehmiger = $this->mitarbeiterModel->holeAlleAktiven();
        } catch (\Throwable $e) {
            $alleMitarbeiterGenehmiger = [];
            Logger::error('Mitarbeiterliste für Genehmiger-Auswahl konnte nicht geladen werden', [
                'mitarbeiter_id' => $id > 0 ? $id : null,
                'exception'      => $e->getMessage(),
            ], $id > 0 ? $id : null, null, 'genehmiger');
        }

        // Sicherstellen, dass vorhandene Genehmiger auch dann im Dropdown sichtbar sind,
        // wenn sie (z. B. später) deaktiviert wurden.
        if (is_array($genehmiger) && count($genehmiger) > 0) {
            $idsImDropdown = [];
            foreach ($alleMitarbeiterGenehmiger as $m) {
                $mid = (int)($m['id'] ?? 0);
                if ($mid > 0) {
                    $idsImDropdown[$mid] = true;
                }
            }

            $genehmigerIds = [];
            foreach ($genehmiger as $g) {
                $gid = (int)($g['genehmiger_mitarbeiter_id'] ?? 0);
                if ($gid > 0 && $gid !== $id) {
                    $genehmigerIds[$gid] = true;
                }
            }

            $fehlende = [];
            foreach (array_keys($genehmigerIds) as $gid) {
                if (!isset($idsImDropdown[$gid])) {
                    $fehlende[] = $gid;
                }
            }

            if (count($fehlende) > 0) {
                // Ohne `try` (T-112): `holeNachIds()` fängt selbst ab,
                // protokolliert und liefert `[]`. Sonst steht in diesem Block
                // nur noch der `usort` mit einem Vergleich aus Zeichenketten –
                // auch der wirft nicht.
                $nachgeladene = $this->mitarbeiterModel->holeNachIds($fehlende, false);
                foreach ($nachgeladene as $m) {
                    $mid = (int)($m['id'] ?? 0);
                    if ($mid > 0 && $mid !== $id && !isset($idsImDropdown[$mid])) {
                        $alleMitarbeiterGenehmiger[] = $m;
                        $idsImDropdown[$mid] = true;
                    }
                }

                // Sortierung konsistent halten
                usort($alleMitarbeiterGenehmiger, function (array $a, array $b): int {
                    $na = strtolower((string)($a['nachname'] ?? ''));
                    $nb = strtolower((string)($b['nachname'] ?? ''));
                    if ($na === $nb) {
                        $va = strtolower((string)($a['vorname'] ?? ''));
                        $vb = strtolower((string)($b['vorname'] ?? ''));
                        return $va <=> $vb;
                    }
                    return $na <=> $nb;
                });
            }
        }


        // Abteilungen: Liste aller aktiven Abteilungen (für Mitarbeiter-Zuordnung + scoped Rollen)
        // `holeAlleAktiven()` fängt selbst ab und liefert `[]`; der `catch` hier
        // konnte nie greifen (T-112).
        $abteilungModel  = new AbteilungModel();
        $alleAbteilungen = $abteilungModel->holeAlleAktiven();

        // Scoped Rollen (abteilung) laden (Phase 1)
        $rollenScopesAbteilung = [];
        if ($id > 0 && $mitarbeiter !== null) {
            try {
                $pdo = Database::getInstanz()->getVerbindung();
                $pdo->query('SELECT 1 FROM mitarbeiter_hat_rolle_scope LIMIT 1');

                $stmt = $pdo->prepare(
                    "SELECT id, rolle_id, scope_id, gilt_unterbereiche
                     FROM mitarbeiter_hat_rolle_scope
                     WHERE mitarbeiter_id = :mid
                       AND scope_typ = 'abteilung'
                     ORDER BY scope_id ASC, rolle_id ASC"
                );
                $stmt->execute([':mid' => $id]);
                $rows = $stmt->fetchAll(\PDO::FETCH_ASSOC);

                if (is_array($rows)) {
                    $rollenScopesAbteilung = $rows;
                }
            } catch (\Throwable) {
                $rollenScopesAbteilung = [];
            }
        }



        // Abteilungs-Mitgliedschaften (optional, Mehrfach möglich) laden
        if ($id > 0 && $mitarbeiter !== null) {
            $mitarbeiter['abteilungen_ids'] = [];
            try {
                $db = Database::getInstanz();
                $rows = $db->fetchAlle(
                    'SELECT abteilung_id FROM mitarbeiter_hat_abteilung WHERE mitarbeiter_id = :mid ORDER BY abteilung_id ASC',
                    ['mid' => $id]
                );

                $tmp = [];
                foreach ($rows as $r) {
                    $aid = (int)($r['abteilung_id'] ?? 0);
                    if ($aid > 0) {
                        $tmp[$aid] = true;
                    }
                }
                $mitarbeiter['abteilungen_ids'] = array_keys($tmp);
            } catch (\Throwable) {
                $mitarbeiter['abteilungen_ids'] = [];
            }
        }
        // Stammabteilung (optional) laden
        if ($id > 0 && $mitarbeiter !== null) {
            try {
                $db = Database::getInstanz();
                $row = $db->fetchEine(
                    'SELECT abteilung_id FROM mitarbeiter_hat_abteilung WHERE mitarbeiter_id = :mid AND ist_stammabteilung = 1 LIMIT 1',
                    ['mid' => $id]
                );
                $mitarbeiter['stammabteilung_id'] = $row !== null ? (int)($row['abteilung_id'] ?? 0) : 0;
            } catch (\Throwable) {
                $mitarbeiter['stammabteilung_id'] = 0;
            }
        }

        // Stundenkonto (nur Anzeige/Verwaltung im Admin)
        $stundenkontoDarfVerwalten = $this->authService->hatRecht('STUNDENKONTO_VERWALTEN');
        $stundenkontoSaldoAktuellMinuten = null;
        $stundenkontoSaldoAktuellText = null;
        $stundenkontoLetzteKorrekturen = [];
        $stundenkontoLetzteBatches = [];
        $stundenkontoStealthMode = isset($_GET['mode']) && (string)$_GET['mode'] === 'stealth';

        if ($id > 0 && $mitarbeiter !== null) {
            $formatMinuten = static function (?int $minuten): string {
                if ($minuten === null) {
                    return '—';
                }

                $sign = $minuten < 0 ? '-' : '+';
                $abs = abs($minuten);
                $h = intdiv($abs, 60);
                $m = $abs % 60;

                return sprintf('%s%d:%02d', $sign, $h, $m);
            };

            try {
                // "Stand heute" = alle Korrekturen mit wirksam_datum < morgen
                $morgen = (new \DateTimeImmutable('today'))->modify('+1 day')->format('Y-m-d');
                $svc = StundenkontoService::getInstanz();
                $stundenkontoSaldoAktuellMinuten = $svc->holeSaldoMinutenBisDatumExklusiv($id, $morgen);
                $stundenkontoSaldoAktuellText = $formatMinuten($stundenkontoSaldoAktuellMinuten);

                $db = Database::getInstanz();
                $stundenkontoLetzteKorrekturen = $db->fetchAlle(
                    "SELECT k.wirksam_datum, k.delta_minuten, k.typ, k.begruendung, k.erstellt_am,
                            m.vorname AS erstellt_von_vorname, m.nachname AS erstellt_von_nachname
                     FROM stundenkonto_korrektur k
                     LEFT JOIN mitarbeiter m ON m.id = k.erstellt_von_mitarbeiter_id
                     WHERE k.mitarbeiter_id = :mid
                       AND k.stealth = 0
                     ORDER BY k.wirksam_datum DESC, k.id DESC
                     LIMIT 10",
                    ['mid' => $id]
                );

                $stundenkontoLetzteBatches = $db->fetchAlle(
                    "SELECT b.id, b.modus, b.von_datum, b.bis_datum, b.gesamt_minuten, b.minuten_pro_tag, b.nur_arbeitstage, b.begruendung, b.erstellt_am,
                            m.vorname AS erstellt_von_vorname, m.nachname AS erstellt_von_nachname,
                            (SELECT COUNT(1) FROM stundenkonto_korrektur k2 WHERE k2.batch_id = b.id AND k2.stealth = 0) AS anzahl_tage
                     FROM stundenkonto_batch b
                     LEFT JOIN mitarbeiter m ON m.id = b.erstellt_von_mitarbeiter_id
                     WHERE b.mitarbeiter_id = :mid
                       AND b.stealth = 0
                     ORDER BY b.erstellt_am DESC, b.id DESC
                     LIMIT 10",
                    ['mid' => $id]
                );
            } catch (\Throwable) {
                // Tabellen können in Legacy/Setup fehlen; dann einfach nichts anzeigen.
                $stundenkontoSaldoAktuellMinuten = null;
                $stundenkontoSaldoAktuellText = null;
                $stundenkontoLetzteKorrekturen = [];
                $stundenkontoLetzteBatches = [];
            }
        }

        $csrfBereich = self::CSRF_BEREICH;
        require __DIR__ . '/../views/mitarbeiter/formular.php';
    }

    /**
     * Ermittelt Rechte, die über Rollen "vererbt" werden, und das "effektive" Ergebnis
     * nach Anwendung von Mitarbeiter-Overrides (Allow/Deny).
     *
     * @param array<int,int>              $rollenIds
     * @param array<int,int>              $rechteOverrides recht_id => 1 (allow) | 0 (deny)
     * @param array<int,array<string,mixed>> $alleRechte      Liste aus RolleModel::holeAlleRechte()
     *
     * @return array{vererbt: array<int,bool>, effektiv: array<int,bool>}
     */
    private function berechneRechteVererbtUndEffektiv(array $rollenIds, array $rechteOverrides, array $alleRechte): array
    {
        // Recht-ID -> aktiv
        $aktivMap = [];
        foreach ($alleRechte as $r) {
            $rid = (int)($r['id'] ?? 0);
            if ($rid > 0) {
                $aktivMap[$rid] = (int)($r['aktiv'] ?? 1) === 1;
            }
        }

        // Rollen-IDs normalisieren
        $tmp = [];
        foreach ($rollenIds as $rid) {
            $rid = (int)$rid;
            if ($rid > 0) {
                $tmp[$rid] = true;
            }
        }
        $rollenIds = array_keys($tmp);

        // Vererbte Rechte (nur aktive Rechte, analog AuthService)
        $vererbt = [];
        if (count($rollenIds) > 0) {
            try {
                $pdo = Database::getInstanz()->getVerbindung();

                // Fail-safe: wenn Tabellen nicht existieren (Setup), nicht fatal sein.
                $pdo->query('SELECT 1 FROM rolle_hat_recht LIMIT 1');
                $pdo->query('SELECT 1 FROM recht LIMIT 1');

                $ph = [];
                $params = [];
                foreach ($rollenIds as $i => $rolleId) {
                    $k = ':r' . (int)$i;
                    $ph[] = $k;
                    $params[$k] = (int)$rolleId;
                }

                $sql = 'SELECT DISTINCT r.id AS recht_id
                        FROM rolle_hat_recht rhr
                        JOIN recht r ON r.id = rhr.recht_id
                        WHERE rhr.rolle_id IN (' . implode(',', $ph) . ')
                          AND r.aktiv = 1';

                $stmt = $pdo->prepare($sql);
                $stmt->execute($params);
                $rows = $stmt->fetchAll(\PDO::FETCH_COLUMN);

                if (is_array($rows)) {
                    foreach ($rows as $rid) {
                        $rid = (int)$rid;
                        if ($rid > 0) {
                            $vererbt[$rid] = true;
                        }
                    }
                }
            } catch (\Throwable) {
                $vererbt = [];
            }
        }

        // Effektiv = vererbt + Overrides
        $effektiv = $vererbt;

        foreach ($rechteOverrides as $rechtId => $allow) {
            $rechtId = (int)$rechtId;
            if ($rechtId <= 0) {
                continue;
            }

            // Inaktive Rechte sind nie effektiv (AuthService filtert r.aktiv=1)
            if (isset($aktivMap[$rechtId]) && $aktivMap[$rechtId] === false) {
                unset($effektiv[$rechtId]);
                continue;
            }

            if ((int)$allow === 1) {
                $effektiv[$rechtId] = true;
            } else {
                if (isset($effektiv[$rechtId])) {
                    unset($effektiv[$rechtId]);
                }
            }
        }

        // Safety: inaktive Rechte entfernen
        foreach ($effektiv as $rid => $_) {
            if (isset($aktivMap[$rid]) && $aktivMap[$rid] === false) {
                unset($effektiv[$rid]);
            }
        }

        return [
            'vererbt'  => $vererbt,
            'effektiv' => $effektiv,
        ];
    }

    /**
     * Speichert einen neuen oder bestehenden Mitarbeiter.
     */
    public function speichern(): void
    {
        if (!$this->pruefeZugriff()) {
            return;
        }

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: ?seite=mitarbeiter_admin');
            return;
        }

        // Vor der Verzweigung prüfen, nicht danach: An dieser Route hängen
        // sechs Formulare aus zwei Views, und über sie werden Rollen, Rechte
        // und Abteilungen geschrieben. Eine Prüfung hier deckt alle Wege ab -
        // eine je Zweig würde beim siebten Formular vergessen.
        if (!Csrf::istGueltig(self::CSRF_BEREICH)) {
            $_SESSION['mitarbeiter_admin_flash_error'] = 'Die Sitzung ist abgelaufen. Bitte die Seite neu laden und erneut speichern.';
            header('Location: ?seite=mitarbeiter_admin');
            return;
        }

        // Stundenkonto-Korrektur (separates Mini-Formular im Mitarbeiter-Admin)
        if (isset($_POST['stundenkonto_only']) && (string)$_POST['stundenkonto_only'] === '1') {
            $this->speichereStundenkontoKorrekturNur();
            return;
        }

        // Stundenkonto-Verteilbuchung (Batch) (separates Mini-Formular im Mitarbeiter-Admin)
        if (isset($_POST['stundenkonto_batch_only']) && (string)$_POST['stundenkonto_batch_only'] === '1') {
            $this->speichereStundenkontoBatchNur();
            return;
        }

        // Stundenkonto-Sammelumbuchung: Stunden von Quelltagen auf einen Zieltag verschieben.
        if (isset($_POST['stundenkonto_umbuchung_only']) && (string)$_POST['stundenkonto_umbuchung_only'] === '1') {
            $this->speichereStundenkontoUmbuchungNur();
            return;
        }

        $rechteAbschnittSpeichern = isset($_POST['mitarbeiter_rechte_abschnitt'])
            && (string)$_POST['mitarbeiter_rechte_abschnitt'] === '1';

        $id = isset($_POST['id']) ? (int)$_POST['id'] : 0;

        if ($rechteAbschnittSpeichern) {
            if ($id <= 0) {
                $_SESSION['mitarbeiter_admin_flash_error'] = 'Bitte zuerst einen Mitarbeiter für Rollen & Rechte auswählen.';
                header('Location: ?seite=mitarbeiter_rechte');
                return;
            }

            $bestehend = $this->mitarbeiterModel->holeNachId($id);
            if ($bestehend === null) {
                $_SESSION['mitarbeiter_admin_flash_error'] = 'Der ausgewählte Mitarbeiter wurde nicht gefunden.';
                header('Location: ?seite=mitarbeiter_rechte');
                return;
            }

            $_POST['vorname'] = (string)($bestehend['vorname'] ?? '');
            $_POST['nachname'] = (string)($bestehend['nachname'] ?? '');
            $_POST['geburtsdatum'] = (string)($bestehend['geburtsdatum'] ?? '');
            $_POST['eintrittsdatum'] = (string)($bestehend['eintrittsdatum'] ?? '');
            $_POST['wochenarbeitszeit'] = (string)($bestehend['wochenarbeitszeit'] ?? '0.00');
            $_POST['urlaub_monatsanspruch'] = (string)($bestehend['urlaub_monatsanspruch'] ?? '0.00');
            $_POST['benutzername'] = (string)($bestehend['benutzername'] ?? '');
            $_POST['email'] = (string)($bestehend['email'] ?? '');
            $_POST['personalnummer'] = (string)($bestehend['personalnummer'] ?? '');
            $_POST['rfid_code'] = (string)($bestehend['rfid_code'] ?? '');
            $_POST['passwort_neu'] = '';
            $_POST['aktiv'] = ((int)($bestehend['aktiv'] ?? 0) === 1) ? '1' : '0';
            $_POST['ist_login_berechtigt'] = ((int)($bestehend['ist_login_berechtigt'] ?? 0) === 1) ? '1' : '0';

            $abteilungenBestehend = [];
            $stammabteilungBestehend = 0;
            try {
                $rowsAbt = Database::getInstanz()->fetchAlle(
                    'SELECT abteilung_id, ist_stammabteilung FROM mitarbeiter_hat_abteilung WHERE mitarbeiter_id = :mid ORDER BY abteilung_id ASC',
                    ['mid' => $id]
                );
                foreach ($rowsAbt as $rowAbt) {
                    $aid = (int)($rowAbt['abteilung_id'] ?? 0);
                    if ($aid <= 0) {
                        continue;
                    }
                    $abteilungenBestehend[] = (string)$aid;
                    if ((int)($rowAbt['ist_stammabteilung'] ?? 0) === 1) {
                        $stammabteilungBestehend = $aid;
                    }
                }
            } catch (\Throwable) {
                $abteilungenBestehend = [];
                $stammabteilungBestehend = 0;
            }
            $_POST['abteilungen_ids'] = $abteilungenBestehend;
            $_POST['stammabteilung_id'] = (string)$stammabteilungBestehend;
        }

        $mitarbeiterIdNachSave = null;

        $vorname  = trim((string)($_POST['vorname'] ?? ''));
        $nachname = trim((string)($_POST['nachname'] ?? ''));

        $geburtsdatumRaw = trim((string)($_POST['geburtsdatum'] ?? ''));
        $geburtsdatum    = $geburtsdatumRaw !== '' ? $geburtsdatumRaw : null;

        $eintrittsdatumRaw = trim((string)($_POST['eintrittsdatum'] ?? ''));
        $eintrittsdatum    = $eintrittsdatumRaw !== '' ? $eintrittsdatumRaw : null;

        $wochenRaw = trim((string)($_POST['wochenarbeitszeit'] ?? ''));
        $wochenarbeitszeit = $wochenRaw === '' ? '0.00' : str_replace(',', '.', $wochenRaw);

        $urlaubRaw = trim((string)($_POST['urlaub_monatsanspruch'] ?? ''));
        $urlaubMonatsanspruch = $urlaubRaw === '' ? '0.00' : str_replace(',', '.', $urlaubRaw);

        $benutzername = trim((string)($_POST['benutzername'] ?? ''));
        $email        = trim((string)($_POST['email'] ?? ''));
        $personalnummer = trim((string)($_POST['personalnummer'] ?? ''));
        $rfidCode     = trim((string)($_POST['rfid_code'] ?? ''));


        $stammabteilungIdPost = (int)($_POST['stammabteilung_id'] ?? 0);


        // Abteilungen (Mitgliedschaften) – optional, Mehrfach möglich
        $abteilungenIdsPost = $_POST['abteilungen_ids'] ?? [];
        if (!is_array($abteilungenIdsPost)) {
            $abteilungenIdsPost = [];
        }
        $tmpAbt = [];
        foreach ($abteilungenIdsPost as $aidRoh) {
            $aid = (int)$aidRoh;
            if ($aid > 0) {
                $tmpAbt[$aid] = true;
            }
        }
        // Stammabteilung ist immer auch eine Mitgliedschaft
        if ($stammabteilungIdPost > 0) {
            $tmpAbt[$stammabteilungIdPost] = true;
        }
        $abteilungenIdsPost = array_keys($tmpAbt);
        sort($abteilungenIdsPost);

        $aktiv = isset($_POST['aktiv']) && (string)$_POST['aktiv'] === '1' ? 1 : 0;
        $loginErlaubt = isset($_POST['ist_login_berechtigt']) && (string)$_POST['ist_login_berechtigt'] === '1' ? 1 : 0;

        // Dieselbe Absicherung wie bei den Rechten (T-136): Konnte die Maske die
        // Rollenliste nicht laden, hatte sie keine Kästchen – und ein leeres
        // `rollen_ids` hieße hier „alle Rollen weg". `null` = nicht anfassen.
        $rollenIdsPost = isset($_POST['rollen_nicht_geladen']) ? null : ($_POST['rollen_ids'] ?? []);
        if ($rollenIdsPost !== null && !is_array($rollenIdsPost)) {
            $rollenIdsPost = [];
        }

        // Scoped Rollen (abteilung) – POST (Phase 1)
        $scopeAbtAddRolleId     = (int)($_POST['scope_abteilung_add_rolle_id'] ?? 0);
        $scopeAbtAddAbteilungId = (int)($_POST['scope_abteilung_add_abteilung_id'] ?? 0);
        $scopeAbtAddUnter       = isset($_POST['scope_abteilung_add_unterbereiche']) ? 1 : 0;

        $scopeAbtRowIds = $_POST['scope_abteilung_row_ids'] ?? [];
        if (!is_array($scopeAbtRowIds)) {
            $scopeAbtRowIds = [];
        }
        $scopeAbtRowIds = array_map('intval', $scopeAbtRowIds);

        $scopeAbtUnter = $_POST['scope_abteilung_unterbereiche'] ?? [];
        if (!is_array($scopeAbtUnter)) {
            $scopeAbtUnter = [];
        }

        $scopeAbtDel = $_POST['scope_abteilung_delete'] ?? [];
        if (!is_array($scopeAbtDel)) {
            $scopeAbtDel = [];
        }
        $scopeAbtDelIdsTmp = [];
        foreach ($scopeAbtDel as $delIdRoh) {
            $did = (int)$delIdRoh;
            if ($did > 0) {
                $scopeAbtDelIdsTmp[$did] = true;
            }
        }
        $scopeAbtDelIds = array_keys($scopeAbtDelIdsTmp);

        $passwortNeu = trim((string)($_POST['passwort_neu'] ?? ''));

        // Rechte-Overrides aus POST parsen ("" = vererbt).
        //
        // T-136: Konnte die Maske die Rechte gar nicht anzeigen, hat sie auch
        // keine `recht_override`-Felder mitgeschickt. Ohne dieses Kennzeichen
        // liest das Speichern daraus „keine Overrides" und löscht unten alle
        // vorhandenen – ein stiller Rechteverlust an einem Tag, an dem nur die
        // Anzeige kaputt war. `null` heißt deshalb: nicht anfassen.
        $rechtOverridesToSave = isset($_POST['rechte_nicht_geladen']) ? null : [];
        $overridePost = $_POST['recht_override'] ?? [];
        if ($rechtOverridesToSave !== null && is_array($overridePost)) {
            foreach ($overridePost as $rechtIdRoh => $wert) {
                $rid = (int)$rechtIdRoh;
                if ($rid <= 0) {
                    continue;
                }
                $v = is_string($wert) ? trim($wert) : (is_int($wert) ? (string)$wert : '');
                if ($v === '') {
                    continue;
                }
                if ($v === '1') {
                    $rechtOverridesToSave[$rid] = 1;
                } elseif ($v === '0') {
                    $rechtOverridesToSave[$rid] = 0;
                }
            }
        }

        // Minimale Validierung
        if ($vorname === '' || $nachname === '') {
            $fehlermeldung = 'Vorname und Nachname sind Pflichtfelder.';

            $mitarbeiter = [
                'id'                    => $id > 0 ? $id : null,
                'vorname'               => $vorname,
                'nachname'              => $nachname,
                'geburtsdatum'          => $geburtsdatum,
                'eintrittsdatum'        => $eintrittsdatum,
                'wochenarbeitszeit'     => $wochenarbeitszeit,
                'urlaub_monatsanspruch' => $urlaubMonatsanspruch,
                'benutzername'          => $benutzername,
                'email'                 => $email,
                'personalnummer'        => $personalnummer,
                'rfid_code'             => $rfidCode,
                'stammabteilung_id'    => $stammabteilungIdPost > 0 ? $stammabteilungIdPost : null,
                'aktiv'                 => $aktiv,
                'ist_login_berechtigt'  => $loginErlaubt,
            ];

            $this->renderFormMitFehler($mitarbeiter, $fehlermeldung, $rollenIdsPost ?? []);
            return;
        }

        // Optionalfelder: leere Strings als NULL speichern
        $benutzernameDb = $benutzername !== '' ? $benutzername : null;
        $emailDb        = $email !== '' ? $email : null;
        $personalnummerDb = $personalnummer !== '' ? $personalnummer : null;
        $rfidDb         = $rfidCode !== '' ? $rfidCode : null;

        if ($personalnummerDb !== null && strlen($personalnummerDb) > 32) {
            $fehlermeldung = 'Personalnummer darf maximal 32 Zeichen haben.';

            $mitarbeiter = [
                'id'                    => $id > 0 ? $id : null,
                'vorname'               => $vorname,
                'nachname'              => $nachname,
                'geburtsdatum'          => $geburtsdatum,
                'eintrittsdatum'        => $eintrittsdatum,
                'wochenarbeitszeit'     => $wochenarbeitszeit,
                'urlaub_monatsanspruch' => $urlaubMonatsanspruch,
                'benutzername'          => $benutzername,
                'email'                 => $email,
                'personalnummer'        => $personalnummer,
                'rfid_code'             => $rfidCode,
                'stammabteilung_id'    => $stammabteilungIdPost > 0 ? $stammabteilungIdPost : null,
                'aktiv'                 => $aktiv,
                'ist_login_berechtigt'  => $loginErlaubt,
            ];

            $this->renderFormMitFehler($mitarbeiter, $fehlermeldung, $rollenIdsPost ?? []);
            return;
        }

        // Personalnummer: Duplikat-Check (freundliche Fehlermeldung statt DB-Fehler)
        if ($personalnummerDb !== null) {
            try {
                $db = Database::getInstanz();
                $row = $db->fetchEine(
                    'SELECT id FROM mitarbeiter WHERE personalnummer = :pn AND id <> :id LIMIT 1',
                    ['pn' => $personalnummerDb, 'id' => $id]
                );
            } catch (\Throwable $e) {
                $row = null;
                Logger::error('Personalnummer-Duplikatcheck fehlgeschlagen', [
                    'mitarbeiter_id'  => $id > 0 ? $id : null,
                    'personalnummer'  => $personalnummerDb,
                    'exception'       => $e->getMessage(),
                ], $id > 0 ? $id : null, null, 'mitarbeiter');
            }

            if ($row !== null) {
                $fehlermeldung = 'Personalnummer ist bereits vergeben.';

                $mitarbeiter = [
                    'id'                    => $id > 0 ? $id : null,
                    'vorname'               => $vorname,
                    'nachname'              => $nachname,
                    'geburtsdatum'          => $geburtsdatum,
                    'eintrittsdatum'        => $eintrittsdatum,
                    'wochenarbeitszeit'     => $wochenarbeitszeit,
                    'urlaub_monatsanspruch' => $urlaubMonatsanspruch,
                    'benutzername'          => $benutzername,
                    'email'                 => $email,
                    'personalnummer'        => $personalnummer,
                    'rfid_code'             => $rfidCode,
                    'stammabteilung_id'    => $stammabteilungIdPost > 0 ? $stammabteilungIdPost : null,
                    'aktiv'                 => $aktiv,
                    'ist_login_berechtigt'  => $loginErlaubt,
                ];

                $this->renderFormMitFehler($mitarbeiter, $fehlermeldung, $rollenIdsPost ?? []);
                return;
            }
        }

        // Passwort-Hash bestimmen
        $passwortHash = null;
        if ($id > 0) {
            $bestehend = $this->mitarbeiterModel->holeNachId($id);
            $passwortHashAlt = $bestehend['passwort_hash'] ?? null;

            if ($passwortNeu !== '') {
                $passwortHash = password_hash($passwortNeu, PASSWORD_DEFAULT);
            } else {
                $passwortHash = $passwortHashAlt;
            }
        } else {
            if ($passwortNeu !== '') {
                $passwortHash = password_hash($passwortNeu, PASSWORD_DEFAULT);
            } else {
                $passwortHash = null;
            }
        }

        $datenMitarbeiter = [
            'vorname'               => $vorname,
            'nachname'              => $nachname,
            'geburtsdatum'          => $geburtsdatum,
            'eintrittsdatum'        => $eintrittsdatum,
            'wochenarbeitszeit'     => $wochenarbeitszeit,
            'urlaub_monatsanspruch' => $urlaubMonatsanspruch,
            'benutzername'          => $benutzernameDb,
            'email'                 => $emailDb,
            'personalnummer'        => $personalnummerDb,
            'passwort_hash'         => $passwortHash,
            'rfid_code'             => $rfidDb,
            'aktiv'                 => $aktiv,
            'ist_login_berechtigt'  => $loginErlaubt,
        ];

        if ($id > 0) {
            $ok = $this->mitarbeiterModel->aktualisiereMitarbeiter($id, $datenMitarbeiter);
            if (!$ok) {
                $fehlermeldung = 'Der Mitarbeiter konnte nicht gespeichert werden.';

                $mitarbeiter               = $datenMitarbeiter;
                $mitarbeiter['id']         = $id;
                $mitarbeiter['stammabteilung_id'] = $stammabteilungIdPost;
                $mitarbeiter['abteilungen_ids'] = $abteilungenIdsPost;

                // Abteilungen-Liste laden (für Dropdowns)
                // Siehe oben (T-112): `holeAlleAktiven()` wirft nicht.
                $abteilungModel  = new AbteilungModel();
                $alleAbteilungen = $abteilungModel->holeAlleAktiven();

                $rollenScopesAbteilung = [];

                $rollen                    = [];
                $genehmiger                = [];
                $alleRollen                = [];
                $rollenIdsAusgewaehlt      = $rollenIdsPost ?? [];

                [$alleRollen, $rollenLadefehler] = $this->ladeRollenAuswahl($id > 0 ? $id : null);

                $csrfBereich = self::CSRF_BEREICH;
                require __DIR__ . '/../views/mitarbeiter/formular.php';
                return;
            }

            $mitarbeiterIdNachSave = $id;
        } else {
            $neueId = $this->mitarbeiterModel->erstelleMitarbeiter($datenMitarbeiter);
            if ($neueId === null) {
                $fehlermeldung = 'Der Mitarbeiter konnte nicht angelegt werden (evtl. Konflikt bei Benutzername/E-Mail/RFID).';

                $mitarbeiter               = $datenMitarbeiter;
                $mitarbeiter['id']         = null;
                $mitarbeiter['stammabteilung_id'] = $stammabteilungIdPost;
                $mitarbeiter['abteilungen_ids'] = $abteilungenIdsPost;

                // Abteilungen-Liste laden (für Dropdowns)
                // Siehe oben (T-112): `holeAlleAktiven()` wirft nicht.
                $abteilungModel  = new AbteilungModel();
                $alleAbteilungen = $abteilungModel->holeAlleAktiven();

                $rollenScopesAbteilung = [];

                $rollen                    = [];
                $genehmiger                = [];
                $alleRollen                = [];
                $rollenIdsAusgewaehlt      = $rollenIdsPost ?? [];

                [$alleRollen, $rollenLadefehler] = $this->ladeRollenAuswahl(null);

                $csrfBereich = self::CSRF_BEREICH;
                require __DIR__ . '/../views/mitarbeiter/formular.php';
                return;
            }

            $mitarbeiterIdNachSave = (int)$neueId;
        }

        // Rollen- und Genehmiger-Zuordnung speichern (falls eine Mitarbeiter-ID vorhanden ist)
        if ($mitarbeiterIdNachSave !== null) {
            // Personalnummer speichern (separat, da das alte Model sie noch nicht schreibt)
            try {
                $db = Database::getInstanz();
                $db->ausfuehren(
                    'UPDATE mitarbeiter SET personalnummer = :pn WHERE id = :id',
                    ['pn' => $personalnummerDb, 'id' => $mitarbeiterIdNachSave]
                );
            } catch (\Throwable $e) {
                Logger::error('Fehler beim Speichern der Personalnummer eines Mitarbeiters (Controller)', [
                    'mitarbeiter_id' => $mitarbeiterIdNachSave,
                    'personalnummer' => $personalnummerDb,
                    'exception'      => $e->getMessage(),
                ], $mitarbeiterIdNachSave, null, 'mitarbeiter');

                $_SESSION['mitarbeiter_admin_flash_error'] = 'Personalnummer konnte nicht gespeichert werden. Bitte Admin informieren.';
                header('Location: ?seite=mitarbeiter_admin_bearbeiten&id=' . (int)$mitarbeiterIdNachSave);
                exit;
            }

            // Eintrittsdatum speichern (optional; darf auch NULL sein)
            // (Separat, da das alte Model den Wert (noch) nicht schreibt)
            try {
                $db = Database::getInstanz();
                $db->ausfuehren(
                    'UPDATE mitarbeiter SET eintrittsdatum = :dt WHERE id = :id',
                    ['dt' => $eintrittsdatum, 'id' => $mitarbeiterIdNachSave]
                );
            } catch (\Throwable $e) {
                // Soft-Fail: Wenn Migration noch nicht gelaufen ist (Spalte fehlt), soll der Save nicht abbrechen.
                Logger::error('Fehler beim Speichern des Eintrittsdatums eines Mitarbeiters (Controller)', [
                    'mitarbeiter_id' => $mitarbeiterIdNachSave,
                    'eintrittsdatum' => $eintrittsdatum,
                    'exception'      => $e->getMessage(),
                ], $mitarbeiterIdNachSave, null, 'mitarbeiter');
            }

            // Abteilungen speichern (Mitgliedschaften + optionale Stammabteilung)
            try {
                $pdo = Database::getInstanz()->getVerbindung();
                $pdo->query('SELECT 1 FROM mitarbeiter_hat_abteilung LIMIT 1');

                $pdo->beginTransaction();

                // Alle bisherigen Mitgliedschaften ersetzen (optional kann auch leer sein)
                $stmtDel = $pdo->prepare('DELETE FROM mitarbeiter_hat_abteilung WHERE mitarbeiter_id = :mid');
                $stmtDel->execute([':mid' => $mitarbeiterIdNachSave]);

                if (count($abteilungenIdsPost) > 0) {
                    $stmtIns = $pdo->prepare(
                        'INSERT INTO mitarbeiter_hat_abteilung (mitarbeiter_id, abteilung_id, ist_stammabteilung) VALUES (:mid, :aid, :stamm)'
                    );

                    foreach ($abteilungenIdsPost as $aid) {
                        $aid = (int)$aid;
                        if ($aid <= 0) {
                            continue;
                        }

                        $istStamm = ($stammabteilungIdPost > 0 && $aid === (int)$stammabteilungIdPost) ? 1 : 0;
                        $stmtIns->execute([
                            ':mid'   => $mitarbeiterIdNachSave,
                            ':aid'   => $aid,
                            ':stamm' => $istStamm,
                        ]);
                    }
                }

                $pdo->commit();
            } catch (\Throwable $e) {
                try {
                    if (isset($pdo) && $pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                } catch (\Throwable) {
                    // ignore
                }

                Logger::error('Fehler beim Speichern der Abteilungs-Mitgliedschaften eines Mitarbeiters (Controller)', [
                    'mitarbeiter_id'       => $mitarbeiterIdNachSave,
                    'stammabteilung_id'    => $stammabteilungIdPost,
                    'abteilungen_ids'      => $abteilungenIdsPost,
                    'exception'            => $e->getMessage(),
                ], $mitarbeiterIdNachSave, null, 'abteilung');
                $_SESSION['mitarbeiter_admin_flash_error'] = 'Abteilungen konnten nicht gespeichert werden. Bitte Admin informieren.';
            }

            if ($rechteAbschnittSpeichern) {
                $rechteRuecksprungUrl = '?seite=mitarbeiter_rechte&id=' . (int)$mitarbeiterIdNachSave;

            // Rollen speichern. `null` heißt „die Maske konnte die Rollenliste
            // nicht anzeigen" – dann bleibt die Zuordnung, wie sie ist (T-136).
            if ($rollenIdsPost === null) {
                Logger::warn('Rollen unverändert gelassen: Die Maske konnte die Rollenliste nicht laden', [
                    'mitarbeiter_id' => $mitarbeiterIdNachSave,
                ], $mitarbeiterIdNachSave, null, 'rolle');
            } else {
                try {
                    $rollenZuordnungModel = new MitarbeiterHatRolleModel();
                    $rollenZuordnungModel->speichereRollenFuerMitarbeiter($mitarbeiterIdNachSave, $rollenIdsPost);
                } catch (\Throwable $e) {
                    Logger::error('Fehler beim Speichern der Rollen eines Mitarbeiters (Controller)', [
                        'mitarbeiter_id' => $mitarbeiterIdNachSave,
                        'rollen_ids'     => $rollenIdsPost,
                        'exception'      => $e->getMessage(),
                    ], $mitarbeiterIdNachSave, null, 'rolle');
                }
            }



            // Wenn der Admin seinen eigenen Datensatz editiert hat: Session-Rechte/Superuser-Cache leeren,
            // damit Rollen-Änderungen sofort greifen (kein Logout nötig).
            try {
                $angemeldetId = $this->authService->holeAngemeldeteMitarbeiterId();
                if ($angemeldetId !== null && (int)$angemeldetId === (int)$mitarbeiterIdNachSave) {
                    if (session_status() !== PHP_SESSION_ACTIVE) {
                        session_start();
                    }
                    unset(
                        $_SESSION['auth_rechte_codes'],
                        $_SESSION['auth_rechte_mitarbeiter_id'],
                        $_SESSION['auth_ist_superuser'],
                        $_SESSION['auth_ist_superuser_mitarbeiter_id']
                    );
                }
            } catch (\Throwable) {
                // ignorieren
            }

            // Scoped Rollen (global) spiegeln (neues Modell, Migration 17).
            // Fail-safe: wenn Tabelle nicht existiert, bleibt Legacy bestehen.
            // Und wie eine Zeile darüber: `null` heißt „nicht anfassen" (T-136),
            // sonst löscht das `DELETE` hier die Spiegelung gleich mit.
            try {
                $pdo = Database::getInstanz()->getVerbindung();
                $pdo->query('SELECT 1 FROM mitarbeiter_hat_rolle_scope LIMIT 1');

                if ($rollenIdsPost !== null) {
                    $pdo->beginTransaction();

                    $stmtDelScope = $pdo->prepare(
                        "DELETE FROM mitarbeiter_hat_rolle_scope
                         WHERE mitarbeiter_id = :mid
                           AND scope_typ = 'global'
                           AND scope_id = 0"
                    );
                    $stmtDelScope->execute([':mid' => $mitarbeiterIdNachSave]);

                    $rollenIdsUniq = [];
                    foreach ($rollenIdsPost as $ridRoh) {
                        $rid = (int)$ridRoh;
                        if ($rid > 0) {
                            $rollenIdsUniq[$rid] = true;
                        }
                    }

                    if (count($rollenIdsUniq) > 0) {
                        $stmtInsScope = $pdo->prepare(
                            "INSERT INTO mitarbeiter_hat_rolle_scope (mitarbeiter_id, rolle_id, scope_typ, scope_id, gilt_unterbereiche)
                             VALUES (:mid, :rid, 'global', 0, 1)"
                        );

                        foreach (array_keys($rollenIdsUniq) as $rid) {
                            $stmtInsScope->execute([
                                ':mid' => $mitarbeiterIdNachSave,
                                ':rid' => (int)$rid,
                            ]);
                        }
                    }

                    $pdo->commit();
                }
            } catch (\Throwable $e) {
                // Transaktion sauber beenden (falls gestartet)
                try {
                    $pdo = Database::getInstanz()->getVerbindung();
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                } catch (\Throwable) {
                    // ignorieren
                }

                Logger::error('Fehler beim Spiegeln der globalen Rollen in mitarbeiter_hat_rolle_scope', [
                    'mitarbeiter_id' => $mitarbeiterIdNachSave,
                    'rollen_ids'     => $rollenIdsPost,
                    'exception'      => $e->getMessage(),
                ], $mitarbeiterIdNachSave, null, 'rolle');
            }
            
            // Scoped Rollen (abteilung) speichern (Phase 1)
            // Fail-safe: wenn Tabelle noch nicht existiert (Migration 17 nicht eingespielt), bleibt alles wie vorher.
            if (count($scopeAbtRowIds) > 0 || count($scopeAbtDelIds) > 0 || ($scopeAbtAddRolleId > 0 && $scopeAbtAddAbteilungId > 0)) {
                $pdoScope = null;
                try {
                    $pdoScope = Database::getInstanz()->getVerbindung();
                    $pdoScope->query('SELECT 1 FROM mitarbeiter_hat_rolle_scope LIMIT 1');

                    $pdoScope->beginTransaction();

                    // Löschen
                    if (count($scopeAbtDelIds) > 0) {
                        $stmtDelAbt = $pdoScope->prepare(
                            "DELETE FROM mitarbeiter_hat_rolle_scope
                             WHERE id = :id
                               AND mitarbeiter_id = :mid
                               AND scope_typ = 'abteilung'"
                        );
                        foreach ($scopeAbtDelIds as $delId) {
                            $delId = (int)$delId;
                            if ($delId <= 0) {
                                continue;
                            }
                            $stmtDelAbt->execute([
                                ':id'  => $delId,
                                ':mid' => $mitarbeiterIdNachSave,
                            ]);
                        }
                    }

                    // Unterbereiche-Flag aktualisieren (für verbleibende Einträge)
                    if (count($scopeAbtRowIds) > 0) {
                        $delSet = [];
                        foreach ($scopeAbtDelIds as $d) {
                            $d = (int)$d;
                            if ($d > 0) {
                                $delSet[$d] = true;
                            }
                        }

                        $stmtUpdAbt = $pdoScope->prepare(
                            "UPDATE mitarbeiter_hat_rolle_scope
                             SET gilt_unterbereiche = :gilt
                             WHERE id = :id
                               AND mitarbeiter_id = :mid
                               AND scope_typ = 'abteilung'"
                        );

                        foreach ($scopeAbtRowIds as $rowId) {
                            $rowId = (int)$rowId;
                            if ($rowId <= 0 || isset($delSet[$rowId])) {
                                continue;
                            }

                            $gilt = (isset($scopeAbtUnter[(string)$rowId]) || isset($scopeAbtUnter[$rowId])) ? 1 : 0;

                            $stmtUpdAbt->execute([
                                ':gilt' => $gilt,
                                ':id'   => $rowId,
                                ':mid'  => $mitarbeiterIdNachSave,
                            ]);
                        }
                    }

                    // Hinzufügen (ein Eintrag pro Speichern)
                    //
                    // Die Konstante bleibt als Schalter stehen: Sie sagt, ob der
                    // Abteilungsbezug überhaupt irgendetwas bewirkt. Heute tut er
                    // das für die Urlaubsgenehmigung (`UrlaubGenehmigungService`);
                    // wäre das wieder nicht der Fall, dürfte die Maske auch keine
                    // Zeilen mehr anlegen, die nichts bewirken – das war der Grund
                    // für die Sperre in P-2026-08-10-25.
                    if (self::SCOPE_ABTEILUNG_AKTIV && $scopeAbtAddRolleId > 0 && $scopeAbtAddAbteilungId > 0) {
                        $stmtInsAbt = $pdoScope->prepare(
                            "INSERT INTO mitarbeiter_hat_rolle_scope
                                (mitarbeiter_id, rolle_id, scope_typ, scope_id, gilt_unterbereiche)
                             VALUES
                                (:mid, :rid, 'abteilung', :sid, :gilt)
                             ON DUPLICATE KEY UPDATE gilt_unterbereiche = VALUES(gilt_unterbereiche)"
                        );
                        $stmtInsAbt->execute([
                            ':mid'  => $mitarbeiterIdNachSave,
                            ':rid'  => $scopeAbtAddRolleId,
                            ':sid'  => $scopeAbtAddAbteilungId,
                            ':gilt' => $scopeAbtAddUnter,
                        ]);
                    }

                    $pdoScope->commit();
                } catch (\Throwable $e) {
                    // Wenn Tabelle fehlt: stillschweigend (Setup/Legacy). Sonst Fehler sichtbar machen.
                    $msg = $e->getMessage();
                    $tableMissing =
                        (stripos($msg, 'mitarbeiter_hat_rolle_scope') !== false)
                        && (stripos($msg, 'doesn\'t exist') !== false || stripos($msg, 'unknown table') !== false || stripos($msg, '42s02') !== false);

                    try {
                        if ($pdoScope instanceof \PDO && $pdoScope->inTransaction()) {
                            $pdoScope->rollBack();
                        }
                    } catch (\Throwable) {
                        // ignorieren
                    }

                    if (!$tableMissing) {
                        Logger::error('Fehler beim Speichern der Abteilungs-Rollen eines Mitarbeiters (Controller)', [
                            'mitarbeiter_id' => $mitarbeiterIdNachSave,
                            'add_rolle_id'   => $scopeAbtAddRolleId,
                            'add_scope_id'   => $scopeAbtAddAbteilungId,
                            'delete_ids'     => $scopeAbtDelIds,
                            'exception'      => $e->getMessage(),
                        ], $mitarbeiterIdNachSave, null, 'rolle');

                        if (session_status() !== PHP_SESSION_ACTIVE) {
                            session_start();
                        }
                        $_SESSION['mitarbeiter_admin_flash_error'] = 'Abteilungs-Rollen konnten nicht gespeichert werden. Bitte Admin informieren.';
                        header('Location: ' . $rechteRuecksprungUrl);
                        exit;
                    }
                }
            }

// Genehmiger speichern
            $genehmigerIds        = $_POST['genehmiger_id'] ?? [];
            $genehmigerPrioritaet = $_POST['genehmiger_prio'] ?? [];
            $genehmigerBeschr     = $_POST['genehmiger_beschreibung'] ?? [];

            if (!is_array($genehmigerIds)) {
                $genehmigerIds = [];
            }
            if (!is_array($genehmigerPrioritaet)) {
                $genehmigerPrioritaet = [];
            }
            if (!is_array($genehmigerBeschr)) {
                $genehmigerBeschr = [];
            }

            $genehmigerDaten = [];

            foreach ($genehmigerIds as $index => $gidRoh) {
                $gid = (int)$gidRoh;
                if ($gid <= 0) {
                    continue;
                }

                $prioRoh = $genehmigerPrioritaet[$index] ?? null;
                $prio    = $prioRoh !== null && $prioRoh !== '' ? (int)$prioRoh : 0;
                $besch   = $genehmigerBeschr[$index] ?? null;

                $genehmigerDaten[] = [
                    'genehmiger_mitarbeiter_id' => $gid,
                    'prioritaet'                => $prio,
                    'kommentar'                => $besch,
                ];
            }

            try {
                $genehmigerModel = new MitarbeiterGenehmigerModel();
                $okGenehmiger = $genehmigerModel->speichereGenehmigerFuerMitarbeiter($mitarbeiterIdNachSave, $genehmigerDaten);

                if ($okGenehmiger !== true) {
                    $_SESSION['mitarbeiter_admin_flash_error'] = 'Genehmiger konnten nicht gespeichert werden. Bitte Admin informieren.';
                    header('Location: ' . $rechteRuecksprungUrl);
                    exit;
                }
            } catch (\Throwable $e) {
                Logger::error('Fehler beim Speichern der Genehmiger eines Mitarbeiters (Controller)', [
                    'mitarbeiter_id' => $mitarbeiterIdNachSave,
                    'genehmiger'     => $genehmigerDaten,
                    'exception'      => $e->getMessage(),
                ], $mitarbeiterIdNachSave, null, 'genehmiger');

                $_SESSION['mitarbeiter_admin_flash_error'] = 'Genehmiger konnten nicht gespeichert werden. Bitte Admin informieren.';
                header('Location: ' . $rechteRuecksprungUrl);
                exit;
            }

            // Rechte-Overrides speichern (Allow/Deny).
            //
            // `null` heißt „die Maske konnte die Rechte nicht anzeigen" (T-136).
            // Dann wird hier **nichts** angefasst: Das `DELETE` unten würde
            // sonst alle vorhandenen Overrides löschen, weil das Formular
            // mangels Kästchen keine mitschicken konnte.
            if ($rechtOverridesToSave === null) {
                Logger::warn('Rechte-Overrides unverändert gelassen: Die Maske konnte die Rechte nicht laden', [
                    'mitarbeiter_id' => $mitarbeiterIdNachSave,
                ], $mitarbeiterIdNachSave, null, 'recht');

                $_SESSION['mitarbeiter_admin_flash_error'] = 'Die Rechte konnten nicht geladen werden. '
                    . 'Alles andere wurde gespeichert, die Rechte-Overrides dieses Mitarbeiters '
                    . 'blieben unverändert.';

                header('Location: ' . $rechteRuecksprungUrl);
                exit;
            }

            try {
                $pdo = Database::getInstanz()->getVerbindung();

                // Fail-safe: wenn Tabelle nicht existiert (Setup), nichts kaputt machen.
                $pdo->query('SELECT 1 FROM mitarbeiter_hat_recht LIMIT 1');

                $pdo->beginTransaction();

                // Wie bei der Rolle (T-137): nur wegnehmen, was die Maske zur
                // Auswahl gestellt hat. Sie zeigt nur aktive Rechte, also
                // dürfen Overrides auf inaktive Rechte hier nicht mit
                // verschwinden.
                $stmtDel = $pdo->prepare(
                    'DELETE FROM mitarbeiter_hat_recht
                      WHERE mitarbeiter_id = :mid
                        AND recht_id IN (SELECT id FROM recht WHERE aktiv = 1)'
                );
                $stmtDel->execute([':mid' => $mitarbeiterIdNachSave]);

                if (count($rechtOverridesToSave) > 0) {
                    $stmtIns = $pdo->prepare(
                        'INSERT INTO mitarbeiter_hat_recht (mitarbeiter_id, recht_id, erlaubt) VALUES (:mid, :rid, :allow)'
                    );

                    foreach ($rechtOverridesToSave as $rid => $allow) {
                        $stmtIns->execute([
                            ':mid'   => $mitarbeiterIdNachSave,
                            ':rid'   => (int)$rid,
                            ':allow' => (int)$allow,
                        ]);
                    }
                }

                $pdo->commit();

                // Wenn der Admin seinen eigenen Datensatz editiert hat: Session-Rechte-Cache leeren,
                // damit Änderungen sofort greifen (kein Logout nötig).
                $angemeldetId = $this->authService->holeAngemeldeteMitarbeiterId();
                if ($angemeldetId !== null && (int)$angemeldetId === (int)$mitarbeiterIdNachSave) {
                    if (session_status() !== PHP_SESSION_ACTIVE) {
                        session_start();
                    }
                    unset(
                        $_SESSION['auth_rechte_codes'],
                        $_SESSION['auth_rechte_mitarbeiter_id'],
                        $_SESSION['auth_ist_superuser'],
                        $_SESSION['auth_ist_superuser_mitarbeiter_id']
                    );
                }
            } catch (\Throwable $e) {
                // Transaktion sauber beenden
                try {
                    $pdo = Database::getInstanz()->getVerbindung();
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                } catch (\Throwable) {
                    // ignorieren
                }

                Logger::error('Fehler beim Speichern der Rechte-Overrides eines Mitarbeiters (Controller)', [
                    'mitarbeiter_id' => $mitarbeiterIdNachSave,
                    'overrides'      => $rechtOverridesToSave,
                    'exception'      => $e->getMessage(),
                ], $mitarbeiterIdNachSave, null, 'recht');

                $_SESSION['mitarbeiter_admin_flash_error'] = 'Rechte-Overrides konnten nicht gespeichert werden. Bitte Admin informieren.';
                header('Location: ' . $rechteRuecksprungUrl);
                exit;
            }
            }
        }

        if ($rechteAbschnittSpeichern && $mitarbeiterIdNachSave !== null) {
            $_SESSION['mitarbeiter_admin_flash_success'] = 'Rollen & Rechte wurden gespeichert.';
            header('Location: ?seite=mitarbeiter_rechte&id=' . (int)$mitarbeiterIdNachSave);
            return;
        }

        header('Location: ?seite=mitarbeiter_admin');
    }

    private function speichereStundenkontoKorrekturNur(): void
    {
        if (!$this->pruefeZugriff()) {
            return;
        }

        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }

        if (!$this->authService->hatRecht('STUNDENKONTO_VERWALTEN')) {
            $_SESSION['mitarbeiter_admin_flash_error'] = 'Kein Zugriff: Stundenkonto verwalten.';
            header('Location: ?seite=mitarbeiter_admin');
            exit;
        }

        $mid = isset($_POST['id']) ? (int)$_POST['id'] : 0;
        if ($mid <= 0) {
            $_SESSION['mitarbeiter_admin_flash_error'] = 'Ungültiger Mitarbeiter (ID fehlt).';
            header('Location: ?seite=mitarbeiter_admin');
            exit;
        }

        $deltaRaw = trim((string)($_POST['stundenkonto_delta_stunden'] ?? ''));
        $begruendung = trim((string)($_POST['stundenkonto_begruendung'] ?? ''));
        $wirksam = trim((string)($_POST['stundenkonto_wirksam_datum'] ?? ''));

        if ($wirksam === '') {
            $wirksam = (new \DateTimeImmutable('today'))->format('Y-m-d');
        }

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $wirksam)) {
            $_SESSION['mitarbeiter_admin_flash_error'] = 'Wirksam-Datum ist ungültig.';
            header('Location: ' . $this->stundenkontoRuecksprungUrl($mid));
            exit;
        }

        if ($deltaRaw === '') {
            $_SESSION['mitarbeiter_admin_flash_error'] = 'Delta (Stunden) ist Pflicht.';
            header('Location: ' . $this->stundenkontoRuecksprungUrl($mid));
            exit;
        }

        $deltaNorm = str_replace(',', '.', $deltaRaw);
        if (!is_numeric($deltaNorm)) {
            $_SESSION['mitarbeiter_admin_flash_error'] = 'Delta (Stunden) muss eine Zahl sein.';
            header('Location: ' . $this->stundenkontoRuecksprungUrl($mid));
            exit;
        }

        $deltaStunden = (float)$deltaNorm;
        $deltaMinuten = (int)round($deltaStunden * 60);

        if ($deltaMinuten === 0) {
            $_SESSION['mitarbeiter_admin_flash_error'] = 'Delta darf nicht 0 sein.';
            header('Location: ' . $this->stundenkontoRuecksprungUrl($mid));
            exit;
        }

        if ($begruendung === '') {
            $_SESSION['mitarbeiter_admin_flash_error'] = 'Begründung ist Pflicht.';
            header('Location: ' . $this->stundenkontoRuecksprungUrl($mid));
            exit;
        }

        $erstelltVon = $this->authService->holeAngemeldeteMitarbeiterId();
        if ($erstelltVon === null || $erstelltVon <= 0) {
            $_SESSION['mitarbeiter_admin_flash_error'] = 'Nicht angemeldet.';
            header('Location: ?seite=login');
            exit;
        }

        $stealth = isset($_POST['stundenkonto_stealth']) && (string)$_POST['stundenkonto_stealth'] === '1';

        try {
            $db = Database::getInstanz();
            $db->ausfuehren(
                'INSERT INTO stundenkonto_korrektur (mitarbeiter_id, wirksam_datum, delta_minuten, typ, batch_id, begruendung, erstellt_von_mitarbeiter_id, stealth)
                 VALUES (:mid, :wirksam, :delta, \'manuell\', NULL, :begr, :von, :stealth)',
                [
                    'mid'     => $mid,
                    'wirksam' => $wirksam,
                    'delta'   => $deltaMinuten,
                    'begr'    => $begruendung,
                    'von'     => $erstelltVon,
                    'stealth' => $stealth ? 1 : 0,
                ]
            );

            $korrekturId = 0;
            try {
                $korrekturId = (int)$db->letzteInsertId();
            } catch (\Throwable) {
                $korrekturId = 0;
            }

            Logger::info('Stundenkonto-Korrektur gebucht', [
                'korrektur_id'   => $korrekturId,
                'mitarbeiter_id' => $mid,
                'wirksam_datum'  => $wirksam,
                'delta_minuten'  => $deltaMinuten,
                'begruendung'    => $begruendung,
                'erstellt_von'   => $erstelltVon,
                'typ'            => 'manuell',
                'stealth'        => $stealth ? 1 : 0,
            ], $mid, null, 'stundenkonto');

            $_SESSION['mitarbeiter_admin_flash_success'] = 'Stundenkonto-Korrektur gespeichert.';
            header('Location: ' . $this->stundenkontoRuecksprungUrl($mid));
            exit;
        } catch (\Throwable $e) {
            Logger::error('Fehler beim Speichern der Stundenkonto-Korrektur', [
                'mitarbeiter_id' => $mid,
                'wirksam'        => $wirksam,
                'delta_minuten'  => $deltaMinuten,
                'begruendung'    => $begruendung,
                'exception'      => $e->getMessage(),
            ], $mid, null, 'stundenkonto');

            $_SESSION['mitarbeiter_admin_flash_error'] = 'Stundenkonto-Korrektur konnte nicht gespeichert werden. Bitte Admin informieren.';
            header('Location: ' . $this->stundenkontoRuecksprungUrl($mid));
            exit;
        }
    }

    private function speichereStundenkontoBatchNur(): void
    {
        if (!$this->pruefeZugriff()) {
            return;
        }

        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }

        if (!$this->authService->hatRecht('STUNDENKONTO_VERWALTEN')) {
            $_SESSION['mitarbeiter_admin_flash_error'] = 'Kein Zugriff: Stundenkonto verwalten.';
            header('Location: ?seite=mitarbeiter_admin');
            exit;
        }

        $mid = isset($_POST['id']) ? (int)$_POST['id'] : 0;
        if ($mid <= 0) {
            $_SESSION['mitarbeiter_admin_flash_error'] = 'Ungültiger Mitarbeiter (ID fehlt).';
            header('Location: ?seite=mitarbeiter_admin');
            exit;
        }

        $modus = trim((string)($_POST['stundenkonto_batch_modus'] ?? ''));
        $deltaRaw = trim((string)($_POST['stundenkonto_batch_delta_stunden'] ?? ''));
        $von = trim((string)($_POST['stundenkonto_batch_von_datum'] ?? ''));
        $bis = trim((string)($_POST['stundenkonto_batch_bis_datum'] ?? ''));
        $nurArbeitstage = isset($_POST['stundenkonto_batch_nur_arbeitstage']) && (string)$_POST['stundenkonto_batch_nur_arbeitstage'] === '1';
        $begruendung = trim((string)($_POST['stundenkonto_batch_begruendung'] ?? ''));

        $gueltigeModi = ['gesamt_gleichmaessig', 'minuten_pro_tag'];
        if (!in_array($modus, $gueltigeModi, true)) {
            $_SESSION['mitarbeiter_admin_flash_error'] = 'Modus ist ungültig.';
            header('Location: ' . $this->stundenkontoRuecksprungUrl($mid));
            exit;
        }

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $von) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $bis)) {
            $_SESSION['mitarbeiter_admin_flash_error'] = 'Von/Bis-Datum ist ungültig.';
            header('Location: ' . $this->stundenkontoRuecksprungUrl($mid));
            exit;
        }

        try {
            $dtVon = new \DateTimeImmutable($von);
            $dtBis = new \DateTimeImmutable($bis);
        } catch (\Throwable) {
            $_SESSION['mitarbeiter_admin_flash_error'] = 'Von/Bis-Datum ist ungültig.';
            header('Location: ' . $this->stundenkontoRuecksprungUrl($mid));
            exit;
        }

        if ($dtVon > $dtBis) {
            $_SESSION['mitarbeiter_admin_flash_error'] = 'Von-Datum darf nicht nach dem Bis-Datum liegen.';
            header('Location: ' . $this->stundenkontoRuecksprungUrl($mid));
            exit;
        }

        if ($deltaRaw === '') {
            $_SESSION['mitarbeiter_admin_flash_error'] = 'Delta (Stunden) ist Pflicht.';
            header('Location: ' . $this->stundenkontoRuecksprungUrl($mid));
            exit;
        }

        $deltaNorm = str_replace(',', '.', $deltaRaw);
        if (!is_numeric($deltaNorm)) {
            $_SESSION['mitarbeiter_admin_flash_error'] = 'Delta (Stunden) muss eine Zahl sein.';
            header('Location: ' . $this->stundenkontoRuecksprungUrl($mid));
            exit;
        }

        $deltaStunden = (float)$deltaNorm;
        $deltaMinuten = (int)round($deltaStunden * 60);

        if ($deltaMinuten === 0) {
            $_SESSION['mitarbeiter_admin_flash_error'] = 'Delta darf nicht 0 sein.';
            header('Location: ' . $this->stundenkontoRuecksprungUrl($mid));
            exit;
        }

        if ($begruendung === '') {
            $_SESSION['mitarbeiter_admin_flash_error'] = 'Begründung ist Pflicht.';
            header('Location: ' . $this->stundenkontoRuecksprungUrl($mid));
            exit;
        }

        $erstelltVon = $this->authService->holeAngemeldeteMitarbeiterId();
        if ($erstelltVon === null || $erstelltVon <= 0) {
            $_SESSION['mitarbeiter_admin_flash_error'] = 'Nicht angemeldet.';
            header('Location: ?seite=login');
            exit;
        }

        $stealth = isset($_POST['stundenkonto_stealth']) && (string)$_POST['stundenkonto_stealth'] === '1';

        // Ziel-Tage ermitteln
        $tage = [];
        $period = new \DatePeriod(
            $dtVon,
            new \DateInterval('P1D'),
            $dtBis->modify('+1 day')
        );

        foreach ($period as $dt) {
            if (!($dt instanceof \DateTimeImmutable)) {
                continue;
            }

            if ($nurArbeitstage) {
                $dow = (int)$dt->format('N');
                if ($dow > 5) {
                    continue;
                }
            }

            $tage[] = $dt;
        }

        if (count($tage) === 0) {
            $_SESSION['mitarbeiter_admin_flash_error'] = 'Es wurden keine passenden Tage im Zeitraum gefunden.';
            header('Location: ' . $this->stundenkontoRuecksprungUrl($mid));
            exit;
        }

        // Guard: zu große Batchs vermeiden (Performance/Bedienbarkeit)
        if (count($tage) > 10000) {
            $_SESSION['mitarbeiter_admin_flash_error'] = 'Zu viele Tage im Zeitraum (>' . 10000 . '). Bitte Zeitraum splitten.';
            header('Location: ' . $this->stundenkontoRuecksprungUrl($mid));
            exit;
        }

        // Deltas pro Tag berechnen
        $deltasProTag = [];
        $gesamtMinuten = null;
        $minutenProTag = null;

        if ($modus === 'minuten_pro_tag') {
            $minutenProTag = $deltaMinuten;
            $gesamtMinuten = $minutenProTag * count($tage);

            foreach ($tage as $dt) {
                $deltasProTag[] = $minutenProTag;
            }
        } else {
            // gesamt_gleichmaessig
            $gesamtMinuten = $deltaMinuten;

            $n = count($tage);
            $basis = intdiv($gesamtMinuten, $n);
            $rest = $gesamtMinuten - ($basis * $n);

            $restAbs = abs($rest);
            $restSign = $rest < 0 ? -1 : 1;

            for ($i = 0; $i < $n; $i++) {
                $d = $basis;
                if ($restAbs > 0 && $i < $restAbs) {
                    $d += $restSign;
                }
                $deltasProTag[] = $d;
            }
        }

        // Persistieren (Batch + auto-Korrekturen)
        try {
            $db = Database::getInstanz();
            $pdo = $db->getVerbindung();
            $pdo->beginTransaction();

            $db->ausfuehren(
                'INSERT INTO stundenkonto_batch (mitarbeiter_id, modus, von_datum, bis_datum, gesamt_minuten, minuten_pro_tag, nur_arbeitstage, begruendung, erstellt_von_mitarbeiter_id, stealth)
                 VALUES (:mid, :modus, :von, :bis, :gesamt, :mpt, :nur, :begr, :vonmid, :stealth)',
                [
                    'mid'   => $mid,
                    'modus' => $modus,
                    'von'   => $von,
                    'bis'   => $bis,
                    'gesamt'=> $gesamtMinuten,
                    'mpt'   => $minutenProTag,
                    'nur'   => $nurArbeitstage ? 1 : 0,
                    'begr'  => $begruendung,
                    'vonmid'=> $erstelltVon,
                    'stealth' => $stealth ? 1 : 0,
                ]
            );

            $batchId = (int)$db->letzteInsertId();

            $stmt = $pdo->prepare(
                'INSERT INTO stundenkonto_korrektur (mitarbeiter_id, wirksam_datum, delta_minuten, typ, batch_id, begruendung, erstellt_von_mitarbeiter_id, stealth)
                 VALUES (:mid, :datum, :delta, \'verteilung\', :bid, :begr, :von, :stealth)'
            );

            foreach ($tage as $idx => $dt) {
                $stmt->execute([
                    ':mid'   => $mid,
                    ':datum' => $dt->format('Y-m-d'),
                    ':delta' => (int)$deltasProTag[$idx],
                    ':bid'   => $batchId,
                    ':begr'  => $begruendung,
                    ':von'   => $erstelltVon,
                    ':stealth' => $stealth ? 1 : 0,
                ]);
            }

            $pdo->commit();

            $sign = $gesamtMinuten < 0 ? '-' : '+';
            $abs = abs((int)$gesamtMinuten);
            $h = intdiv($abs, 60);
            $m = $abs % 60;
            $sumTxt = sprintf('%s%d:%02d', $sign, $h, $m);

            Logger::info('Stundenkonto-Verteilbuchung gebucht', [
                'batch_id'        => $batchId,
                'mitarbeiter_id'  => $mid,
                'modus'           => $modus,
                'von_datum'       => $von,
                'bis_datum'       => $bis,
                'nur_arbeitstage' => $nurArbeitstage,
                'tage_anzahl'     => count($tage),
                'gesamt_minuten'  => (int)$gesamtMinuten,
                'minuten_pro_tag' => $minutenProTag,
                'summe_text'      => $sumTxt,
                'begruendung'     => $begruendung,
                'erstellt_von'    => $erstelltVon,
                'typ'             => 'verteilung',
                'stealth'         => $stealth ? 1 : 0,
            ], $mid, null, 'stundenkonto');

            $_SESSION['mitarbeiter_admin_flash_success'] = 'Verteilbuchung gespeichert (Batch #' . $batchId . '): ' . count($tage) . ' Tage, Summe ' . $sumTxt . '.';
            header('Location: ' . $this->stundenkontoRuecksprungUrl($mid));
            exit;
        } catch (\Throwable $e) {
            try {
                $db = Database::getInstanz();
                $pdo = $db->getVerbindung();
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
            } catch (\Throwable) {
                // ignore
            }

            Logger::error('Fehler beim Speichern der Stundenkonto-Verteilbuchung (Batch)', [
                'mitarbeiter_id' => $mid,
                'modus'          => $modus,
                'von_datum'      => $von,
                'bis_datum'      => $bis,
                'delta_minuten'  => $deltaMinuten,
                'nur_arbeitstage'=> $nurArbeitstage,
                'begruendung'    => $begruendung,
                'exception'      => $e->getMessage(),
            ], $mid, null, 'stundenkonto');

            $_SESSION['mitarbeiter_admin_flash_error'] = 'Verteilbuchung konnte nicht gespeichert werden. Bitte Admin informieren.';
            header('Location: ' . $this->stundenkontoRuecksprungUrl($mid));
            exit;
        }
    }

    private function speichereStundenkontoUmbuchungNur(): void
    {
        if (!$this->pruefeZugriff()) {
            return;
        }

        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }

        if (!$this->authService->hatRecht('STUNDENKONTO_VERWALTEN')) {
            $_SESSION['mitarbeiter_admin_flash_error'] = 'Kein Zugriff: Stundenkonto verwalten.';
            header('Location: ?seite=mitarbeiter_admin');
            exit;
        }

        $mid = isset($_POST['id']) ? (int)$_POST['id'] : 0;
        if ($mid <= 0) {
            $_SESSION['mitarbeiter_admin_flash_error'] = 'Ungültiger Mitarbeiter (ID fehlt).';
            header('Location: ?seite=mitarbeiter_admin');
            exit;
        }

        $zielDatum = trim((string)($_POST['stundenkonto_umbuchung_ziel_datum'] ?? ''));
        $quellRaw = trim((string)($_POST['stundenkonto_umbuchung_quell_daten'] ?? ''));
        $stundenRaw = trim((string)($_POST['stundenkonto_umbuchung_stunden'] ?? ''));
        $quellStundenPost = $_POST['stundenkonto_umbuchung_quell_stunden'] ?? [];
        $begruendung = trim((string)($_POST['stundenkonto_umbuchung_begruendung'] ?? ''));

        $abbrechen = function (string $meldung) use ($mid): void {
            $_SESSION['mitarbeiter_admin_flash_error'] = $meldung;
            header('Location: ' . $this->stundenkontoRuecksprungUrl($mid));
            exit;
        };

        if ($zielDatum === '') {
            $zielTag = isset($_POST['stundenkonto_umbuchung_ziel_tag']) ? (int)$_POST['stundenkonto_umbuchung_ziel_tag'] : 0;
            $zielMonat = isset($_POST['stundenkonto_umbuchung_ziel_monat']) ? (int)$_POST['stundenkonto_umbuchung_ziel_monat'] : 0;
            $zielJahr = isset($_POST['stundenkonto_umbuchung_ziel_jahr']) ? (int)$_POST['stundenkonto_umbuchung_ziel_jahr'] : 0;

            if ($zielTag <= 0 || $zielMonat <= 0 || $zielJahr <= 0 || !checkdate($zielMonat, $zielTag, $zielJahr)) {
                $abbrechen('Zieldatum ist ungültig.');
            }

            $zielDatum = sprintf('%04d-%02d-%02d', $zielJahr, $zielMonat, $zielTag);
        }

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $zielDatum)) {
            $abbrechen('Zieldatum ist ungültig.');
        }

        try {
            $dtZiel = new \DateTimeImmutable($zielDatum);
        } catch (\Throwable) {
            $abbrechen('Zieldatum ist ungültig.');
        }
        $zielDatum = $dtZiel->format('Y-m-d');

        $quellDeltas = [];
        $gesamtMinuten = 0;

        if (is_array($quellStundenPost)) {
            foreach ($quellStundenPost as $datumRaw => $stundenWertRaw) {
                if (is_array($stundenWertRaw)) {
                    continue;
                }

                $datum = trim((string)$datumRaw);
                $stundenWert = trim((string)$stundenWertRaw);
                if ($stundenWert === '') {
                    continue;
                }
                if ($datum === '') {
                    continue;
                }
                if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $datum)) {
                    $abbrechen('Quelltag ist ungültig: ' . $datum);
                }
                try {
                    $dtQuelle = new \DateTimeImmutable($datum);
                    $datumNorm = $dtQuelle->format('Y-m-d');
                } catch (\Throwable) {
                    $abbrechen('Quelltag ist ungültig: ' . $datum);
                }

                $stundenNorm = str_replace(',', '.', $stundenWert);
                if (!is_numeric($stundenNorm)) {
                    $abbrechen('Abzugsstunden müssen eine Zahl sein: ' . $datumNorm);
                }

                $abzugMinuten = (int)round(((float)$stundenNorm) * 60);
                if ($abzugMinuten < 0) {
                    $abbrechen('Abzugsstunden dürfen nicht negativ sein: ' . $datumNorm);
                }
                if ($abzugMinuten === 0) {
                    continue;
                }
                if ($datumNorm === $zielDatum) {
                    $abbrechen('Quelltag darf nicht gleichzeitig Zieltag sein: ' . $datumNorm);
                }

                $quellDeltas[$datumNorm] = (int)($quellDeltas[$datumNorm] ?? 0) - $abzugMinuten;
                $gesamtMinuten += $abzugMinuten;
            }
        }

        $quellDaten = array_keys($quellDeltas);
        sort($quellDaten);

        if (count($quellDaten) === 0) {
            if ($quellRaw === '') {
                $abbrechen('Bitte mindestens einen Quelltag mit Abzugsstunden angeben.');
            }

            $teile = preg_split('/[\s,;]+/', $quellRaw);
            $quellDatumMap = [];
            if (is_array($teile)) {
                foreach ($teile as $teil) {
                    $datum = trim((string)$teil);
                    if ($datum === '') {
                        continue;
                    }
                    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $datum)) {
                        $abbrechen('Quelltag ist ungültig: ' . $datum);
                    }
                    try {
                        $dtQuelle = new \DateTimeImmutable($datum);
                        $datumNorm = $dtQuelle->format('Y-m-d');
                    } catch (\Throwable) {
                        $abbrechen('Quelltag ist ungültig: ' . $datum);
                    }
                    $quellDatumMap[$datumNorm] = true;
                }
            }

            unset($quellDatumMap[$zielDatum]);
            $quellDaten = array_keys($quellDatumMap);
            sort($quellDaten);

            if (count($quellDaten) === 0) {
                $abbrechen('Bitte Quelltage angeben, die nicht dem Zieltag entsprechen.');
            }

            if ($stundenRaw === '') {
                $abbrechen('Gesamtstunden sind Pflicht.');
            }

            $stundenNorm = str_replace(',', '.', $stundenRaw);
            if (!is_numeric($stundenNorm)) {
                $abbrechen('Gesamtstunden müssen eine Zahl sein.');
            }

            $gesamtMinuten = (int)round(((float)$stundenNorm) * 60);
            if ($gesamtMinuten <= 0) {
                $abbrechen('Gesamtstunden müssen größer als 0 sein.');
            }

            $anzahlQuellen = count($quellDaten);
            $basis = intdiv($gesamtMinuten, $anzahlQuellen);
            $rest = $gesamtMinuten - ($basis * $anzahlQuellen);
            foreach ($quellDaten as $idx => $datum) {
                $abzug = $basis + ($idx < $rest ? 1 : 0);
                $quellDeltas[$datum] = -1 * $abzug;
            }
        }

        if (count($quellDaten) > 100) {
            $abbrechen('Zu viele Quelltage. Bitte die Umbuchung splitten.');
        }

        if ($gesamtMinuten <= 0) {
            $abbrechen('Bitte mindestens einen Quelltag mit Abzugsstunden angeben.');
        }

        if ($begruendung === '') {
            $abbrechen('Begründung ist Pflicht.');
        }

        $erstelltVon = $this->authService->holeAngemeldeteMitarbeiterId();
        if ($erstelltVon === null || $erstelltVon <= 0) {
            $_SESSION['mitarbeiter_admin_flash_error'] = 'Nicht angemeldet.';
            header('Location: ?seite=login');
            exit;
        }

        $stealth = isset($_POST['stundenkonto_stealth']) && (string)$_POST['stundenkonto_stealth'] === '1';

        $alleDaten = array_merge($quellDaten, [$zielDatum]);
        sort($alleDaten);
        $vonDatum = (string)reset($alleDaten);
        $bisDatum = (string)end($alleDaten);

        $quellText = implode(', ', $quellDaten);
        $batchBegruendung = $this->kuerzeStundenkontoText('[Umbuchung] auf ' . $zielDatum . ': ' . $begruendung);
        $quelleBegruendung = $this->kuerzeStundenkontoText('Umbuchung Quelle -> ' . $zielDatum . ': ' . $begruendung);
        $zielBegruendung = $this->kuerzeStundenkontoText('Umbuchung Ziel aus ' . $quellText . ': ' . $begruendung);

        try {
            $db = Database::getInstanz();
            $pdo = $db->getVerbindung();
            $pdo->beginTransaction();

            $db->ausfuehren(
                'INSERT INTO stundenkonto_batch (mitarbeiter_id, modus, von_datum, bis_datum, gesamt_minuten, minuten_pro_tag, nur_arbeitstage, begruendung, erstellt_von_mitarbeiter_id, stealth)
                 VALUES (:mid, :modus, :von, :bis, :gesamt, :mpt, :nur, :begr, :vonmid, :stealth)',
                [
                    'mid'     => $mid,
                    'modus'   => 'gesamt_gleichmaessig',
                    'von'     => $vonDatum,
                    'bis'     => $bisDatum,
                    'gesamt'  => $gesamtMinuten,
                    'mpt'     => null,
                    'nur'     => 0,
                    'begr'    => $batchBegruendung,
                    'vonmid'  => $erstelltVon,
                    'stealth' => $stealth ? 1 : 0,
                ]
            );

            $batchId = (int)$db->letzteInsertId();

            $stmt = $pdo->prepare(
                'INSERT INTO stundenkonto_korrektur (mitarbeiter_id, wirksam_datum, delta_minuten, typ, batch_id, begruendung, erstellt_von_mitarbeiter_id, stealth)
                 VALUES (:mid, :datum, :delta, \'verteilung\', :bid, :begr, :von, :stealth)'
            );

            foreach ($quellDeltas as $datum => $deltaMinuten) {
                $stmt->execute([
                    ':mid'     => $mid,
                    ':datum'   => $datum,
                    ':delta'   => (int)$deltaMinuten,
                    ':bid'     => $batchId,
                    ':begr'    => $quelleBegruendung,
                    ':von'     => $erstelltVon,
                    ':stealth' => $stealth ? 1 : 0,
                ]);
            }

            $stmt->execute([
                ':mid'     => $mid,
                ':datum'   => $zielDatum,
                ':delta'   => $gesamtMinuten,
                ':bid'     => $batchId,
                ':begr'    => $zielBegruendung,
                ':von'     => $erstelltVon,
                ':stealth' => $stealth ? 1 : 0,
            ]);

            $pdo->commit();

            $h = intdiv($gesamtMinuten, 60);
            $m = $gesamtMinuten % 60;
            $sumTxt = sprintf('+%d:%02d', $h, $m);

            Logger::info('Stundenkonto-Sammelumbuchung gebucht', [
                'batch_id'        => $batchId,
                'mitarbeiter_id'  => $mid,
                'quell_daten'     => $quellDaten,
                'ziel_datum'      => $zielDatum,
                'gesamt_minuten'  => $gesamtMinuten,
                'summe_text'      => $sumTxt,
                'begruendung'     => $begruendung,
                'erstellt_von'    => $erstelltVon,
                'stealth'         => $stealth ? 1 : 0,
            ], $mid, null, 'stundenkonto');

            $_SESSION['mitarbeiter_admin_flash_success'] = 'Sammelumbuchung gespeichert (Batch #' . $batchId . '): ' . $sumTxt . ' auf ' . $zielDatum . ' verschoben.';
            header('Location: ' . $this->stundenkontoRuecksprungUrl($mid));
            exit;
        } catch (\Throwable $e) {
            try {
                $db = Database::getInstanz();
                $pdo = $db->getVerbindung();
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
            } catch (\Throwable) {
                // ignore
            }

            Logger::error('Fehler beim Speichern der Stundenkonto-Sammelumbuchung', [
                'mitarbeiter_id' => $mid,
                'quell_daten'    => $quellDaten ?? [],
                'ziel_datum'     => $zielDatum,
                'gesamt_minuten' => $gesamtMinuten ?? 0,
                'begruendung'    => $begruendung,
                'exception'      => $e->getMessage(),
            ], $mid, null, 'stundenkonto');

            $_SESSION['mitarbeiter_admin_flash_error'] = 'Sammelumbuchung konnte nicht gespeichert werden. Bitte Admin informieren.';
            header('Location: ' . $this->stundenkontoRuecksprungUrl($mid));
            exit;
        }
    }

    private function kuerzeStundenkontoText(string $text, int $maxLaenge = 255): string
    {
        if ($maxLaenge <= 0) {
            return '';
        }

        if (function_exists('mb_strlen') && function_exists('mb_substr')) {
            return mb_strlen($text, 'UTF-8') > $maxLaenge
                ? mb_substr($text, 0, $maxLaenge, 'UTF-8')
                : $text;
        }

        return strlen($text) > $maxLaenge ? substr($text, 0, $maxLaenge) : $text;
    }

}
