# Garage

Private Web-App zur Verwaltung von Auto und Fahrrädern – als installierbare App (PWA) fürs Handy und mit Desktop-Ansicht.

**Funktionen**

- **Fahrzeuge**: Auto, Fahrräder, E-Bike, Motorrad, Anhänger – mit Foto, Farbe, Kennzeichen, FIN, HSN/TSN, Reifengröße, Öl, Versicherung, Kaufdaten
- **Tanken/Laden**: Verbrauch nach Volltank-Methode, Literpreis-Rechner, Verbrauchsdiagramm, Statistik
- **Kosten**: 13 Kategorien, Belege als PDF/Foto, wiederkehrende Kosten (z. B. Versicherung monatlich/jährlich), Auswertung nach Monat, Kategorie und Fahrzeug, Kosten pro km, CSV-Export
- **Fristen**: HU/AU, Inspektion, Ölwechsel, Reifenwechsel, Bremsflüssigkeit, Verbandskasten … nach Datum *und/oder* Kilometer, mit Intervall – „Erledigt“ legt automatisch die nächste Frist an und kann gleich die Kosten buchen
- **Reifen & Verschleißteile**: Laufleistung je Teil (Kette, Kassette, Bremsbeläge, Reifen …), Warnung ab 80 %, Sommer/Winter-Sätze mit DOT, Profiltiefe und Lagerort, Ein-/Ausbau mit weiterlaufender Laufleistung
- **Fahrradbereich** (getrennt von den Autos): Serviceheft für Inspektion, Bremsenservice, Gabel & Co. – geplant oder erledigt, selbst oder Werkstatt, mit Arbeiten-Checkliste, Kosten und Rechnung; Lager für Ersatzteile, Pflegemittel und Werkzeug mit Menge und Lagerort, Teile per Tipp an ein Rad montieren; Dokumente für Kaufverträge, Rechnungen und Garantien (auch ohne festes Rad) mit Garantie-Hinweis
- **Kilometer**: Tachostände oder Fahrten (praktisch fürs Fahrrad), Kilometer pro Jahr
- **Dokumente**: Fahrzeugschein, Rechnungen, HU-Berichte, Verträge
- **Import**: Spritmonitor (CSV-Export und API-Abgleich), Garage-CSV, eigene Tabellen – Duplikate werden erkannt
- **MySkoda**: Kilometerstand sowie Inspektions- und Ölservice-Fälligkeit automatisch aus dem Auto (per GitHub Actions)
- **E-Mail-Erinnerungen** bei fälligen Fristen (täglicher Cronjob)
- **Konten** mit E-Mail und Passwort, „Angemeldet bleiben“, Passwort-Reset per E-Mail, Schutz gegen Passwort-Raten
- **Hell/Dunkel/Automatisch**, Smartphone-Navigation unten, Seitenleiste am Desktop
- **JSON-API** für Home-Dashboard, Skripte und später z. B. Garmin-Fahrten

Technik: PHP 8.1+ und MySQL/MariaDB (oder SQLite), keine Abhängigkeiten, keine externen Skripte oder Schriften (DSGVO-freundlich).

---

## Einrichtung auf Netcup (Webhosting 8000)

### 1. Datenbank und Subdomain

Im Netcup-Kundenbereich (WCP / Plesk):

1. **Datenbank anlegen** (MySQL/MariaDB) – Name, Benutzer und Passwort notieren.
2. **Subdomain anlegen**, z. B. `garage.deinedomain.de`, mit eigenem Dokumentenstamm, z. B. `/garage`.
3. **SSL-Zertifikat** (Let’s Encrypt) für die Subdomain aktivieren.
4. Unter *PHP-Einstellungen* PHP **8.1 oder neuer** wählen.

### 2. Dateien bereitstellen – automatisch per Plesk-Git

Plesk holt sich den Code selbst von GitHub, in GitHub müssen keine Zugangsdaten hinterlegt werden.

1. Plesk → Domain → **Git** → Repository hinzufügen: `https://github.com/<benutzer>/garage.git`, Branch `main`, Bereitstellung automatisch in den Dokumentenstamm der Subdomain.
2. Die angezeigte **Webhook-URL** in GitHub unter **Settings → Webhooks → Add webhook** eintragen (Content type `application/json`, Ereignis „Just the push event“).

Danach wird jeder Push auf `main` automatisch bereitgestellt. `config.php` und `data/` liegen nicht im Repository und bleiben dabei unangetastet.

> Alternativ: Repository als ZIP herunterladen und im Plesk-Dateimanager hochladen und entpacken.

### 3. `config.php` anlegen

Im Plesk-Dateimanager im Ordner der App `config.sample.php` kopieren, als `config.php` speichern und anpassen:

- `base_url` → `https://garage.deinedomain.de`
- `db` → Zugangsdaten aus Schritt 1 (`driver` bleibt `mysql`, `host` meist `localhost`)
- `mail_from` → eine Adresse deiner Domain (z. B. `garage@deinedomain.de`)
- `cron_key` → leer lassen, wenn der Cronjob per CLI läuft (siehe Schritt 5); nur für den URL-Aufruf eine lange zufällige Zeichenkette
- `setup_key` → lange zufällige Zeichenkette (wird nur für das erste Konto gebraucht)
- `data_dir` → empfohlen außerhalb des Webroots, z. B. `dirname(__DIR__) . '/garage-data'` (Ordner neben `httpdocs`). Dann sind Uploads, Sicherungen und Sessions nie per URL erreichbar – auch nicht, wenn nginx statische Dateien an der `.htaccess` vorbei ausliefert. Bei einer bestehenden Installation den Inhalt von `data/` dorthin verschieben.

`config.php` wird vom Deploy **nie überschrieben** und ist per `.htaccess` gesperrt.

### 4. Erstes Konto

`https://garage.deinedomain.de` öffnen → du landest bei der Registrierung. **Das erste Konto wird Admin** und ist sofort aktiv; dafür wird der `setup_key` aus der `config.php` abgefragt, damit niemand anderes eine frische Installation übernehmen kann. Danach ist die Registrierung geschlossen; unter *Einstellungen → Administration* kannst du sie kurz öffnen, z. B. für deine Partnerin.

Die Tabellen werden beim ersten Aufruf automatisch angelegt.

### 5. Täglicher Cronjob (Erinnerungen, Spritmonitor & Datensicherung)

Plesk → **Geplante Aufgaben → Aufgabe hinzufügen → PHP-Skript ausführen**:

```
httpdocs/cron/run.php
```

(Pfad relativ zum Webspace; PHP-Version wie die der Domain.) So läuft der Cronjob ohne Webzugriff, und es steht kein Schlüssel in Zugriffsprotokollen. `cron_key` in der `config.php` dann leer lassen – damit ist `cron/run.php` per URL gesperrt.

Nur falls CLI nicht geht: **URL abrufen** mit `https://garage.deinedomain.de/cron/run.php?key=DEIN_CRON_KEY` (der Schlüssel landet dann in den Zugriffsprotokollen; eigene Skripte können ihn stattdessen als Header `X-Cron-Key` schicken).

Täglich, z. B. 7:00 Uhr. Unter *Einstellungen → Benachrichtigungen* kannst du eine Test-E-Mail schicken.

**Datensicherung:** Der Cronjob legt einmal täglich ein ZIP mit Datenbank und allen Belegen, Dokumenten und Fotos unter `data/backups` an (gesperrt für den Webzugriff). Die letzten 14 bleiben erhalten (`backup_keep` in `config.php`). Unter *Einstellungen → Datensicherung* (nur Admin) lassen sich Sicherungen herunterladen oder sofort erstellen; im ZIP liegt eine Anleitung zur Wiederherstellung. `config.php` und `secret.key` (liegt im Ablageordner `data_dir` und entschlüsselt den Spritmonitor-Token) sind bewusst nicht enthalten – die bitte separat aufbewahren. Ohne `secret.key` muss nur der Spritmonitor-Token neu eingegeben werden.

### 6. Als App aufs Handy

Seite im Browser öffnen → **„Zum Startbildschirm hinzufügen“** (iPhone: Teilen-Menü, Android: Drei-Punkte-Menü).

---

## Spritmonitor

**CSV (sofort nutzbar):** Bei Spritmonitor *Fahrzeug → Export* je eine CSV für Tankungen und Kosten herunterladen und unter *Mehr → Import & Abgleich* hochladen. Mehrfaches Importieren ist unproblematisch – Duplikate werden übersprungen.

**API-Abgleich (automatisch):**

1. Beim Spritmonitor-Support (Kontaktformular) eine **Application-ID** für die API anfragen und in `config.php` bei `spritmonitor_app_id` eintragen.
2. Bei Spritmonitor unter *Mein Konto → Passwort ändern* ein **Token für Apps** erzeugen und in Garage unter *Import & Abgleich* speichern.
3. *Fahrzeuge laden* → Fahrzeug verknüpfen → *Jetzt abgleichen*. Danach läuft es täglich über den Cronjob.

## MySkoda

Škoda bietet keine offizielle Schnittstelle. Der Abgleich nutzt die inoffizielle Open-Source-Bibliothek [myskoda](https://github.com/skodaconnect/myskoda) und läuft kostenlos als GitHub Action (`.github/workflows/skoda-sync.yml`, alle 4 Stunden).

1. In Garage: *Einstellungen → API-Schlüssel erzeugen* und kopieren.
2. Beim Auto die **FIN** eintragen.
3. Im GitHub-Repository diese Secrets anlegen:

| Secret | Inhalt |
|---|---|
| `SKODA_USER` | E-Mail deines MySkoda-Kontos |
| `SKODA_PASSWORD` | Passwort deines MySkoda-Kontos |
| `GARAGE_URL` | `https://garage.deinedomain.de` |
| `GARAGE_TOKEN` | der API-Schlüssel aus Schritt 1 |

4. *Actions → MySkoda-Abgleich → Run workflow* zum ersten Test.

Übernommen werden Kilometerstand und die Fälligkeiten für Inspektion und Ölservice (als Fristen mit „MySkoda“-Kennzeichnung).

Hinweise: Das Repository sollte **privat** sein. GitHub pausiert geplante Workflows nach 60 Tagen ohne Commit – dann unter *Actions* wieder aktivieren. Ändert Škoda seine Schnittstelle, kann der Abgleich zeitweise ausfallen, bis die Bibliothek aktualisiert ist.

---

## API

Alle Aufrufe mit Header `Authorization: Bearer <API-Schlüssel>`.

| Aufruf | Zweck |
|---|---|
| `GET /api.php?action=summary` | Kosten im Jahr, Fahrzeuge mit km & Verbrauch, anstehende Fristen – z. B. fürs Home-Dashboard |
| `GET /api.php?action=vehicles` | Fahrzeuge mit ID und Kilometerstand |
| `POST /api.php?action=odometer` | `{"vehicle_id": 1, "km": 50480}` oder mit `"vin"` |
| `POST /api.php?action=trip` | `{"vehicle_id": 2, "km": 87.4, "note": "Ruhrtal", "external_id": "garmin-123"}` – addiert eine Fahrt (z. B. Fahrrad) |
| `POST /api.php?action=skoda` | wird vom MySkoda-Skript genutzt |

---

## Lokal testen

```bash
cp config.sample.php config.php   # driver auf 'sqlite', base_url auf '' setzen
php -S localhost:8000 index.php   # index.php als Router für die schönen Adressen
```

## Sicherheit

- Passwörter mit `password_hash` (bcrypt/argon), CSRF-Schutz für alle Formulare, Prepared Statements
- Uploads, Sicherungen und Sessions in `data_dir` (am besten außerhalb des Webroots), Auslieferung nur an den Besitzer
- „Angemeldet bleiben“ über rotierende, gehashte Token
- Passwortänderung und -reset melden alle anderen Sitzungen und Geräte ab
- Neue E-Mail-Adresse nur mit Passwort und nach Bestätigung per Link; die alte Adresse wird benachrichtigt
- Erstes Konto nur mit `setup_key`; Links in E-Mails immer aus `base_url` (nie aus dem Host-Header)
- API-Schlüssel wird nur gehasht gespeichert
- Spritmonitor-Token verschlüsselt (AES-256-GCM); der Schlüssel `secret.key` entsteht im Ablageordner beim ersten Speichern eines Tokens
- `config.php`, `data/`, `src/`, `pages/` per `.htaccess` gesperrt
