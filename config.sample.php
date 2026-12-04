<?php
/**
 * Garage – Konfiguration
 * Diese Datei als config.php kopieren und anpassen.
 * config.php wird NICHT ins Git-Repository übernommen.
 */
return [
    // Öffentliche Adresse der App (ohne Slash am Ende)
    'base_url' => 'https://garage.example.de',

    // Datenbank: 'mysql' (Netcup) oder 'sqlite' (lokal testen)
    'db' => [
        'driver'   => 'mysql',
        'host'     => 'localhost',
        'port'     => 3306,
        'name'     => 'garage',
        'user'     => 'garage',
        'password' => 'GEHEIM',
        // nur für sqlite:
        'path'     => __DIR__ . '/data/garage.sqlite',
    ],

    // Ablage für Uploads, Sicherungen, Sessions und Logs. Empfohlen: außerhalb des Webroots,
    // z. B. dirname(__DIR__) . '/garage-data' (neben httpdocs) – dann ist sie nie per URL erreichbar.
    // Beim Umzug den bisherigen Inhalt von data/ dorthin verschieben.
    'data_dir' => __DIR__ . '/data',

    // Einmaliger Schlüssel für das erste (Admin-)Konto – wird bei der Registrierung abgefragt
    'setup_key' => 'bitte-lange-zufaellige-zeichenkette',

    // E-Mail-Versand (PHP mail() – funktioniert auf Netcup-Webhosting)
    'mail_from'      => 'garage@example.de',
    'mail_from_name' => 'Garage',

    // Neue Konten müssen ihre E-Mail-Adresse bestätigen (das erste Konto ist automatisch bestätigt)
    'require_email_verification' => true,

    // Schlüssel für Cron-Aufrufe per URL: /cron/run.php?key=...
    // Leer lassen, wenn der Cronjob per CLI läuft (empfohlen) – dann ist cron/run.php per URL gesperrt
    'cron_key' => '',

    // Datensicherung (täglich per Cronjob nach data/backups): Anzahl aufbewahrter Sicherungen
    'backup_keep' => 14,

    // Spritmonitor: Application-ID (beim Spritmonitor-Support anfragen)
    'spritmonitor_app_id' => '',

    'timezone' => 'Europe/Berlin',
    'debug'    => false,
];
