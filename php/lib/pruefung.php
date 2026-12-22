<?php
// Prueft den Webspace und erklaert in Alltagssprache, was zu tun ist.
declare(strict_types=1);

/** @return array<array{ok: bool, pflicht: bool, titel: string, hilfe: string}> */
function webspace_pruefen(): array
{
    $gd = function_exists('gd_info') && (gd_info()['JPEG Support'] ?? false);
    return [
        pruefpunkt(true, true, 'PHP-Version ' . PHP_VERSION, ''),
        pruefpunkt(in_array('sqlite', class_exists('PDO') ? PDO::getAvailableDrivers() : [], true), true, 'Datenspeicher',
            'Beim Hoster muss die PHP-Erweiterung „pdo_sqlite“ eingeschaltet werden, meist im Kundenmenü unter „PHP-Einstellungen“.'),
        pruefpunkt($gd, true, 'Fotobearbeitung',
            'Beim Hoster muss die PHP-Erweiterung „gd“ eingeschaltet werden, meist im Kundenmenü unter „PHP-Einstellungen“.'),
        pruefpunkt(ordner_beschreibbar(WURZEL), true, 'Speichern im Ordner',
            'Der Ordner braucht Schreibrechte: im FTP-Programm mit der rechten Maustaste auf den Ordner der Fundkiste klicken, '
            . '„Dateirechte“ wählen und 755 eintragen. Hilft das nicht, kann der Kundendienst des Hosters die Schreibrechte setzen.'),
        pruefpunkt(class_exists('ZipArchive'), false, 'Datensicherung',
            'Die Fundkiste läuft, kann aber keine Sicherung herunterladen. Dafür beim Hoster die PHP-Erweiterung „zip“ einschalten.'),
        pruefpunkt(ist_https(), false, 'Verschlüsselte Verbindung (https)', HILFE_HTTPS),
    ];
}

const HILFE_HTTPS = 'Diese Seite wurde ohne Verschlüsselung geöffnet. Bitte die Adresse mit https:// am Anfang öffnen. '
    . 'Klappt das nicht, beim Hoster ein kostenloses SSL-Zertifikat einschalten. Erst danach den QR-Code drucken.';

function pruefpunkt(bool $ok, bool $pflicht, string $titel, string $hilfe): array
{
    return ['ok' => $ok, 'pflicht' => $pflicht, 'titel' => $titel, 'hilfe' => $hilfe];
}

/** Versucht es wirklich; is_writable() ist auf Webspace nicht immer verlaesslich. */
function ordner_beschreibbar(string $ordner): bool
{
    $probe = $ordner . '/daten-probe-' . bin2hex(random_bytes(4));
    return @mkdir($probe) && @rmdir($probe);
}

function ist_https(): bool
{
    return !in_array(strtolower((string) ($_SERVER['HTTPS'] ?? '')), ['', 'off'], true)
        || ($_SERVER['SERVER_PORT'] ?? '') === '443'
        || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
}
