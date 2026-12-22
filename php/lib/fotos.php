<?php
// Bilder pruefen, drehen, verkleinern und ohne EXIF/GPS als JPEG speichern.
declare(strict_types=1);

const FOTO_MAX_BYTES = 12 * 1024 * 1024;
const FOTO_MAX_PIXEL = 40_000_000;
const FOTO_KANTE = 1400;
const FOTO_QUALITAET = 82;

/** Bild ist nicht brauchbar; der Text ist fuer Menschen gedacht. */
class BildFehler extends RuntimeException
{
}

/** Liest ein hochgeladenes Bild, richtig gedreht und hoechstens $kante Pixel gross. */
function bild_laden(string $quelle, int $kante): GdImage
{
    if ((int) filesize($quelle) > FOTO_MAX_BYTES) {
        throw new BildFehler('Das Bild ist zu groß (höchstens 12 MB).');
    }
    [$b, $h, $art] = @getimagesize($quelle) ?: [0, 0, 0];
    if ($b < 1 || $h < 1 || !in_array($art, [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP, IMAGETYPE_GIF], true)) {
        throw new BildFehler('Das Bild konnte nicht verarbeitet werden. Möglich sind JPG, PNG, WebP und GIF.');
    }
    foto_speicher_pruefen($b, $h, speicherlimit_anheben());
    $bild = @imagecreatefromstring((string) file_get_contents($quelle));
    if (!$bild) {
        throw new BildFehler('Das Bild konnte nicht verarbeitet werden.');
    }
    $faktor = min(1, $kante / max($b, $h));
    $nb = max(1, (int) round($b * $faktor));
    $nh = max(1, (int) round($h * $faktor));
    $klein = imagecreatetruecolor($nb, $nh);
    imagealphablending($klein, false);
    imagesavealpha($klein, true);
    imagecopyresampled($klein, $bild, 0, 0, 0, 0, $nb, $nh, $b, $h);
    unset($bild);
    return $art === IMAGETYPE_JPEG ? ausrichten($klein, $quelle) : $klein;
}

function foto_speicher_pruefen(int $breite, int $hoehe, int $limit): void
{
    $bedarf = $breite * $hoehe * 5 + 32 * 1024 * 1024;     // GD: 4 Byte je Pixel plus Reserve
    if ($breite * $hoehe > FOTO_MAX_PIXEL || ($limit > 0 && $bedarf > $limit)) {
        throw new BildFehler('Das Bild ist zu groß. Bitte ein kleineres Bild verwenden.');
    }
}

/** Versucht 256 MB zu bekommen und liefert das tatsaechlich geltende Limit (-1 = unbegrenzt). */
function speicherlimit_anheben(): int
{
    $limit = ini_bytes((string) ini_get('memory_limit'));
    if ($limit > 0 && $limit < 256 << 20) {
        wenn_erlaubt('ini_set', 'memory_limit', '256M');
        $limit = ini_bytes((string) ini_get('memory_limit'));
    }
    return $limit;
}

function ini_bytes(string $wert): int
{
    return (int) $wert * match (strtolower(substr(trim($wert), -1))) {
        'g' => 1 << 30, 'm' => 1 << 20, 'k' => 1 << 10, default => 1,
    };
}

function ausrichten(GdImage $bild, string $quelle): GdImage
{
    $lage = function_exists('exif_read_data') ? (int) (@exif_read_data($quelle)['Orientation'] ?? 1) : 1;
    // GD dreht gegen den Uhrzeigersinn
    $winkel = [3 => 180, 5 => 270, 6 => 270, 7 => 90, 8 => 90][$lage] ?? 0;
    if ($winkel) {
        $bild = imagerotate($bild, $winkel, 0);
    }
    if (in_array($lage, [2, 5, 7], true)) {
        imageflip($bild, IMG_FLIP_HORIZONTAL);
    } elseif ($lage === 4) {
        imageflip($bild, IMG_FLIP_VERTICAL);
    }
    return $bild;
}

function foto_speichern(string $quelle): string
{
    $bild = bild_laden($quelle, FOTO_KANTE);
    $b = imagesx($bild);
    $h = imagesy($bild);
    $flach = imagecreatetruecolor($b, $h);      // durchsichtige Stellen werden weiss
    imagefill($flach, 0, 0, 0xFFFFFF);
    imagecopy($flach, $bild, 0, 0, 0, 0, $b, $h);
    $name = bin2hex(random_bytes(16)) . '.jpg';
    $pfad = daten_ordner() . "/photos/$name";
    if (!@imagejpeg($flach, $pfad, FOTO_QUALITAET) || (int) @filesize($pfad) === 0) {
        @unlink($pfad);
        throw new SpeicherFehler('Das Foto konnte nicht gespeichert werden. Vielleicht ist der Speicherplatz beim Hoster voll.');
    }
    return $name;
}

function foto_loeschen(?string $name): void
{
    $pfad = foto_pfad((string) $name);
    if ($pfad !== null) {
        @unlink($pfad);
    }
}

/** Pfad eines vorhandenen Fotos; nur reine Dateinamen. */
function foto_pfad(string $name): ?string
{
    $pfad = daten_ordner() . "/photos/$name";
    return preg_match('/^[A-Za-z0-9_.-]+\z/', $name) && is_file($pfad) ? $pfad : null;
}

function foto_ausliefern(string $name): never
{
    $pfad = foto_pfad($name);
    if ($pfad === null) {
        nicht_gefunden();
    }
    datei_ausliefern($pfad, 'image/jpeg');
}

function datei_ausliefern(string $pfad, string $typ): never
{
    header("Content-Type: $typ");
    header('Content-Length: ' . filesize($pfad));
    header('Cache-Control: public, max-age=86400');
    readfile($pfad);
    exit;
}
