<?php
declare(strict_types=1);
/**
 * Template für die Tagesansicht der Zeitbuchungen.
 *
 * Erwartet u. a.:
 * - $datum (string, z. B. '2025-01-01')
 * - $buchungen (array)
 *
 * Optional (Korrektur mit Rechten):
 * - $istAdmin (bool)                // historischer Name: bedeutet hier "darf korrigieren"
 * - $darfAndereMitarbeiter (bool)   // nur bei EDIT_ALL
 * - $mitarbeiterListe (array)
 * - $zielMitarbeiterId (int)
 * - $zielMitarbeiterName (string)
 * - $csrfToken (string)
 * - $flashOk / $flashFehler (string|null)
 * - $editBuchung (array|null)
 */
$seitenTitel = 'Tagesansicht';
require __DIR__ . '/../layout/header.php';

$datum     = $datum ?? date('Y-m-d');
$buchungen = $buchungen ?? [];

$istAdmin            = $istAdmin ?? false;
$darfAndereMitarbeiter = $darfAndereMitarbeiter ?? false;
$mitarbeiterListe    = $mitarbeiterListe ?? [];
$zielMitarbeiterId   = isset($zielMitarbeiterId) ? (int)$zielMitarbeiterId : 0;
$zielMitarbeiterName = $zielMitarbeiterName ?? '';
$csrfToken           = $csrfToken ?? '';
$flashOk             = $flashOk ?? null;
$flashFehler         = $flashFehler ?? null;
$editBuchung         = $editBuchung ?? null;
$neueBuchungTypDefault = in_array(($neueBuchungTypDefault ?? 'kommen'), ['kommen', 'gehen'], true) ? (string)$neueBuchungTypDefault : 'kommen';
$neueBuchungZeitDefault = isset($neueBuchungZeitDefault) ? (string)$neueBuchungZeitDefault : '';
$neueBuchungHinweis = isset($neueBuchungHinweis) ? (string)$neueBuchungHinweis : '';

$zeigeMicroBuchungen = !empty($zeigeMicroBuchungen);
$microBuchungenAusgeblendetAnzahl = isset($microBuchungenAusgeblendetAnzahl) ? (int)$microBuchungenAusgeblendetAnzahl : 0;
$microBuchungGrenzeSekunden = isset($microBuchungGrenzeSekunden) ? (int)$microBuchungGrenzeSekunden : 5;

if (!function_exists('zeit_format_uhrzeit')) {
    /**
     * Formatiert DATETIME-Strings als Uhrzeit (HH:MM:SS).
     */
    function zeit_format_uhrzeit(string $ts): string
    {
        $ts = trim($ts);
        if ($ts === '') {
            return '';
        }

        try {
            return (new DateTimeImmutable($ts))->format('H:i:s');
        } catch (Throwable $e) {
            return $ts;
        }
    }
}

if (!function_exists('zeit_format_datum_deutsch')) {
    function zeit_format_datum_deutsch(string $datum): string
    {
        $datum = trim($datum);
        if ($datum === '') {
            return '';
        }

        try {
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $datum) === 1) {
                return (new DateTimeImmutable($datum))->format('d.m.Y');
            }
        } catch (Throwable $e) {
            return $datum;
        }

        return $datum;
    }
}

$datumAnzeigeDeutsch = zeit_format_datum_deutsch((string)$datum);

$hatRohUndGerundet = false;
foreach ($buchungen as $b) {
    if (is_array($b) && isset($b['zeitstempel_gerundet'])) {
        $hatRohUndGerundet = true;
        break;
    }
}
?>

<style>
    .zeit-tool-stack {
        display: grid;
        gap: 0.9rem;
        margin-top: 0.75rem;
    }

    .zeit-tool-card {
        border: 1px solid #d5dde2;
        border-radius: 8px;
        background: #fff;
        padding: 0.85rem 1rem;
        max-width: 72rem;
        /* Als Raster-Element gilt sonst `min-width: auto`: Die Karte waere nie
           schmaler geworden als ihre laengste Zeile, und auf dem Telefon haette
           die ganze Seite waagerecht gescrollt statt der Karteninhalt. */
        min-width: 0;
    }

    .zeit-tool-card h3,
    .zeit-tool-card h4 {
        margin-top: 0;
    }

    .zeit-tool-card p:last-child,
    .zeit-tool-card form:last-child {
        margin-bottom: 0;
    }

    .zeit-tool-primary {
        border-color: #b7c8d3;
        background: #fbfdff;
    }

    .zeit-tagesergebnis {
        margin: 0.6rem 0 0.9rem 0;
        max-width: 72rem;
        min-width: 0;
    }

    .zeit-tagesergebnis-werte {
        display: flex;
        flex-wrap: wrap;
        gap: 0.35rem 1.2rem;
        margin-top: 0.3rem;
    }

    /* Die Begruendungsfelder tragen feste Pixelbreiten (320/360). Auf einem
       Telefon sind die breiter als der Bildschirm; `max-width` schlaegt die
       Inline-Breite und laesst sie mitschrumpfen, ohne sie am grossen
       Bildschirm zu veraendern. */
    .zeit-tool-card input[type="text"],
    .zeit-tool-card textarea {
        max-width: 100%;
        box-sizing: border-box;
    }
</style>

<section>
    <h2>
        Tagesansicht <?php echo htmlspecialchars($datumAnzeigeDeutsch, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>
        <?php if ($darfAndereMitarbeiter && $zielMitarbeiterName !== ''): ?>
            <small>(<?php echo htmlspecialchars($zielMitarbeiterName, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>)</small>
        <?php endif; ?>
    </h2>
    <?php
        $monatLink = '';
        try {
            $dtMonat = new DateTimeImmutable($datum);
            $jahrLink = (int)$dtMonat->format('Y');
            $monatLinkVal = (int)$dtMonat->format('n');
            $monatLink = '?seite=report_monat&jahr=' . $jahrLink . '&monat=' . $monatLinkVal;
            if ($zielMitarbeiterId > 0) {
                $monatLink .= '&mitarbeiter_id=' . $zielMitarbeiterId;
            }
        } catch (Throwable $e) {
            $monatLink = '';
        }
    ?>
    <?php if ($monatLink !== ''): ?>
        <p style="margin-top: 4px;">
            <a href="<?php echo htmlspecialchars($monatLink, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>">Zur Monatsübersicht</a>
        </p>
    <?php endif; ?>

    <?php if ($darfAndereMitarbeiter): ?>
        <form method="get" style="margin: 0 0 12px 0;">
            <input type="hidden" name="seite" value="zeit_heute">
            <?php if ($zeigeMicroBuchungen): ?>
                <input type="hidden" name="show_micro" value="1">
            <?php endif; ?>
            <label>
                Mitarbeiter:
                <select name="mitarbeiter_id">
                    <?php foreach ($mitarbeiterListe as $m): ?>
                        <?php
                            $mid = (int)($m['id'] ?? 0);
                            $vn  = trim((string)($m['vorname'] ?? ''));
                            $nn  = trim((string)($m['nachname'] ?? ''));
                            $an  = trim($vn . ' ' . $nn);
                            if ($an === '') { $an = 'Mitarbeiter #' . $mid; }
                            $aktiv = (int)($m['aktiv'] ?? 1);
                            $label = $an . ($aktiv === 1 ? '' : ' (inaktiv)');
                        ?>
                        <option value="<?php echo $mid; ?>" <?php echo ($mid === $zielMitarbeiterId ? 'selected' : ''); ?>>
                            <?php echo htmlspecialchars($label, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>
            <label style="margin-left: 8px;">
                Datum:
                <input type="date" name="datum" value="<?php echo htmlspecialchars($datum, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>">
            </label>
            <button type="submit" style="margin-left: 8px;">Anzeigen</button>
        </form>
    <?php elseif ($istAdmin): ?>
        <form method="get" style="margin: 0 0 12px 0;">
            <input type="hidden" name="seite" value="zeit_heute">
            <?php if ($zeigeMicroBuchungen): ?>
                <input type="hidden" name="show_micro" value="1">
            <?php endif; ?>
            <label>
                Datum:
                <input type="date" name="datum" value="<?php echo htmlspecialchars($datum, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>">
            </label>
            <button type="submit" style="margin-left: 8px;">Anzeigen</button>
        </form>
    <?php endif; ?>

    <?php if (is_string($flashOk) && trim($flashOk) !== ''): ?>
        <p class="success"><?php echo htmlspecialchars($flashOk, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?></p>
    <?php endif; ?>

    <?php if (is_string($flashFehler) && trim($flashFehler) !== ''): ?>
        <p class="error"><?php echo htmlspecialchars($flashFehler, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?></p>
    <?php endif; ?>

    <?php
        // Hinweis: Mikro-Buchungen werden standardmäßig ausgeblendet (siehe Controller).
        $baseUrl = '?seite=zeit_heute&datum=' . urlencode($datum);
        if ($zielMitarbeiterId > 0) {
            $baseUrl .= '&mitarbeiter_id=' . urlencode((string)$zielMitarbeiterId);
        }
        $toggleUrl = $zeigeMicroBuchungen ? $baseUrl : ($baseUrl . '&show_micro=1');
    ?>

    <?php if (!$zeigeMicroBuchungen && $microBuchungenAusgeblendetAnzahl > 0): ?>
        <p class="notice">
            Hinweis: <?php echo (int)$microBuchungenAusgeblendetAnzahl; ?> Mikro-Buchung(en) (≤ <?php echo (int)$microBuchungGrenzeSekunden; ?> Sekunden) wurden ausgeblendet.
            <a href="<?php echo htmlspecialchars($toggleUrl, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>" style="margin-left:8px;">Mikro-Buchungen anzeigen</a>
        </p>
    <?php elseif ($zeigeMicroBuchungen): ?>
        <p class="notice">
            Mikro-Buchungen werden angezeigt.
            <a href="<?php echo htmlspecialchars($toggleUrl, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>" style="margin-left:8px;">Mikro-Buchungen ausblenden</a>
        </p>
    <?php endif; ?>

    <?php
        /**
         * Welche Buchung hat keinen Partner?
         *
         * Die Fachregel (`docs/fachregeln/zeit_rundung_pausen.md`, Abschnitt 3)
         * verlangt genau hier einen Fehlerhinweis: Ein »Gehen« ohne offenes
         * »Kommen« ist verwaist, ein »Kommen« ohne »Gehen« bleibt offen –
         * beides zählt **nicht** in die Arbeitszeit. Bis 07.09.2026 stand
         * beides ohne jeden Hinweis als gewöhnliche Zeile in der Liste, und der
         * Tag ergab stillschweigend 0,00 h.
         *
         * Die Paarung hier ist dieselbe wie im Report: nach Zeit sortiert, das
         * erste »Kommen« öffnet, das nächste »Gehen« schließt.
         */
        $zeitOffeneIds   = [];
        $zeitVerwaisteIds = [];
        $offeneKommenId  = 0;

        foreach ($buchungen as $bPaar) {
            $idPaar  = (int)($bPaar['id'] ?? 0);
            $typPaar = (string)($bPaar['typ'] ?? '');

            if ($typPaar === 'kommen') {
                // Ein zweites »Kommen« lässt das erste offen zurück.
                if ($offeneKommenId > 0) {
                    $zeitOffeneIds[] = $offeneKommenId;
                }
                $offeneKommenId = $idPaar;
            } elseif ($typPaar === 'gehen') {
                if ($offeneKommenId > 0) {
                    $offeneKommenId = 0;
                } else {
                    $zeitVerwaisteIds[] = $idPaar;
                }
            }
        }

        if ($offeneKommenId > 0) {
            $zeitOffeneIds[] = $offeneKommenId;
        }

        $zeitHatLuecke = ($zeitOffeneIds !== [] || $zeitVerwaisteIds !== []);
    ?>

    <?php
        /**
         * Tagesergebnis - was der Tag am Ende ergibt.
         *
         * Bis 07.09.2026 stand hier nichts: Man korrigierte Zeiten und musste
         * in die Monatsuebersicht wechseln, um zu sehen, was dabei
         * herauskommt. Die Zahlen stammen aus derselben Rechnung wie
         * Monatsuebersicht und PDF.
         */
        $tagesUebersicht = is_array($tagesUebersicht ?? null) ? $tagesUebersicht : null;
        $zeitZahl = static fn (float $wert): string => number_format($wert, 2, ',', '');
    ?>

    <?php if ($tagesUebersicht !== null): ?>
        <div class="admin-card zeit-tagesergebnis">
            <strong>Ergebnis für diesen Tag</strong>
            <div class="zeit-tagesergebnis-werte">
                <span>Arbeitszeit: <strong><?php echo htmlspecialchars($zeitZahl((float)$tagesUebersicht['ist']), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?> h</strong></span>
                <span>Pause: <strong><?php echo htmlspecialchars($zeitZahl((float)$tagesUebersicht['pause']), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?> h</strong></span>
                <?php foreach (($tagesUebersicht['abwesenheiten'] ?? []) as $abwName => $abwWert): ?>
                    <span><?php echo htmlspecialchars((string)$abwName, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>:
                        <strong><?php echo htmlspecialchars($zeitZahl((float)$abwWert), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?> h</strong></span>
                <?php endforeach; ?>
                <?php if (($tagesUebersicht['tagestyp'] ?? '') !== ''): ?>
                    <span class="muted"><?php echo htmlspecialchars((string)$tagesUebersicht['tagestyp'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?></span>
                <?php endif; ?>
            </div>
            <div class="muted" style="margin-top: 0.35rem;">
                Dieselbe Rechnung wie in der Monatsübersicht und im PDF – die
                Arbeitszeit ist bereits gerundet und um die Pause gekürzt.
            </div>
        </div>
    <?php endif; ?>

    <?php if ($zeitHatLuecke): ?>
        <?php
            // Satzteile erst sammeln, dann verbinden - sonst faengt der Satz
            // ohne verwaistes Gehen klein an.
            $zeitLueckenTeile = [];
            if ($zeitVerwaisteIds !== []) {
                $zeitLueckenTeile[] = count($zeitVerwaisteIds) === 1
                    ? 'ein »Gehen« hat kein passendes »Kommen«'
                    : count($zeitVerwaisteIds) . ' »Gehen« haben kein passendes »Kommen«';
            }
            if ($zeitOffeneIds !== []) {
                $zeitLueckenTeile[] = count($zeitOffeneIds) === 1
                    ? 'ein »Kommen« hat kein »Gehen«'
                    : count($zeitOffeneIds) . ' »Kommen« haben kein »Gehen«';
            }

            $zeitLueckenSatz = implode(', ', $zeitLueckenTeile);
            $zeitLueckenSatz = mb_strtoupper(mb_substr($zeitLueckenSatz, 0, 1)) . mb_substr($zeitLueckenSatz, 1) . '.';
        ?>
        <p class="error">
            <strong>Dieser Tag ist unvollständig gestempelt.</strong>
            <?php echo htmlspecialchars($zeitLueckenSatz, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>
            Diese Stempel zählen <strong>nicht</strong> in die Arbeitszeit – die
            betroffenen Zeilen sind unten gekennzeichnet. Bitte die fehlende
            Buchung nachtragen oder die überzählige löschen.
        </p>
    <?php endif; ?>

    <?php if ($buchungen === []): ?>
        <p>Für dieses Datum sind keine Buchungen vorhanden.</p>
    <?php else: ?>

        <div class="table-wrap">
        <table>
            <thead>
            <tr>
                <?php if ($hatRohUndGerundet): ?>
                    <th>Zeit (gerundet)</th>
                    <th>Zeit (roh)</th>
                <?php else: ?>
                    <th>Zeit</th>
                <?php endif; ?>
                <th>Typ</th>
                <th>Quelle</th>
                <th>Begründung</th>
                <?php if ($istAdmin): ?>
                    <th>Manuell</th>
                    <th>Aktionen</th>
                <?php endif; ?>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($buchungen as $b): ?>
                <?php
                    $id = (int)($b['id'] ?? 0);
                    $tsRoh = (string)($b['zeitstempel_roh'] ?? ($b['zeitstempel'] ?? ''));
                    $tsGerundet = (string)($b['zeitstempel_gerundet'] ?? ($b['zeitstempel'] ?? ''));
                    $typ = (string)($b['typ'] ?? '');
                    $quelle = (string)($b['quelle'] ?? '');
                    $kommentar = (string)($b['kommentar'] ?? '');
                    $manuell = (int)($b['manuell_geaendert'] ?? 0);
                    $nachtshift = (int)($b['nachtshift'] ?? 0);

                    $typAnzeige = $typ;
                    if ($typ === 'kommen' && $nachtshift === 1) {
                        $typAnzeige = 'kommen (Nacht)';
                    }

                    $editUrl = '?seite=zeit_heute&datum=' . urlencode($datum)
                        . '&mitarbeiter_id=' . urlencode((string)$zielMitarbeiterId)
                        . '&edit_id=' . urlencode((string)$id);

                    if ($zeigeMicroBuchungen) {
                        $editUrl .= '&show_micro=1';
                    }
                ?>
                <?php
                    $zeitIstVerwaist = in_array($id, $zeitVerwaisteIds, true);
                    $zeitIstOffen    = in_array($id, $zeitOffeneIds, true);
                ?>
                <tr>
                    <?php if ($hatRohUndGerundet): ?>
                        <td><?php echo htmlspecialchars(zeit_format_uhrzeit($tsGerundet), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?></td>
                        <td><?php echo htmlspecialchars(zeit_format_uhrzeit($tsRoh), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?></td>
                    <?php else: ?>
                        <td><?php echo htmlspecialchars(zeit_format_uhrzeit((string)($b['zeitstempel'] ?? '')), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?></td>
                    <?php endif; ?>
                    <td>
                        <?php echo htmlspecialchars($typAnzeige, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>
                        <?php if ($zeitIstVerwaist): ?>
                            <br><span class="wert-fehlt">ohne »Kommen« – zählt nicht</span>
                        <?php elseif ($zeitIstOffen): ?>
                            <br><span class="wert-fehlt">ohne »Gehen« – zählt nicht</span>
                        <?php endif; ?>
                    </td>
                    <td><?php echo htmlspecialchars($quelle, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?></td>
                    <td><?php echo htmlspecialchars($kommentar, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?></td>

                    <?php if ($istAdmin): ?>
                        <td><?php echo ($manuell === 1 ? 'ja' : 'nein'); ?></td>
                        <td>
                            <div class="table-actions">
                            <a class="button-link" href="<?php echo htmlspecialchars($editUrl, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>">Bearbeiten</a>
                            <form method="post" class="table-actions" onsubmit="return confirm('Buchung wirklich löschen?');">
                                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>">
                                <input type="hidden" name="aktion" value="delete">
                                <input type="hidden" name="id" value="<?php echo $id; ?>">
                                <?php if ($zeigeMicroBuchungen): ?>
                                    <input type="hidden" name="show_micro" value="1">
                                <?php endif; ?>
                                <input type="text" name="begruendung" maxlength="255" required placeholder="Begründung" style="width: 180px;">
                                <button type="submit" class="danger">Löschen</button>
                            </form>
                            </div>
                        </td>
                    <?php endif; ?>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>

<?php if ($istAdmin && is_array($editBuchung)):
    $editId = (int)($editBuchung['id'] ?? 0);
    $editTyp = (string)($editBuchung['typ'] ?? 'kommen');
    $editZeit = zeit_format_uhrzeit((string)($editBuchung['zeitstempel'] ?? ''));
    $editKommentar = (string)($editBuchung['kommentar'] ?? '');
    $editNachtshift = (int)($editBuchung['nachtshift'] ?? 0);
    // HTML time input akzeptiert Sekunden (step=1), daher volle Uhrzeit übernehmen.
    $editZeitInput = $editZeit;
?>
    <div id="buchung-bearbeiten" class="warning-panel" style="margin: 12px 0;">
        <h3>Buchung bearbeiten (ID <?php echo $editId; ?>)</h3>
        <form method="post" style="margin: 0;">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>">
            <input type="hidden" name="aktion" value="update">
            <input type="hidden" name="id" value="<?php echo $editId; ?>">

            <label>
                Typ:
                <select name="typ">
                    <option value="kommen" <?php echo ($editTyp === 'kommen' ? 'selected' : ''); ?>>kommen</option>
                    <option value="gehen" <?php echo ($editTyp === 'gehen' ? 'selected' : ''); ?>>gehen</option>
                </select>
            </label>

            <label style="margin-left: 8px;">
                Zeit:
                <input type="time" name="zeit" step="1" value="<?php echo htmlspecialchars($editZeitInput, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>" required>
            </label>

            <label style="margin-left: 8px;">
                Begründung (Pflicht):
                <input type="text" name="begruendung" maxlength="255" required style="width: 320px;" value="<?php echo htmlspecialchars($editKommentar, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>">
            </label>

            <label style="margin-left: 8px;">
                <input type="checkbox" name="nachtshift" value="1" <?php echo ($editTyp === 'kommen' && $editNachtshift === 1) ? 'checked' : ''; ?>>
                Nachtschicht (nur für „kommen“)
            </label>

            <button type="submit" style="margin-left: 8px;">Speichern</button>
            <a class="button-link quiet" href="?seite=zeit_heute&amp;datum=<?php echo urlencode($datum); ?>&amp;mitarbeiter_id=<?php echo urlencode((string)$zielMitarbeiterId); ?><?php echo $zeigeMicroBuchungen ? '&amp;show_micro=1' : ''; ?>" style="margin-left:8px;">Abbrechen</a>
        </form>
    </div>
<?php endif; ?>


    <?php endif; ?>

    <?php if ($istAdmin): ?>
        <hr>

        <div class="zeit-tool-stack">
            <div class="zeit-tool-card zeit-tool-primary">
                <h3>Neue Buchung hinzufügen</h3>
                <form method="post">
                    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>">
                    <input type="hidden" name="aktion" value="add">

                    <label>
                        Typ:
                        <select name="typ">
                            <option value="kommen" <?php echo $neueBuchungTypDefault === 'kommen' ? 'selected' : ''; ?>>kommen</option>
                            <option value="gehen" <?php echo $neueBuchungTypDefault === 'gehen' ? 'selected' : ''; ?>>gehen</option>
                        </select>
                    </label>

                    <label style="margin-left: 8px;">
                        Zeit:
                        <input type="time" name="zeit" step="1" value="<?php echo htmlspecialchars($neueBuchungZeitDefault, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>" required>
                    </label>

                    <label style="margin-left: 8px;">
                        Begründung (Pflicht):
                        <input type="text" name="begruendung" maxlength="255" required style="width: 320px;">
                    </label>

                    <label style="margin-left: 8px;">
                        <input type="checkbox" name="nachtshift" value="1">
                        Nachtschicht (nur für „kommen“)
                    </label>

                    <button type="submit" style="margin-left: 8px;">Hinzufügen</button>
                </form>

                <p class="muted" style="margin-top:10px;">
                    <?php if ($neueBuchungHinweis !== ''): ?>
                        <span><strong><?php echo htmlspecialchars($neueBuchungHinweis, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?></strong></span><br>
                    <?php endif; ?>
                    Hinweis: Änderungen an Zeitbuchungen werden als <strong>manuell geändert</strong> markiert.
                    Zusätzlich wird jede Änderung mit Begründung im <code>system_log</code> auditiert.
                    Wenn für diesen Tag bereits Tageswerte gespeichert sind, werden diese als „Rohdaten geändert“ markiert.
                    Die Begründung wird zusätzlich als Kommentar in der Zeitbuchung gespeichert und oben in der Tabelle angezeigt.
                </p>
            </div>

        <h3>Abwesenheiten / Tagesfelder</h3>

        <?php
            $tageswerte = $tageswerte ?? null;
            $planKurzarbeitStunden = $planKurzarbeitStunden ?? null;

            $kurzarbeitAktiv = false;
            $kurzarbeitStunden = '';
            if (is_array($tageswerte)) {
                $kenn = (int)($tageswerte['kennzeichen_kurzarbeit'] ?? 0);
                $std  = (float)str_replace(',', '.', (string)($tageswerte['kurzarbeit_stunden'] ?? '0'));
                if ($kenn === 1 || $std > 0.0) {
                    $kurzarbeitAktiv = true;
                    $kurzarbeitStunden = number_format($std, 2, '.', '');
                }
            }

            // Pause-Override (pro Tag) – aktiv/inaktiv über Checkbox.
            // Aktiv-Status und Begründung kommen aus dem Controller (Audit-Log), damit 0,00 als Override möglich ist.
            $pauseOverrideAktiv = isset($pauseOverrideAktiv) ? (bool)$pauseOverrideAktiv : false;
            $pauseOverrideStunden = isset($pauseOverrideStunden) ? (string)$pauseOverrideStunden : '';
            $pauseOverrideBegruendung = isset($pauseOverrideBegruendung) ? (string)$pauseOverrideBegruendung : '';
            $pauseOverrideGesetztVonAnzeige = isset($pauseOverrideGesetztVonAnzeige) ? (string)$pauseOverrideGesetztVonAnzeige : '';
            $pauseOverrideGesetztAmAnzeige = isset($pauseOverrideGesetztAmAnzeige) ? (string)$pauseOverrideGesetztAmAnzeige : '';

            // Pflicht-Begründungen (aus Audit-Log) für Tagesfelder.
            $kurzarbeitOverrideBegruendung = isset($kurzarbeitOverrideBegruendung) ? (string)$kurzarbeitOverrideBegruendung : '';
            $krankOverrideBegruendung = isset($krankOverrideBegruendung) ? (string)$krankOverrideBegruendung : '';
            $sonstigesOverrideBegruendung = isset($sonstigesOverrideBegruendung) ? (string)$sonstigesOverrideBegruendung : '';

            // Auto-Pause (Anzeigehilfe), falls vom Controller geliefert.
            $pauseAutoStunden = isset($pauseAutoStunden) ? (string)$pauseAutoStunden : '';
            $pauseAutoEntscheidungNoetig = isset($pauseAutoEntscheidungNoetig) ? (bool)$pauseAutoEntscheidungNoetig : false;
            $pauseAutoVorschlagMin = isset($pauseAutoVorschlagMin) ? (int)$pauseAutoVorschlagMin : 0;
        ?>

        <div class="zeit-tool-card">
        <h4>Pause (Override)</h4>

        <?php if ($pauseOverrideAktiv): ?>
            <?php
                $pauseOverrideVon = $pauseOverrideGesetztVonAnzeige !== '' ? $pauseOverrideGesetztVonAnzeige : 'unbekannt';
                $pauseOverrideAm = $pauseOverrideGesetztAmAnzeige !== '' ? $pauseOverrideGesetztAmAnzeige : 'unbekannt';
                $pauseOverrideTextBegruendung = trim((string)$pauseOverrideBegruendung) !== '' ? $pauseOverrideBegruendung : 'keine Angabe';
            ?>
            <div class="warning-panel" style="margin: 8px 0 10px 0;">
                <strong>Pause-Override aktiv:</strong>
                <span><?php echo htmlspecialchars(str_replace('.', ',', (string)$pauseOverrideStunden), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?> Stunden</span>
                <span class="muted" style="font-size: 0.95rem;">– gesetzt von <?php echo htmlspecialchars($pauseOverrideVon, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?> am <?php echo htmlspecialchars($pauseOverrideAm, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?> – Begründung: <em><?php echo htmlspecialchars($pauseOverrideTextBegruendung, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?></em></span>
                <a href="?seite=dashboard" style="margin-left: 10px;">Zurück zum Dashboard</a>
            </div>
        <?php endif; ?>

        <?php if (!$pauseOverrideAktiv && $pauseAutoStunden !== ''): ?>
            <?php
                $pauseAutoText = str_replace('.', ',', (string)$pauseAutoStunden);
                $pauseVorschlagText = str_replace('.', ',', number_format($pauseAutoVorschlagMin / 60.0, 2, '.', ''));
            ?>
            <?php if ($pauseAutoEntscheidungNoetig && $pauseAutoVorschlagMin > 0): ?>
                <?php /* Vorher stand hier »Automatische Pause nach Regeln: 0,00 Stunden
                        (Pausenentscheidung nötig; Auto-Vorschlag: 0,75 Stunden)« - zwei
                        Zahlen, die sich widersprechen, ohne zu sagen, was zu entscheiden
                        ist und wo. */ ?>
                <div class="notice" style="margin: 0 0 10px 0;">
                    <strong>Pause offen – hier ist eine Entscheidung nötig.</strong>
                    Der Tag liegt knapp an der Sechs-Stunden-Grenze. Ob tatsächlich Pause
                    gemacht wurde, kann das System nicht wissen, deshalb wird bis zur
                    Entscheidung <strong>keine Pause abgezogen</strong>. Abzuziehen wären
                    <strong><?php echo htmlspecialchars($pauseVorschlagText, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?> Stunden</strong>.
                    Entschieden wird auf dem <a href="?seite=dashboard">Dashboard</a> unter
                    »Pausen-Entscheidung nötig« – oder hier unten von Hand über den
                    Pausen-Override.
                </div>
            <?php else: ?>
                <div class="muted" style="margin: 0 0 10px 0;">
                    Automatisch abgezogene Pause nach den Regeln:
                    <strong><?php echo htmlspecialchars($pauseAutoText, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?> Stunden</strong>
                </div>
            <?php endif; ?>
        <?php endif; ?>

        <form method="post" style="margin: 8px 0 18px 0;">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>">
            <input type="hidden" name="aktion" value="set_pause_override">

            <label style="margin-right: 10px;">
                <input type="checkbox" id="pause_override_aktiv" name="pause_override_aktiv" value="1" <?php echo $pauseOverrideAktiv ? 'checked' : ''; ?>>
                Pause Override
            </label>

            <span class="muted" style="font-size: 0.95rem;">
                Hinweis: Override setzt betriebliche Pausenfenster außer Kraft.
            </span>

            <label>
                Pause in Stunden:
                <input type="text" id="pause_stunden" name="pause_stunden" inputmode="decimal" pattern="^[0-9]+([.,][0-9]+)?$" style="width: 90px;" value="<?php echo htmlspecialchars($pauseOverrideStunden, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>">
            </label>

            <div style="margin-top: 8px;">
                <label>
                    Begründung (Pflicht):
                    <input type="text" id="pause_begruendung" name="begruendung" maxlength="255" required style="width: 360px;" value="<?php echo htmlspecialchars($pauseOverrideBegruendung, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>">
                </label>
                <button type="submit" style="margin-left: 8px;">Speichern</button>
            </div>

            <p class="muted" style="margin: 8px 0 0 0;">
                Hinweis: Haken aus = Override löschen (normale Pausenregeln aktiv). Beispiel: <code>0,00</code> = keine Pause; <code>0,25</code> = 15 Minuten.
            </p>
        </form>

        <script>
            (function () {
                var cb = document.getElementById('pause_override_aktiv');
                var inp = document.getElementById('pause_stunden');
                var begr = document.getElementById('pause_begruendung');
                if (!cb || !inp) return;

                function sync() {
                    var on = !!cb.checked;
                    inp.disabled = !on;
                    inp.required = on;
                    if (begr) {
                        begr.disabled = !on;
                        begr.required = on;
                    }
                }

                cb.addEventListener('change', sync);
                sync();
            })();
        </script>
        </div>

        <div class="zeit-tool-card">
        <h4>Kurzarbeit</h4>

        <form method="post" style="margin: 8px 0 18px 0;">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>">
            <input type="hidden" name="aktion" value="set_kurzarbeit">

            <label style="margin-right: 10px;">
                <input type="checkbox" name="kurzarbeit_aktiv" value="1" <?php echo $kurzarbeitAktiv ? 'checked' : ''; ?>>
                Kurzarbeit
            </label>

            <label>
                Stunden:
                <input type="number" name="kurzarbeit_stunden" step="0.25" min="0" style="width: 90px;" value="<?php echo htmlspecialchars($kurzarbeitStunden, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>">
            </label>

            <?php if ($planKurzarbeitStunden !== null): ?>
                <span class="muted" style="margin-left: 10px;">
                    (Plan: <?php echo htmlspecialchars(number_format((float)$planKurzarbeitStunden, 2, ',', '.'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?> h)
                </span>
            <?php endif; ?>

            <div style="margin-top: 8px;">
                <label>
                    Begründung (Pflicht):
                    <input type="text" name="begruendung" maxlength="255" required style="width: 360px;" value="<?php echo htmlspecialchars($kurzarbeitOverrideBegruendung, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>">
                </label>
                <button type="submit" style="margin-left: 8px;">Speichern</button>
            </div>

            <p class="muted" style="margin: 8px 0 0 0;">
                Hinweis: Tages-Override überschreibt den Kurzarbeit-Plan (für Report/PDF). Deaktivieren = Override entfernen, Plan greift wieder.
            </p>
        </form>
        </div>

        <?php
            // Krank-Override (LFZ/KK) – Tageswerte
            $krankTyp = '';
            $krankStunden = '';
            if (is_array($tageswerte)) {
                $kennL = (int)($tageswerte['kennzeichen_krank_lfz'] ?? 0);
                $kennK = (int)($tageswerte['kennzeichen_krank_kk'] ?? 0);

                $stdL = (float)str_replace(',', '.', (string)($tageswerte['krank_lfz_stunden'] ?? '0'));
                $stdK = (float)str_replace(',', '.', (string)($tageswerte['krank_kk_stunden'] ?? '0'));

                if ($kennL === 1 || $stdL > 0.0) {
                    $krankTyp = 'lfz';
                    $krankStunden = number_format(max(0.0, $stdL), 2, '.', '');
                } elseif ($kennK === 1 || $stdK > 0.0) {
                    $krankTyp = 'kk';
                    $krankStunden = number_format(max(0.0, $stdK), 2, '.', '');
                }
            }

            // Sonstiges – konfigurierbare Gründe (T-075)
            $sonstigesGruende = $sonstigesGruende ?? [];
            $sonstigesGrundId = 0;
            $sonstigesStunden = '';
            $sonstigesKommentarText = '';

            if (is_array($tageswerte)) {
                $kennS = (int)($tageswerte['kennzeichen_sonstiges'] ?? 0);
                $stdS  = (float)str_replace(',', '.', (string)($tageswerte['sonstige_stunden'] ?? '0'));
                if ($kennS === 1 || $stdS > 0.0) {
                    $sonstigesStunden = number_format(max(0.0, $stdS), 2, '.', '');

                    $kom = trim((string)($tageswerte['kommentar'] ?? ''));
                    $code = $kom;
                    $rest = '';
                    $pos = strpos($kom, ':');
                    if ($pos !== false) {
                        $code = trim(substr($kom, 0, $pos));
                        $rest = trim(substr($kom, $pos + 1));
                    }
                    $sonstigesKommentarText = $rest;

                    if ($code !== '' && is_array($sonstigesGruende)) {
                        foreach ($sonstigesGruende as $g) {
                            $gid = (int)($g['id'] ?? 0);
                            $gcode = trim((string)($g['code'] ?? ''));
                            if ($gid > 0 && $gcode !== '' && strcasecmp($gcode, $code) === 0) {
                                $sonstigesGrundId = $gid;
                                break;
                            }
                        }
                    }
                }
            }
        ?>

        <div class="zeit-tool-card">
        <h4>Krank (LFZ / KK)</h4>

        <form method="post" style="margin-bottom: 16px;">
            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>">
            <input type="hidden" name="aktion" value="set_krank">

            <label style="margin-right: 10px;">
                <input type="radio" name="krank_typ" value="" <?php echo $krankTyp === '' ? 'checked' : ''; ?>>
                Kein Krank-Override
            </label>

            <label style="margin-right: 10px;">
                <input type="radio" name="krank_typ" value="lfz" <?php echo $krankTyp === 'lfz' ? 'checked' : ''; ?>>
                Krank LFZ
            </label>

            <label style="margin-right: 10px;">
                <input type="radio" name="krank_typ" value="kk" <?php echo $krankTyp === 'kk' ? 'checked' : ''; ?>>
                Krank KK
            </label>

            <label>
                Stunden:
                <input type="number" name="krank_stunden" step="0.25" min="0" max="24" style="width: 90px;" value="<?php echo htmlspecialchars($krankStunden, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>">
            </label>

            <div style="margin-top: 8px;">
                <label>
                    Begründung (Pflicht):
                    <input type="text" name="begruendung" maxlength="255" required style="width: 360px;" value="<?php echo htmlspecialchars($krankOverrideBegruendung, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>">
                </label>
                <button type="submit" style="margin-left: 8px;">Speichern</button>
            </div>

            <p class="muted" style="margin: 8px 0 0 0;">
                Hinweis: Tages-Override hat Vorrang vor der Zeitraum-Ableitung (Report/PDF). Deaktivieren = Override entfernen, Zeitraum greift wieder.
            </p>
        </form>
        </div>

        <div class="zeit-tool-card">
        <h4>Sonstiges</h4>

        <?php if (!is_array($sonstigesGruende) || $sonstigesGruende === []): ?>
            <p class="muted" style="margin: 0 0 16px 0;">
                Keine aktiven Sonstiges-Gründe konfiguriert. (Konfiguration → Sonstiges-Gründe)
            </p>
        <?php else: ?>
            <form method="post" style="margin-bottom: 16px;">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>">
                <input type="hidden" name="aktion" value="set_sonstiges">

                <label>
                    Grund:
                    <select name="sonstiges_grund_id">
                        <option value="0" <?php echo ($sonstigesGrundId === 0 ? 'selected' : ''); ?>>Kein Sonstiges</option>
                        <?php foreach ($sonstigesGruende as $g): ?>
                            <?php
                                $gid = (int)($g['id'] ?? 0);
                                $gcode = trim((string)($g['code'] ?? ''));
                                $gtitel = trim((string)($g['titel'] ?? ''));
                                $gdef = (float)str_replace(',', '.', (string)($g['default_stunden'] ?? '0'));
                                $gpflicht = ((int)($g['begruendung_pflicht'] ?? 0) === 1);
                                $label = $gcode;
                                if ($gtitel !== '') {
                                    $label .= ' – ' . $gtitel;
                                }
                                if ($gdef > 0.0) {
                                    $label .= ' (' . number_format($gdef, 2, ',', '.') . ' h)';
                                }
                                if ($gpflicht) {
                                    $label .= ' *';
                                }
                            ?>
                            <option value="<?php echo $gid; ?>" <?php echo ($gid === $sonstigesGrundId ? 'selected' : ''); ?>>
                                <?php echo htmlspecialchars($label, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>

                <label style="margin-left: 10px;">
                    Stunden:
                    <input type="number" name="sonstiges_stunden" step="0.25" min="0" max="24" style="width: 90px;" value="<?php echo htmlspecialchars($sonstigesStunden, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>">
                </label>

                <label style="margin-left: 10px;">
                    Kommentar/Notiz:
                    <input type="text" name="sonstiges_kommentar" maxlength="255" style="width: 320px;" value="<?php echo htmlspecialchars($sonstigesKommentarText, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>">
                </label>

                <div style="margin-top: 8px;">
                    <label>
                        Begründung (Pflicht):
                        <input type="text" name="begruendung" maxlength="255" required style="width: 360px;" value="<?php echo htmlspecialchars($sonstigesOverrideBegruendung, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>">
                    </label>
                    <button type="submit" style="margin-left: 8px;">Speichern</button>
                </div>

                <p class="muted" style="margin: 8px 0 0 0;">
                    Hinweis: Wenn keine Stunden angegeben sind, werden die Default-Stunden des Grundes übernommen. Gründe mit <strong>*</strong> verlangen zusätzlich eine Notiz.
                </p>
            </form>
        <?php endif; ?>
        </div>

        </div>
    <?php endif; ?>
</section>

<?php require __DIR__ . '/../layout/footer.php'; ?>
