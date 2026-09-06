<?php
declare(strict_types=1);

/**
 * FeiertagController
 *
 * Backend-Controller für das Verwalten und Anzeigen von Feiertagen.
 *
 * Erste Ausbaustufe:
 * - Liste aller Feiertage eines Jahres
 * - Automatische Generierung der bundeseinheitlichen Feiertage für das gewählte Jahr, falls noch nicht vorhanden
 */
class FeiertagController
{
    /** Bereichsname für `Csrf` – siehe `core/Csrf.php`. */
    private const CSRF_BEREICH = 'feiertag_admin';

    private AuthService $authService;
    private FeiertagService $feiertagService;
    private FeiertagModel $feiertagModel;

    public function __construct()
    {
        $this->authService     = AuthService::getInstanz();
        $this->feiertagService = FeiertagService::getInstanz();
        $this->feiertagModel   = new FeiertagModel();
    }

    /**
     * Prüft, ob der aktuell angemeldete Benutzer die Feiertagsverwaltung nutzen darf.
     *
     * Primär (neues System): Recht `FEIERTAGE_VERWALTEN`.
     * Legacy-Fallback: Rollen "Chef" oder "Personalbüro".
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
            if ($this->authService->hatRecht('FEIERTAGE_VERWALTEN')) {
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

        Meldung::zeigeKeinRecht('die Feiertagsverwaltung zu nutzen', 'FEIERTAGE_VERWALTEN');

        return false;
    }

    /**
     * Übersicht aller Feiertage eines Jahres.
     *
     * - Standardmäßig wird das aktuelle Jahr angezeigt.
     * - Beim ersten Aufruf eines Jahres werden die gesetzlichen Feiertage automatisch erzeugt.
     */
    public function index(): void
    {
        if (!$this->pruefeZugriff()) {
            return;
        }

        $aktuellesJahr = (int)date('Y');
        $jahr          = isset($_GET['jahr']) ? (int)$_GET['jahr'] : $aktuellesJahr;
        if ($jahr < 1970 || $jahr > 2100) {
            $jahr = $aktuellesJahr;
        }

        // Sicherstellen, dass es für dieses Jahr Einträge gibt
        $this->feiertagService->generiereFeiertageFuerJahrWennNoetig($jahr);

        // Feiertage aus der Datenbank laden
        $feiertage     = [];
        $fehlermeldung = null;
        // Nur ein Lesefehler erklärt die leere Liste; ohne diesen Merker sagt
        // die Maske „für dieses Jahr keine gefunden" und meint „nicht gelesen".
        $ladefehler    = false;
        try {
            $feiertage = $this->feiertagModel->holeFuerJahr($jahr, null);
        } catch (\Throwable $e) {
            $fehlermeldung = 'Die Feiertage konnten nicht geladen werden.';
            $ladefehler    = true;
            Logger::error('Fehler beim Laden der Feiertage', [
                'jahr'      => $jahr,
                'exception' => $e->getMessage(),
            ], null, null, 'feiertag');
        }

        require __DIR__ . '/../views/feiertag/liste.php';
    }


    /**
     * Feiertag bearbeiten-Formular.
     */
    public function bearbeiten(): void
    {
        if (!$this->pruefeZugriff()) {
            return;
        }

        $id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
        if ($id <= 0) {
            Meldung::zeige(
                ueberschrift: 'Feiertag nicht gefunden',
                text: 'Der Aufruf enthielt keine gültige Feiertags-Nummer.',
                status: 404,
                zurueck: ['?seite=feiertag_admin' => 'Zur Feiertagsliste']
            );
            return;
        }

        $feiertag = null;

        try {
            $feiertag = $this->feiertagModel->holeNachId($id);
        } catch (\Throwable $e) {
            Logger::error('Fehler beim Laden eines Feiertags', [
                'id'        => $id,
                'exception' => $e->getMessage(),
            ], null, null, 'feiertag');
        }

        if ($feiertag === null) {
            Meldung::zeige(
                ueberschrift: 'Feiertag nicht gefunden',
                text: 'Zu dieser Nummer gibt es keinen Feiertag – möglicherweise wurde er inzwischen gelöscht.',
                status: 404,
                zurueck: ['?seite=feiertag_admin' => 'Zur Feiertagsliste']
            );
            return;
        }

        $datum = (string)($feiertag['datum'] ?? '');
        $jahr  = (int)substr($datum, 0, 4);

        $csrfBereich = self::CSRF_BEREICH;
        require __DIR__ . '/../views/feiertag/formular.php';
    }

    /**
     * Speichert Änderungen an einem Feiertag (z. B. Betriebsfrei-/Gesetzlich-Flags).
     */
    public function speichern(): void
    {
        if (!$this->pruefeZugriff()) {
            return;
        }

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            Meldung::zeige(
                ueberschrift: 'Ungültiger Aufruf',
                text: 'Diese Seite speichert nur abgeschickte Formulare. Ein direkter Aufruf über die Adresszeile führt hierher.',
                status: 405,
                zurueck: ['?seite=feiertag_admin' => 'Zur Feiertagsliste']
            );
            return;
        }

        if (!Csrf::istGueltig(self::CSRF_BEREICH)) {
            Meldung::zeige(
                ueberschrift: 'Sitzung abgelaufen',
                text: 'Das Formular war zu lange offen. Bitte die Seite neu laden und noch einmal speichern – die Eingaben von eben sind dabei verloren.',
                status: 400,
                zurueck: ['?seite=feiertag_admin' => 'Zur Feiertagsliste']
            );
            return;
        }

        $id         = isset($_POST['id']) ? (int)$_POST['id'] : 0;
        $jahr       = isset($_POST['jahr']) ? (int)$_POST['jahr'] : (int)date('Y');
        $name       = isset($_POST['name']) ? (string)$_POST['name'] : '';
        $bundesland = isset($_POST['bundesland']) ? (string)$_POST['bundesland'] : null;

        $istGesetzlich   = isset($_POST['ist_gesetzlich']) && $_POST['ist_gesetzlich'] === '1';
        $istBetriebsfrei = isset($_POST['ist_betriebsfrei']) && $_POST['ist_betriebsfrei'] === '1';

        if ($id <= 0 || trim($name) === '') {
            Meldung::zeige(
                ueberschrift: 'Angaben unvollständig',
                text: 'Es fehlt die Feiertags-Nummer oder der Name. Beides ist zum Speichern nötig.',
                status: 400,
                zurueck: ['?seite=feiertag_admin' => 'Zur Feiertagsliste']
            );
            return;
        }

        try {
            $this->feiertagModel->aktualisiereFeiertag(
                $id,
                $name,
                $bundesland,
                $istGesetzlich,
                $istBetriebsfrei
            );
        } catch (\Throwable $e) {
            Logger::error('Fehler beim Speichern eines Feiertags', [
                'id'        => $id,
                'exception' => $e->getMessage(),
            ], null, null, 'feiertag');
            Meldung::zeige(
                ueberschrift: 'Speichern fehlgeschlagen',
                text: 'Der Feiertag konnte nicht gespeichert werden. Die Einzelheiten stehen im System-Log.',
                status: 500,
                zurueck: [
                    '?seite=feiertag_admin' => 'Zur Feiertagsliste',
                    '?seite=audit_logs' => 'Zum System-Log',
                ]
            );
            return;
        }

        // Zurück zur Jahresübersicht
        header('Location: ?seite=feiertag_admin&jahr=' . $jahr);
        exit;
    }
}

