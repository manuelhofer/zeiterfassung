<?php
declare(strict_types=1);
/**
 * Basis-Layout: Header
 *
 * Wird von allen Backend-Views eingebunden.
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$aktuellerBenutzerName        = 'Gast';
$aktuellerBenutzerRollenText  = '';
$angemeldeterMitarbeiterId = 0;
$hatMitarbeiterAdminRecht     = false;
$hatAbteilungsAdminRecht      = false;
$hatMaschineAdminRecht        = false;
$hatAuftragAdminRecht         = false;
$hatRollenAdminRecht          = false;
$hatFeiertagAdminRecht        = false;
$hatRundungsregelAdminRecht   = false;
$hatBetriebsferienAdminRecht  = false;
$hatQueueAdminRecht           = false;
$hatTerminalAdminRecht         = false;
$hatPortalAdminRecht           = false;
$hatWartungRecht = false;
$hatKonfigurationAdminRecht   = false;
$hatAuditLogAdminRecht        = false;
$hatKrankzeitraumAdminRecht   = false;
$hatKurzarbeitAdminRecht     = false;
$hatUrlaubKontingentAdminRecht = false;
$hatUrlaubGenehmigungRecht  = false;

$auth = AuthService::getInstanz();
if ($auth->istAngemeldet()) {
    $angemeldeterMitarbeiter = $auth->holeAngemeldetenMitarbeiter();
    if ($angemeldeterMitarbeiter !== null) {
        $angemeldeterMitarbeiterId = (int)($angemeldeterMitarbeiter['id'] ?? 0);
        $vorname  = trim((string)($angemeldeterMitarbeiter['vorname'] ?? ''));
        $nachname = trim((string)($angemeldeterMitarbeiter['nachname'] ?? ''));
        $tmp      = trim($vorname . ' ' . $nachname);
        if ($tmp !== '') {
            $aktuellerBenutzerName = $tmp;
        }
    }

    // Rollen-Text für die Anzeige im Header vorbereiten
    $rollenNamen = [];
    $rollenNamen = $auth->holeAngemeldeteRollenNamen();

    if (is_array($rollenNamen) && count($rollenNamen) > 0) {
        $aktuellerBenutzerRollenText = ' (Rollen: ' . implode(', ', $rollenNamen) . ')';
    }

    // Admin-Rechte für Menüpunkte bestimmen (Rechte-basiert, mit Legacy-Fallback auf Rollen)
    $hatLegacyAdminRolle = $auth->istLegacyAdmin();

    $hatMitarbeiterAdminRecht      = $auth->hatRecht('MITARBEITER_VERWALTEN') || $hatLegacyAdminRolle;
    $hatAbteilungsAdminRecht       = $auth->hatRecht('ABTEILUNG_VERWALTEN') || $hatLegacyAdminRolle;
    $hatMaschineAdminRecht         = $auth->hatRecht('MASCHINEN_VERWALTEN') || $hatLegacyAdminRolle;
    $hatAuftragAdminRecht          = $auth->hatRecht('AUFTRAEGE_VERWALTEN') || $hatLegacyAdminRolle;
    $hatRollenAdminRecht           = $auth->hatRecht('ROLLEN_RECHTE_VERWALTEN') || $hatLegacyAdminRolle;
    $hatFeiertagAdminRecht         = $auth->hatRecht('FEIERTAGE_VERWALTEN') || $hatLegacyAdminRolle;
    $hatBetriebsferienAdminRecht   = $auth->hatRecht('BETRIEBSFERIEN_VERWALTEN') || $hatLegacyAdminRolle;
    $hatQueueAdminRecht            = $auth->hatRecht('QUEUE_VERWALTEN') || $hatLegacyAdminRolle;
    $hatTerminalAdminRecht         = $auth->hatRecht('TERMINAL_VERWALTEN') || $hatLegacyAdminRolle;
    // Kein Rueckfall auf die Legacy-Rolle: Das Recht ist neu, es gibt
    // keine Installation, die es noch nicht kennt - und wer Personendaten
    // aus dem Haus laesst, soll ausdruecklich dafuer berechtigt sein.
    $hatPortalAdminRecht           = $auth->hatRecht('PORTAL_VERWALTEN');
    $hatWartungRecht = $auth->hatRecht('BACKUP_VERWALTEN') || $auth->hatRecht('UPDATE_VERWALTEN');
    $hatAuditLogAdminRecht         = $auth->hatRecht('KONFIGURATION_VERWALTEN') || $auth->hatRecht('ROLLEN_RECHTE_VERWALTEN') || $hatLegacyAdminRolle;

    // Diese Rechte-Codes sind (noch) nicht überall geseedet – Legacy-Fallback bleibt aktiv.
    $hatRundungsregelAdminRecht    = $auth->hatRecht('ZEIT_RUNDUNGSREGELN_VERWALTEN') || $hatLegacyAdminRolle;
    $hatKonfigurationAdminRecht    = $auth->hatRecht('KONFIGURATION_VERWALTEN') || $hatLegacyAdminRolle;
    $hatUrlaubKontingentAdminRecht = $auth->hatRecht('URLAUB_KONTINGENT_VERWALTEN') || $hatLegacyAdminRolle;
    $hatKrankzeitraumAdminRecht   = $auth->hatRecht('KRANKZEITRAUM_VERWALTEN') || $hatKonfigurationAdminRecht || $hatLegacyAdminRolle;
    // Gleicher Zugang wie in KurzarbeitAdminController::pruefeZugriff().
    $hatKurzarbeitAdminRecht     = $auth->hatRecht('KURZARBEIT_VERWALTEN') || $hatKonfigurationAdminRecht;
}

    // Recht: Urlaub genehmigen. Der Menüpunkt erscheint auch dann, wenn die
    // Zuständigkeit nur für einen begrenzten Kreis gilt - wer für niemanden
    // zuständig ist, sieht ihn nicht.
 $hatUrlaubGenehmigungRecht = (
     $auth->hatRecht('URLAUB_GENEHMIGEN_ALLE')
     || $auth->hatRecht('URLAUB_GENEHMIGEN_SELF')
 );

 if (!$hatUrlaubGenehmigungRecht && $angemeldeterMitarbeiterId > 0) {
     try {
         $genehmigungsdienst = UrlaubGenehmigungService::getInstanz();

         // Beides muss zutreffen, wie bisher: das Recht **und** eine
         // Zuständigkeit. Neu ist nur, dass beides auch über eine
         // abteilungsbezogene Rolle kommen kann
         // (`docs/spezifikation_abteilungsrechte.md`).
         $darfBereichGenehmigen = $auth->hatRecht('URLAUB_GENEHMIGEN')
             || $genehmigungsdienst->hatGenehmigungsrechtUeberAbteilung($angemeldeterMitarbeiterId);

         $hatUrlaubGenehmigungRecht = $darfBereichGenehmigen
             && $genehmigungsdienst->istGenehmigerFuerIrgendwen($angemeldeterMitarbeiterId);
     } catch (\Throwable $e) {
         // Ignorieren – ein fehlender Menüpunkt ist besser als eine
         // Navigation, die wegen der Datenbank gar nicht erscheint.
     }
 }

$seite = isset($_GET['seite']) ? (string)$_GET['seite'] : 'start';
$tab = isset($_GET['tab']) ? (string)$_GET['tab'] : '';

$navUrlaubAktiv = in_array($seite, [
    'urlaub_meine',
    'urlaub_genehmigung',
    'urlaub_verwaltung',
    'urlaub_kontingent_admin',
    'urlaub_kontingent_admin_bearbeiten',
    'betriebsferien_admin',
    'betriebsferien_admin_bearbeiten',
], true);

$navUebersichtenAktiv = in_array($seite, [
    'report_monat',
    'report_monat_pdf',
    'report_monat_export_all',
    'urlaub_jahresuebersicht',
    'urlaubsplanung',
], true);

$navMitarbeiterAktiv = in_array($seite, [
    'mitarbeiter_admin',
    'mitarbeiter_admin_bearbeiten',
    'mitarbeiter_stundenkonto',
], true);

$navRechteAktiv = in_array($seite, [
    'mitarbeiter_rechte',
    'rollen_admin',
    'rollen_admin_bearbeiten',
    'abteilung_admin',
    'abteilung_admin_bearbeiten',
], true);

$navVerwaltungAktiv = in_array($seite, [
    'maschine_admin',
    'maschine_admin_bearbeiten',
    'feiertag_admin',
    'feiertag_admin_bearbeiten',
    'zeit_rundungsregel_admin',
    'kurzarbeit_admin',
    'kurzarbeit_admin_bearbeiten',
    'konfiguration_admin',
    'konfiguration_admin_bearbeiten',
    'queue_admin',
    'terminal_admin',
    'terminal_admin_bearbeiten',
    'portal_admin',
    'wartung',
    'audit_logs',
], true);

$hatRechteMenue = $hatMitarbeiterAdminRecht || $hatRollenAdminRecht || $hatAbteilungsAdminRecht;
$hatVerwaltungMenue = $hatMaschineAdminRecht
    || $hatFeiertagAdminRecht
    || $hatRundungsregelAdminRecht
    || $hatKonfigurationAdminRecht
    || $hatKrankzeitraumAdminRecht
    || $hatKurzarbeitAdminRecht
    || $hatQueueAdminRecht
    || $hatTerminalAdminRecht
    || $hatWartungRecht
    || $hatPortalAdminRecht
    || $hatAuditLogAdminRecht;

$navVerwaltungStartUrl = '?seite=dashboard';
if ($hatKonfigurationAdminRecht) {
    $navVerwaltungStartUrl = '?seite=konfiguration_admin';
} elseif ($hatMaschineAdminRecht) {
    $navVerwaltungStartUrl = '?seite=maschine_admin';
} elseif ($hatFeiertagAdminRecht) {
    $navVerwaltungStartUrl = '?seite=feiertag_admin';
} elseif ($hatRundungsregelAdminRecht) {
    $navVerwaltungStartUrl = '?seite=zeit_rundungsregel_admin';
} elseif ($hatKrankzeitraumAdminRecht) {
    $navVerwaltungStartUrl = '?seite=konfiguration_admin&tab=krankzeitraum';
} elseif ($hatKurzarbeitAdminRecht) {
    $navVerwaltungStartUrl = '?seite=kurzarbeit_admin';
} elseif ($hatQueueAdminRecht) {
    $navVerwaltungStartUrl = '?seite=queue_admin';
} elseif ($hatTerminalAdminRecht) {
    $navVerwaltungStartUrl = '?seite=terminal_admin';
} elseif ($hatWartungRecht) {
    $navVerwaltungStartUrl = '?seite=wartung';
} elseif ($hatPortalAdminRecht) {
    $navVerwaltungStartUrl = '?seite=portal_admin';
} elseif ($hatAuditLogAdminRecht) {
    $navVerwaltungStartUrl = '?seite=audit_logs';
}
?>

<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="utf-8">
    <?php
        /**
         * Seitentitel: `$seitenTitel` setzt die Maske **vor** dem `require`
         * dieser Datei, genau wie im Terminal (`views/terminal/_layout_top.php`).
         *
         * Vorher stand hier fuer alle Masken derselbe Text. Wer sich zwei
         * Ansichten als Lesezeichen ablegt oder zwei Tabs offen hat, sah
         * zweimal "Zeiterfassung" und musste raten.
         *
         * Bewusst keine Liste "Route -> Titel" an dieser Stelle: Das waere eine
         * zweite Fassung des `switch` in `public/index.php`, von Hand gepflegt
         * und beim naechsten neuen Bereich vergessen. Wer keinen Titel setzt,
         * bekommt weiterhin den alten.
         */
        $seitenTitelRoh = isset($seitenTitel) ? trim((string)$seitenTitel) : '';
        $seitenTitelVoll = $seitenTitelRoh !== ''
            ? $seitenTitelRoh . ' – Zeiterfassung'
            : 'Zeiterfassung';
    ?>
    <title><?php echo htmlspecialchars($seitenTitelVoll, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?></title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <style>
        body {
            font-family: system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
            margin: 0;
            padding: 0;
            background-color: #f4f4f4;
        }
        header {
            background-color: #263238;
            color: #ffffff;
            padding: 0.75rem 1.25rem;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }
        header h1 {
            margin: 0;
            font-size: 1.1rem;
        }
        header .user-info {
            font-size: 0.9rem;
        }
        nav {
            background-color: #37474f;
            color: #ffffff;
            padding: 0.25rem 1.25rem;
        }
        nav a {
            color: #ffffff;
            text-decoration: none;
            margin-right: 1rem;
            font-size: 0.9rem;
        }
        nav a.active {
            font-weight: bold;
            text-decoration: underline;
        }
        .nav-menu {
            position: relative;
            display: inline-block;
            margin-right: 1rem;
        }
        .nav-menu > a {
            margin-right: 0;
        }
        .nav-menu.active > a {
            font-weight: bold;
            text-decoration: underline;
        }
        .nav-menu-items {
            display: none;
            position: absolute;
            left: 0;
            top: 100%;
            min-width: 14rem;
            background-color: #455a64;
            box-shadow: 0 6px 14px rgba(0, 0, 0, 0.25);
            z-index: 20;
        }
        .nav-menu:hover .nav-menu-items,
        .nav-menu:focus-within .nav-menu-items {
            display: block;
        }
        .nav-menu-items a {
            display: block;
            margin: 0;
            padding: 0.45rem 0.75rem;
            white-space: nowrap;
        }
        .nav-menu-items a:hover,
        .nav-menu-items a:focus {
            background-color: #546e7a;
        }
        main {
            padding: 1.5rem 1.25rem 2rem 1.25rem;
        }
        table {
            border-collapse: collapse;
            width: 100%;
            max-width: 100%;
            background-color: #ffffff;
        }
        table th, table td {
            padding: 0.4rem 0.5rem;
            border: 1px solid #ddd;
        }
        table th {
            background-color: #eceff1;
            text-align: left;
        }
        section {
            margin-bottom: 1.5rem;
        }

        .genehmiger-zeile {
            display: flex;
            flex-wrap: wrap;
            gap: 0.75rem;
            align-items: flex-end;
            margin-bottom: 0.5rem;
        }

        .genehmiger-zeile-haupt {
            border-left: 4px solid #1976d2;
            padding-left: 0.5rem;
            background-color: #e3f2fd;
        }

        .genehmiger-zeile small {
            display: block;
            color: #555555;
        }

        :root {
            --backend-bg: #f4f6f7;
            --backend-surface: #ffffff;
            --backend-line: #d9e0e4;
            --backend-line-soft: #edf1f3;
            --backend-text: #172126;
            --backend-muted: #5d6b73;
            --backend-primary: #255f85;
            --backend-primary-dark: #1d4f70;
            --backend-danger: #a82222;
            --backend-danger-bg: #fff1f1;
            --backend-success: #1f6f43;
            --backend-success-bg: #eef9f1;
            --backend-info-bg: #f3f8fb;
        }

        body {
            background-color: var(--backend-bg);
            color: var(--backend-text);
            font-size: 15px;
            line-height: 1.4;
        }

        main {
            padding: 1.35rem 1.35rem 2rem 1.35rem;
        }

        h2 {
            margin: 0 0 0.85rem 0;
            font-size: 1.35rem;
        }

        h3 {
            margin: 1rem 0 0.6rem 0;
            font-size: 1.08rem;
        }

        h4 {
            margin: 1.15rem 0 0.55rem 0;
            font-size: 1rem;
        }

        p {
            margin: 0.55rem 0;
        }

        section {
            margin-bottom: 1.35rem;
        }

        a {
            color: #1f5f85;
        }

        a:hover,
        a:focus {
            color: #143f59;
        }

        label {
            font-weight: 600;
        }

        input,
        select,
        textarea,
        button {
            font: inherit;
        }

        input[type="text"],
        input[type="search"],
        input[type="email"],
        input[type="password"],
        input[type="number"],
        input[type="date"],
        input[type="time"],
        select,
        textarea {
            border: 1px solid #b9c5cb;
            border-radius: 4px;
            padding: 0.34rem 0.45rem;
            background: #ffffff;
            color: var(--backend-text);
            box-sizing: border-box;
        }

        input[type="checkbox"],
        input[type="radio"] {
            transform: translateY(1px);
        }

        textarea {
            max-width: 100%;
        }

        /* `box-sizing` muss hier stehen, sonst sind Knopf und Knopf-Link nicht
           gleich hoch: Einem <button> gibt der Browser von sich aus border-box,
           einem <a> nicht. Bei content-box zählt `min-height` nur den Inhalt,
           Innenabstand und Rahmen kommen obendrauf – ein „Details"-Link war so
           14 Pixel höher als der „Inaktiv setzen"-Knopf direkt daneben. */
        button,
        .button-link {
            box-sizing: border-box;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 0.35rem;
            border: 1px solid #1f5f85;
            border-radius: 4px;
            background: var(--backend-primary);
            color: #ffffff;
            padding: 0.38rem 0.68rem;
            cursor: pointer;
            text-decoration: none;
            line-height: 1.2;
            min-height: 2rem;
        }

        button:hover,
        button:focus,
        .button-link:hover,
        .button-link:focus {
            background: var(--backend-primary-dark);
            color: #ffffff;
            text-decoration: none;
        }

        button[name="aktion"][value="ablehnen"],
        button.danger,
        .button-link.danger {
            border-color: #8e1d1d;
            background: var(--backend-danger);
        }

        button[name="aktion"][value="ablehnen"]:hover,
        button[name="aktion"][value="ablehnen"]:focus,
        button.danger:hover,
        button.danger:focus,
        .button-link.danger:hover,
        .button-link.danger:focus {
            background: #821818;
        }

        /* Zurückhaltende Variante: gleiche Form, weniger Gewicht. Für alles,
           was in einer Tabellenzeile oder einer Blaetterleiste mehrfach
           vorkommt - eine Reihe kräftig blauer Knöpfe wäre nur noch Farbe. */
        button.quiet,
        .button-link.quiet {
            border-color: var(--backend-line);
            background: #ffffff;
            color: var(--backend-primary);
        }

        button.quiet:hover,
        button.quiet:focus,
        .button-link.quiet:hover,
        .button-link.quiet:focus {
            border-color: #9eb8c6;
            background: #f2f7fa;
            color: var(--backend-primary-dark);
        }

        /* Ausgegraut statt versteckt: Ein Pfeil, der am Rand verschwindet,
           lässt die Leiste springen. */
        button:disabled,
        .button-link.disabled {
            border-color: var(--backend-line-soft);
            background: #f2f4f5;
            color: #9aa5ab;
            cursor: default;
            pointer-events: none;
        }

        table {
            border: 1px solid var(--backend-line);
            font-size: 0.93rem;
        }

        table th,
        table td {
            border: 1px solid var(--backend-line);
            padding: 0.42rem 0.5rem;
            vertical-align: top;
        }

        table th {
            background-color: #e8eef1;
            color: #111b20;
            font-weight: 700;
        }

        tbody tr:nth-child(even) td {
            background-color: #fbfcfd;
        }

        tbody tr:hover td {
            background-color: #f2f7fa;
        }

        fieldset {
            border: 1px solid var(--backend-line);
            border-radius: 6px;
            padding: 0.95rem 1rem 1rem 1rem;
            margin: 0 0 0.85rem 0;
            background: #fbfcfd;
        }

        legend {
            font-weight: 700;
            padding: 0 0.35rem;
        }

        .page-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 1rem;
            flex-wrap: wrap;
            margin-bottom: 1rem;
        }

        .page-header h2 {
            margin-bottom: 0.25rem;
        }

        .page-header p {
            color: var(--backend-muted);
            margin: 0;
        }

        .toolbar {
            display: flex;
            flex-wrap: wrap;
            align-items: flex-end;
            gap: 0.65rem;
            margin: 0.65rem 0 1rem 0;
        }

        .toolbar label {
            display: inline-flex;
            flex-direction: column;
            gap: 0.22rem;
        }

        .form-row {
            display: flex;
            flex-wrap: wrap;
            align-items: flex-end;
            gap: 0.7rem;
            margin: 0.5rem 0;
        }

        .form-row label {
            display: inline-flex;
            flex-direction: column;
            gap: 0.22rem;
        }

        .form-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 0.55rem;
            align-items: center;
            margin-top: 0.8rem;
        }

        .table-wrap {
            overflow-x: auto;
            max-width: 100%;
            margin: 0.65rem 0 1rem 0;
        }

        .table-wrap table {
            width: 100%;
            border-collapse: collapse;
            min-width: 640px;
        }

        .table-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 0.4rem;
            align-items: center;
        }

        /* In einer Tabellenzeile sollen die Knöpfe nebeneinander bleiben und
           nicht die Zeilenhöhe verdoppeln. Wird die Tabelle dadurch breiter als
           der Bildschirm, scrollt `.table-wrap` waagerecht. */
        td .table-actions {
            flex-wrap: nowrap;
        }

        td .table-actions button,
        td .table-actions .button-link {
            padding: 0.24rem 0.55rem;
            min-height: 1.75rem;
            font-size: 0.9rem;
            white-space: nowrap;
        }

        .inline-form {
            display: flex;
            flex-wrap: wrap;
            gap: 0.5rem;
            align-items: flex-start;
        }

        .link-list {
            display: flex;
            flex-wrap: wrap;
            gap: 0.55rem;
            list-style: none;
            padding: 0;
            margin: 0.75rem 0 0 0;
        }

        .link-list a {
            display: inline-flex;
            align-items: center;
            min-height: 1.9rem;
            border: 1px solid var(--backend-line);
            border-radius: 4px;
            padding: 0.25rem 0.55rem;
            background: #ffffff;
            text-decoration: none;
        }

        .link-list a:hover,
        .link-list a:focus {
            border-color: #9eb8c6;
            background: #f7fbfd;
            text-decoration: none;
        }

        .muted {
            color: var(--backend-muted);
        }

        /* Feine Trennlinie innerhalb einer Zelle oder Karte. */
        hr.trenner {
            border: none;
            border-top: 1px solid var(--backend-line-soft);
        }

        /* Umrandung für einen Bereich, der in einem besonderen Betriebszustand
           läuft - derzeit der Stealth-Modus des Stundenkontos. Soll auffallen. */
        .stealth-rahmen {
            border: 3px solid var(--backend-danger);
            padding: 12px;
        }

        /* Vorformatierte Ausgabe (SQL, Fehlertexte) in Diagnoselisten. */
        pre.code-block {
            white-space: pre-wrap;
            overflow: auto;
            background: var(--backend-line-soft);
            border: 1px solid var(--backend-line);
            border-radius: 6px;
            padding: 0.5rem;
            margin: 0;
        }

        pre.code-block.fehler {
            background: var(--backend-danger-bg);
            border-color: #e2a5a5;
        }

        .numeric {
            text-align: right;
            font-variant-numeric: tabular-nums;
            white-space: nowrap;
        }

        p.error,
        div.error,
        p.success,
        div.success,
        p.notice,
        div.notice {
            border-radius: 6px;
            padding: 0.65rem 0.8rem;
            border: 1px solid var(--backend-line);
            margin: 0.75rem 0;
        }

        p.error,
        div.error {
            background: var(--backend-danger-bg);
            border-color: #e2a5a5;
            color: var(--backend-danger);
        }

        p.success,
        div.success {
            background: var(--backend-success-bg);
            border-color: #9ac8aa;
            color: var(--backend-success);
        }

        p.notice,
        div.notice {
            background: var(--backend-info-bg);
            color: #314852;
        }

        .admin-card-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
            gap: 0.8rem;
            margin: 0.75rem 0 1rem 0;
        }

        .admin-card {
            border: 1px solid var(--backend-line);
            border-radius: 6px;
            background: var(--backend-surface);
            padding: 0.85rem 0.95rem;
        }

        /* Nur die Überschrift der Karte steht auf eigener Zeile. Galt früher
           für jedes `strong` in der Karte - seit die Statuskacheln des
           Dashboards `.admin-card` benutzen, zerriss das dort jeden Wert
           ("Aktiv: 0" auf zwei Zeilen). */
        .admin-card > strong {
            display: block;
            margin-bottom: 0.35rem;
        }

        .admin-card p {
            color: var(--backend-muted);
            margin: 0.25rem 0 0 0;
        }

        .admin-card .card-link {
            display: inline-block;
            margin-top: 0.45rem;
            font-weight: 700;
        }

        .permission-card-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(320px, 1fr));
            gap: 1rem;
            align-items: start;
            margin: 0.75rem 0 1rem 0;
        }

        .permission-card {
            border: 1px solid var(--backend-line);
            border-radius: 8px;
            background: var(--backend-surface);
            padding: 0.95rem 1rem;
        }

        .permission-card h3 {
            margin-top: 0;
        }

        .role-option-list {
            display: grid;
            gap: 0.45rem;
            margin: 0.6rem 0;
        }

        .role-option {
            display: block;
            border: 1px solid var(--backend-line-soft);
            border-radius: 6px;
            background: #fbfcfd;
            padding: 0.55rem 0.65rem;
        }

        .role-option small {
            display: block;
            color: var(--backend-muted);
            margin-left: 1.45rem;
        }

        .compact-form-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, max-content));
            gap: 0.65rem;
            align-items: end;
            margin-top: 0.65rem;
        }

        .warning-panel {
            border: 2px solid #d64a4a;
            border-radius: 6px;
            padding: 0.9rem 1rem;
            background: #fff7f7;
        }

        /* Nur die Überschrift des Kastens ist rot, nicht jedes fette Wort im
           Text darunter. `.panel-titel` gibt es für die Fälle, in denen die
           Überschrift zwecks Layout in einem Zwischen-div steckt und deshalb
           kein direktes Kind mehr ist. */
        .warning-panel > strong,
        .warning-panel > h3,
        .warning-panel .panel-titel {
            color: var(--backend-danger);
        }

        .warning-panel > h3 {
            margin: 0 0 0.5rem 0;
        }

        .warning-panel > :last-child {
            margin-bottom: 0;
        }

        /* Fusszeile: stand bis P-2026-08-10-40 als style-Attribut im Markup. */
        footer {
            display: flex;
            flex-wrap: wrap;
            justify-content: space-between;
            gap: 0.5rem;
            background-color: #eceff1;
            color: #455a64;
            padding: 0.75rem 1.25rem;
            font-size: 0.8rem;
        }

        footer .footer-rechts {
            opacity: 0.85;
        }

        /* Blaetterleiste unter einer Liste: Trefferzahl, Seitenzahlen, Pfeile.
           `nav` ist hier semantisch richtig, erbt aber die dunkle Hauptnavigation
           von oben - deshalb die drei Rücksetzungen. */
        .pager {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            gap: 0.35rem;
            margin-top: 0.75rem;
            background-color: transparent;
            color: var(--backend-text);
            padding: 0;
        }

        .pager .pager-info {
            margin-right: 0.5rem;
        }

        .pager .button-link {
            min-width: 2.1rem;
            padding: 0.25rem 0.5rem;
            min-height: 1.9rem;
        }

        .pager .button-link.aktuell {
            font-weight: 700;
        }

        /* Auswertungstabellen: Farben, die eine Bedeutung tragen.
           Sie stehen hier und nicht in der Maske, damit dieselbe Aussage überall
           dieselbe Farbe hat - und sich an einer Stelle ändern lässt.

           Die Selektoren sind absichtlich so lang: `tbody tr:nth-child(even) td`
           und `tbody tr:hover td` weiter oben sind spezifischer als ein blosses
           `td.zelle-manuell` - die Bedeutungsfarbe wäre sonst auf jeder zweiten
           Zeile verschwunden. Und `.zelle-manuell` steht nach
           `.zeile-wochenende` und `.zeile-betriebsferien`, weil bei gleichem
           Gewicht die spätere Regel gewinnt: Eine von Hand korrigierte Zelle
           bleibt auch in einer Betriebsferien- oder Wochenendzeile als solche
           erkennbar. */
        /* Wochenende in Tageslisten: nur ein leiser Hinweis, keine Wertung -
           deshalb steht es zuerst und verliert gegen alles Folgende. Bei
           gleichem Gewicht gewinnt die spaetere Regel. */
        tbody tr.zeile-wochenende td {
            background: #f4f6f7;
        }

        tbody tr.zeile-betriebsferien td {
            background: #fffde7;
        }

        tbody tr td.zelle-manuell {
            background: #ffcdd2;
        }

        /* Legende zu genau diesen drei Farben. Sie steht hier und nicht in der
           Maske, damit Farbe und Erklaerung nicht auseinanderlaufen koennen -
           wer oben einen Wert aendert, sieht die Legende daneben. Vorbild ist
           die Jahresuebersicht, die ihre Farben seit jeher erklaert. */
        .bedeutung-legende {
            display: flex;
            flex-wrap: wrap;
            gap: 0.55rem;
            margin: 0.4rem 0 0.8rem 0;
            font-size: 0.9rem;
        }

        .bedeutung-legende span {
            display: inline-flex;
            align-items: center;
            gap: 0.3rem;
        }

        .bedeutung-swatch {
            width: 0.9rem;
            height: 0.9rem;
            border: 1px solid #b0bec5;
            display: inline-block;
        }

        .bedeutung-swatch.wochenende {
            background: #f4f6f7;
        }

        .bedeutung-swatch.betriebsferien {
            background: #fffde7;
        }

        .bedeutung-swatch.manuell {
            background: #ffcdd2;
        }

        .wert-fehlt {
            color: #b71c1c;
            font-weight: 700;
        }

        p.hinweis-fehlt {
            color: #b71c1c;
            font-weight: 700;
            margin: 0.5rem 0;
        }

        /* Gegenstueck zu `.warning-panel` für Kästen, die keine Warnung sind,
           aber trotzdem auffallen sollen - etwa der einmalig angezeigte
           Kopplungscode eines Terminals. */
        .info-panel {
            border: 2px solid var(--backend-primary);
            border-radius: 6px;
            padding: 0.9rem 1rem;
            background: var(--backend-info-bg);
        }

        .info-panel > :last-child {
            margin-bottom: 0;
        }

        /* Eine Zeile, auf die verwiesen wurde (z. B. „zu Antrag 42 springen").
           Wie die Auswertungsfarben spezifisch genug für die Zebrastreifen. */
        tbody tr.zeile-markiert td {
            background: #fff3e0;
            box-shadow: inset 0 0 0 2px #ff9800;
        }

        .status-pill {
            display: inline-flex;
            align-items: center;
            border-radius: 999px;
            padding: 0.12rem 0.48rem;
            font-size: 0.82rem;
            font-weight: 700;
            border: 1px solid var(--backend-line);
            background: #ffffff;
            white-space: nowrap;
        }

        .status-pill.ok {
            color: var(--backend-success);
            border-color: #9ac8aa;
            background: var(--backend-success-bg);
        }

        .status-pill.error {
            color: var(--backend-danger);
            border-color: #e2a5a5;
            background: var(--backend-danger-bg);
        }

        /* Statuskachel: eine `.admin-card`, deren Hintergrund die Lage anzeigt.
           Für Übersichten wie den Systemstatus im Dashboard. */
        .admin-card.zustand-ok {
            background: var(--backend-success-bg);
            border-color: #9ac8aa;
        }

        .admin-card.zustand-fehler {
            background: var(--backend-danger-bg);
            border-color: #e2a5a5;
        }

        .wert-ok {
            color: var(--backend-success);
            font-weight: 700;
        }

        .wert-fehler {
            color: var(--backend-danger);
            font-weight: 700;
        }

        @media (max-width: 760px) {
            header {
                align-items: flex-start;
                flex-direction: column;
                gap: 0.35rem;
            }

            nav {
                padding: 0.45rem 0.85rem;
            }

            nav a,
            .nav-menu {
                margin-right: 0.7rem;
                margin-bottom: 0.2rem;
            }

            main {
                padding: 1rem 0.75rem 1.5rem 0.75rem;
            }

            .toolbar,
            .form-row {
                align-items: stretch;
            }
        }
    </style>
</head>
<body>
<header>
    <h1>Zeiterfassung &amp; Management</h1>
    <div class="user-info">
        Angemeldet als: <?php echo htmlspecialchars($aktuellerBenutzerName, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?><?php echo $aktuellerBenutzerRollenText; ?>
    </div>
</header>
<nav>
    <a href="?seite=dashboard" class="<?php echo $seite === 'dashboard' ? 'active' : ''; ?>">Dashboard</a>
    <a href="?seite=zeit_heute" class="<?php echo $seite === 'zeit_heute' ? 'active' : ''; ?>">Heutige Zeiten</a>
    <span class="nav-menu <?php echo $navUrlaubAktiv ? 'active' : ''; ?>">
        <a href="?seite=urlaub_meine">Urlaub</a>
        <span class="nav-menu-items">
            <a href="?seite=urlaub_meine">Mein Urlaub</a>
            <?php if ($hatUrlaubGenehmigungRecht): ?>
                <a href="?seite=urlaub_genehmigung">Urlaub genehmigen</a>
                <a href="?seite=urlaub_verwaltung">Urlaubsverwaltung</a>
            <?php endif; ?>
            <?php if ($hatUrlaubKontingentAdminRecht): ?>
                <a href="?seite=urlaub_kontingent_admin">Urlaub-Kontingent</a>
            <?php endif; ?>
            <?php if ($hatBetriebsferienAdminRecht): ?>
                <a href="?seite=betriebsferien_admin">Betriebsferien</a>
            <?php endif; ?>
        </span>
    </span>
    <span class="nav-menu <?php echo $navUebersichtenAktiv ? 'active' : ''; ?>">
        <a href="?seite=report_monat">&Uuml;bersichten</a>
        <span class="nav-menu-items">
            <a href="?seite=report_monat">Monats&uuml;bersicht</a>
            <?php if ($hatUrlaubGenehmigungRecht): ?>
                <a href="?seite=urlaub_jahresuebersicht">Urlaub Jahres&uuml;bersicht</a>
            <?php endif; ?>
        </span>
    </span>
    <?php
        $navAuftraegeSeiten = [
            'auftrag', 'auftrag_detail', 'auftragszeit_bearbeiten',
            'auftrag_neu', 'auftrag_bearbeiten',
            'auftrag_schritt_bearbeiten',
            'arbeitsschritt_katalog', 'arbeitsschritt_katalog_neu', 'arbeitsschritt_katalog_bearbeiten',
        ];
        $navAuftraegeAktiv = in_array($seite, $navAuftraegeSeiten, true);
    ?>
    <?php if ($hatAuftragAdminRecht): ?>
        <span class="nav-menu <?php echo $navAuftraegeAktiv ? 'active' : ''; ?>">
            <a href="?seite=auftrag">Auftr&auml;ge</a>
            <span class="nav-menu-items">
                <a href="?seite=auftrag">Auftrags&uuml;bersicht</a>
                <a href="?seite=auftrag_neu">Auftrag anlegen</a>
                <a href="?seite=arbeitsschritt_katalog">Arbeitsschritt-Katalog</a>
            </span>
        </span>
    <?php else: ?>
        <a href="?seite=auftrag" class="<?php echo $navAuftraegeAktiv ? 'active' : ''; ?>">Auftr&auml;ge</a>
    <?php endif; ?>
    <?php if ($hatMitarbeiterAdminRecht): ?>
        <span class="nav-menu <?php echo $navMitarbeiterAktiv ? 'active' : ''; ?>">
            <a href="?seite=mitarbeiter_admin">Mitarbeiter</a>
            <span class="nav-menu-items">
                <a href="?seite=mitarbeiter_admin">Mitarbeiter&uuml;bersicht</a>
                <a href="?seite=mitarbeiter_admin_bearbeiten">Mitarbeiter anlegen</a>
                <a href="?seite=mitarbeiter_stundenkonto">Stundenkonto</a>
            </span>
        </span>
    <?php endif; ?>
    <?php if ($hatRechteMenue): ?>
        <span class="nav-menu <?php echo $navRechteAktiv ? 'active' : ''; ?>">
            <a href="<?php echo $hatMitarbeiterAdminRecht ? '?seite=mitarbeiter_rechte' : ($hatRollenAdminRecht ? '?seite=rollen_admin' : '?seite=abteilung_admin'); ?>">Rechte</a>
            <span class="nav-menu-items">
                <?php if ($hatMitarbeiterAdminRecht): ?>
                    <a href="?seite=mitarbeiter_rechte">Mitarbeiter-Rollen &amp; Rechte</a>
                <?php endif; ?>
                <?php if ($hatRollenAdminRecht): ?>
                    <a href="?seite=rollen_admin">Rollen verwalten</a>
                <?php endif; ?>
                <?php if ($hatAbteilungsAdminRecht): ?>
                    <a href="?seite=abteilung_admin">Abteilungen</a>
                <?php endif; ?>
            </span>
        </span>
    <?php endif; ?>
    <?php if ($hatVerwaltungMenue): ?>
        <span class="nav-menu <?php echo $navVerwaltungAktiv ? 'active' : ''; ?>">
            <a href="<?php echo htmlspecialchars($navVerwaltungStartUrl, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>">Verwaltung</a>
            <span class="nav-menu-items">
                <?php if ($hatMaschineAdminRecht): ?>
                    <a href="?seite=maschine_admin">Maschinen</a>
                <?php endif; ?>
                <?php if ($hatFeiertagAdminRecht): ?>
                    <a href="?seite=feiertag_admin">Feiertage</a>
                <?php endif; ?>
                <?php if ($hatRundungsregelAdminRecht): ?>
                    <a href="?seite=zeit_rundungsregel_admin">Rundungsregeln</a>
                <?php endif; ?>
                <?php if ($hatKonfigurationAdminRecht): ?>
                    <a href="?seite=konfiguration_admin">Konfiguration</a>
                <?php endif; ?>
                <?php if ($hatKrankzeitraumAdminRecht): ?>
                    <a href="?seite=konfiguration_admin&amp;tab=krankzeitraum">Krank (LF/KK)</a>
                <?php endif; ?>
                <?php if ($hatKurzarbeitAdminRecht): ?>
                    <a href="?seite=kurzarbeit_admin">Kurzarbeit planen</a>
                <?php endif; ?>
                <?php if ($hatQueueAdminRecht): ?>
                    <a href="?seite=queue_admin">Offline-Queue</a>
                <?php endif; ?>
                <?php if ($hatTerminalAdminRecht): ?>
                    <a href="?seite=terminal_admin">Terminals</a>
                <?php endif; ?>
                <?php if ($hatWartungRecht): ?>
                    <a href="?seite=wartung">Backup und Updates</a>
                <?php endif; ?>
                <?php if ($hatPortalAdminRecht): ?>
                    <a href="?seite=portal_admin">Mitarbeiterportal</a>
                <?php endif; ?>
                <?php if ($hatAuditLogAdminRecht): ?>
                    <a href="?seite=audit_logs">Logs</a>
                <?php endif; ?>
            </span>
        </span>
    <?php endif; ?>
    <?php if (false): ?>
    <a href="?seite=urlaub_meine" class="<?php echo $seite === 'urlaub_meine' ? 'active' : ''; ?>">Mein Urlaub</a>
    <?php if ($hatUrlaubGenehmigungRecht): ?>
        <a href="?seite=urlaub_genehmigung" class="<?php echo $seite === 'urlaub_genehmigung' ? 'active' : ''; ?>">Urlaub genehmigen</a>
        <a href="?seite=urlaub_jahresuebersicht" class="<?php echo in_array($seite, ['urlaub_jahresuebersicht', 'urlaubsplanung'], true) ? 'active' : ''; ?>">Urlaub Jahresübersicht</a>
    <?php endif; ?>
    <a href="?seite=report_monat" class="<?php echo $seite === 'report_monat' ? 'active' : ''; ?>">Monatsübersicht</a>
    <a href="?seite=auftrag" class="<?php echo in_array($seite, ['auftrag','auftrag_detail','auftragszeit_bearbeiten'], true) ? 'active' : ''; ?>">Aufträge</a>
    <?php if ($hatMitarbeiterAdminRecht): ?>
        <span class="nav-menu <?php echo in_array($seite, ['mitarbeiter_admin','mitarbeiter_admin_bearbeiten','mitarbeiter_stundenkonto','mitarbeiter_rechte'], true) ? 'active' : ''; ?>">
            <a href="?seite=mitarbeiter_admin">Mitarbeiter</a>
            <span class="nav-menu-items">
                <a href="?seite=mitarbeiter_admin">Mitarbeiterübersicht</a>
                <a href="?seite=mitarbeiter_admin_bearbeiten">Mitarbeiter anlegen</a>
                <a href="?seite=mitarbeiter_rechte">Rollen &amp; Rechte</a>
                <a href="?seite=mitarbeiter_stundenkonto">Stundenkonto</a>
            </span>
        </span>
    <?php endif; ?>
    <?php if ($hatAbteilungsAdminRecht): ?>
        <a href="?seite=abteilung_admin" class="<?php echo $seite === 'abteilung_admin' ? 'active' : ''; ?>">Abteilungen</a>
    <?php endif; ?>
    <?php if ($hatMaschineAdminRecht): ?>
        <a href="?seite=maschine_admin" class="<?php echo $seite === 'maschine_admin' ? 'active' : ''; ?>">Maschinen</a>
    <?php endif; ?>
    <?php if ($hatRollenAdminRecht): ?>
        <a href="?seite=rollen_admin" class="<?php echo $seite === 'rollen_admin' ? 'active' : ''; ?>">Rollen</a>
    <?php endif; ?>
    <?php if ($hatFeiertagAdminRecht): ?>
        <a href="?seite=feiertag_admin" class="<?php echo $seite === 'feiertag_admin' ? 'active' : ''; ?>">Feiertage</a>
    <?php endif; ?>
    <?php if ($hatRundungsregelAdminRecht): ?>
        <a href="?seite=zeit_rundungsregel_admin" class="<?php echo $seite === 'zeit_rundungsregel_admin' ? 'active' : ''; ?>">Rundungsregeln</a>
    <?php endif; ?>
    <?php if ($hatKonfigurationAdminRecht): ?>
        <a href="?seite=konfiguration_admin" class="<?php echo in_array($seite, ['konfiguration_admin','konfiguration_admin_bearbeiten'], true) ? 'active' : ''; ?>">Konfiguration</a>
    <?php endif; ?>
    <?php if ($hatKrankzeitraumAdminRecht): ?>
        <a href="?seite=konfiguration_admin&amp;tab=krankzeitraum" class="<?php echo ($seite === 'konfiguration_admin' && $tab === 'krankzeitraum') ? 'active' : ''; ?>">Krank (LF/KK)</a>
    <?php endif; ?>
    <?php if ($hatBetriebsferienAdminRecht): ?>
        <a href="?seite=betriebsferien_admin" class="<?php echo in_array($seite, ['betriebsferien_admin','betriebsferien_admin_bearbeiten'], true) ? 'active' : ''; ?>">Betriebsferien</a>
    <?php endif; ?>
    <?php if ($hatUrlaubKontingentAdminRecht): ?>
        <a href="?seite=urlaub_kontingent_admin" class="<?php echo in_array($seite, ['urlaub_kontingent_admin','urlaub_kontingent_admin_bearbeiten'], true) ? 'active' : ''; ?>">Urlaub-Kontingent</a>
    <?php endif; ?>
    <?php if ($hatQueueAdminRecht): ?>
        <a href="?seite=queue_admin" class="<?php echo $seite === 'queue_admin' ? 'active' : ''; ?>">Offline-Queue</a>
    <?php endif; ?>
    <?php if ($hatTerminalAdminRecht): ?>
        <a href="?seite=terminal_admin" class="<?php echo $seite === 'terminal_admin' ? 'active' : ''; ?>">Terminals</a>
    <?php endif; ?>
    <?php endif; ?>
    <a href="?seite=logout" style="float:right;">Logout</a>
</nav>
<main>
