<?php
// Gemeinsame Teile aller Seiten.
declare(strict_types=1);

function h(?string $text): string
{
    return htmlspecialchars((string) $text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function seite(string $name, array $werte = []): never
{
    header('Content-Type: text/html; charset=utf-8');
    extract($werte);
    require WURZEL . "/seiten/$name.php";
    exit;
}

function meldung_seite(int $status, string $titel, string $text): never
{
    http_response_code($status);
    header('Content-Type: text/html; charset=utf-8');
    kopf($titel);
    echo '<main><div class="empty"><h3>' . h($titel) . '</h3><p>' . h($text) . '</p></div></main>';
    fuss();
    exit;
}

function nicht_gefunden(): never
{
    meldung_seite(404, 'Seite nicht gefunden', 'Bitte die Adresse prüfen oder den aktuellen QR-Code verwenden.');
}

function kopf(string $titel, array $css = [], string $body = '', bool $suchmaschinen = false): void
{
    echo '<!DOCTYPE html><html lang="de"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover, maximum-scale=5">'
        . '<meta name="theme-color" content="#84ACCE">'
        . ($suchmaschinen ? '' : '<meta name="robots" content="noindex">')
        . '<title>' . h($titel) . '</title>';
    foreach (['schriften.css', 'style.css', ...$css] as $datei) {
        echo '<link rel="stylesheet" href="' . h(statisch($datei)) . '">';
    }
    echo "</head><body $body>";
}

function fuss(array $js = []): void
{
    foreach ($js as $datei) {
        echo '<script src="' . h(statisch($datei)) . '"></script>';
    }
    echo '</body></html>';
}

/** Adresse mit Zeitstempel, damit Handys nach einem Update nicht die alte Datei behalten. */
function statisch(string $datei): string
{
    return "static/$datei?v=" . (int) @filemtime(WURZEL . "/static/$datei");
}

const ZEICHEN = '<svg viewBox="0 0 24 24" fill="none" width="44" height="44" aria-hidden="true"><path d="M4 9h16l-1.2 9.5a2 2 0 0 1-2 1.5H7.2a2 2 0 0 1-2-1.5L4 9Z" stroke="#2E6A9E" stroke-width="1.8" stroke-linejoin="round"/><path d="M3 9l1.6-3.2A2 2 0 0 1 6.4 4.6h11.2a2 2 0 0 1 1.8 1.2L21 9" stroke="#84ACCE" stroke-width="1.8" stroke-linejoin="round"/></svg>';

/** Logo der Schule; ohne eigenes Logo ein neutrales Zeichen mit dem Schulnamen. */
function marke(array $config, string $zusatz = ''): string
{
    $logo = !empty($config['logo']);
    $schule = h($config['schule'] ?? '');
    return '<div class="brand">'
        . ($logo ? '<img class="brand-logo" src="index.php?logo=' . (int) $config['logo'] . '" alt="' . $schule . '">' : ZEICHEN)
        . '<div><h1 class="brand-name">Fundkiste' . ($zusatz === '' ? '' : ' <span class="brand-sub">· ' . h($zusatz) . '</span>') . '</h1>'
        . ($logo || $schule === '' ? '' : '<div style="font-size:.8rem;color:var(--ink-soft)">' . $schule . '</div>')
        . '</div></div>';
}

function kategorien_attribut(): string
{
    return 'data-categories="' . h(json_encode(KATEGORIEN, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)) . '"';
}
