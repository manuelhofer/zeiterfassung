<?php
declare(strict_types=1);

/**
 * Template: Meldungsseite (Rechteverweigerung, ungültiger Aufruf, nicht
 * gefunden, fehlgeschlagene Erzeugung).
 *
 * Wird ausschließlich über `Meldung::zeige()` aufgerufen; dort steht auch,
 * warum es diese Seite gibt.
 *
 * Erwartet:
 * - $meldungUeberschrift (string)        Was ist los.
 * - $meldungText (string)                Warum, in einem Satz.
 * - $meldungZusatz (string)              Optionaler zweiter Satz.
 * - $meldungArt (string)                 'error' oder 'notice'.
 * - $meldungZurueck (array<string,string>) URL => Beschriftung.
 */

$meldungUeberschrift = (string)($meldungUeberschrift ?? 'Hinweis');
$meldungText         = (string)($meldungText ?? '');
$meldungZusatz       = (string)($meldungZusatz ?? '');
$meldungArt          = (string)($meldungArt ?? 'error');
$meldungZurueck      = is_array($meldungZurueck ?? null) ? $meldungZurueck : [];

$seitenTitel = $meldungUeberschrift;
require __DIR__ . '/header.php';
?>
<section>
    <h2><?php echo htmlspecialchars($meldungUeberschrift, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?></h2>

    <p class="<?php echo $meldungArt === 'notice' ? 'notice' : 'error'; ?>">
        <?php echo htmlspecialchars($meldungText, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>
    </p>

    <?php if ($meldungZusatz !== ''): ?>
        <p class="muted"><?php echo htmlspecialchars($meldungZusatz, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?></p>
    <?php endif; ?>

    <?php if ($meldungZurueck !== []): ?>
        <p class="form-actions">
            <?php foreach ($meldungZurueck as $url => $beschriftung): ?>
                <a class="button-link quiet" href="<?php echo htmlspecialchars((string)$url, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>">
                    &laquo; <?php echo htmlspecialchars((string)$beschriftung, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>
                </a>
            <?php endforeach; ?>
        </p>
    <?php endif; ?>
</section>

<?php require __DIR__ . '/footer.php'; ?>
