<?php
declare(strict_types=1);
/** @var string $page */

function auth_card(string $title, string $sub, string $body, string $foot = ''): void
{
    page_header($title, ['bare' => true]);
    echo '<div class="auth-card"><div class="auth-brand"><span class="brand-mark lg">' . icon('car') . '</span><span>Garage</span></div>'
        . '<h1>' . e($title) . '</h1><p class="muted">' . $sub . '</p>' . $body . '</div>'
        . ($foot ? '<div class="auth-foot">' . $foot . '</div>' : '');
    page_footer();
}

switch ($page) {

case 'logout':
    // Nur per POST mit CSRF-Token – sonst könnte eine fremde Seite dich per Link/Bild abmelden
    if (!is_post()) redirect(url('more'));
    csrf_check();
    logout_user();
    flash('Du bist abgemeldet.');
    redirect(url('login'));

case 'login':
    $email = '';
    if (is_post()) {
        csrf_check();
        $email = mb_strtolower(trim((string)($_POST['email'] ?? '')));
        $pw = (string)($_POST['password'] ?? '');
        $u = row('SELECT * FROM users WHERE email = ?', [$email]);
        if (too_many_attempts() || account_locked($u)) {
            flash('Zu viele Anmeldeversuche. Bitte warte ein paar Minuten.', 'err');
        } else {
            // Auch ohne Konto ein Hash prüfen – sonst verrät die Antwortzeit, ob es die Adresse gibt
            $hash = $u['password_hash'] ?? dummy_hash();
            if (password_verify($pw, $hash) && $u) {
                if (cfg('require_email_verification', true) && !$u['verified_at']) {
                    send_verification($u);
                    flash('Bitte bestätige zuerst deine E-Mail-Adresse. Wir haben dir den Link noch einmal geschickt.', 'err');
                } else {
                    if (password_needs_rehash($u['password_hash'], PASSWORD_DEFAULT)) {
                        update('users', ['password_hash' => password_hash($pw, PASSWORD_DEFAULT)], 'id = ?', [$u['id']]);
                    }
                    login_user($u, !empty($_POST['remember']));
                    $to = $_SESSION['after_login'] ?? null;
                    unset($_SESSION['after_login']);
                    redirect(safe_target($to, url()));
                }
            } else {
                record_attempt();
                if ($u) record_account_failure($u);
                flash('E-Mail-Adresse oder Passwort stimmen nicht.', 'err');
            }
        }
    }
    $body = form_open(url('login'))
        . f_text('email', 'E-Mail', $email, ['type' => 'email', 'autocomplete' => 'email', 'required' => true, 'autofocus' => true])
        . f_text('password', 'Passwort', '', ['type' => 'password', 'autocomplete' => 'current-password', 'required' => true])
        . '<div class="row-between"><label class="check"><input type="checkbox" name="remember" value="1" checked> Angemeldet bleiben</label><a class="small" href="' . e(url('forgot')) . '">Passwort vergessen?</a></div>'
        . '<button class="btn btn-primary btn-block btn-lg" type="submit">Anmelden</button></form>';
    $foot = registration_open() ? 'Noch kein Konto? <a href="' . e(url('register')) . '">Registrieren</a>' : '';
    auth_card('Willkommen zurück', 'Melde dich mit deiner E-Mail-Adresse an.', $body, $foot);
    break;

case 'register':
    if (!registration_open()) {
        flash('Die Registrierung ist derzeit geschlossen.', 'err');
        redirect(url('login'));
    }
    $first = (int)val('SELECT COUNT(*) FROM users') === 0;
    if ($first && !setup_key()) {
        auth_card('Garage einrichten', 'Bitte zuerst in der <code>config.php</code> einen <code>setup_key</code> eintragen (mindestens 16 zufällige Zeichen). Damit wird das erste Konto angelegt.', '');
        exit;
    }
    $d = ['name' => '', 'email' => ''];
    if (is_post()) {
        csrf_check();
        $d['name'] = trim((string)($_POST['name'] ?? ''));
        $d['email'] = mb_strtolower(trim((string)($_POST['email'] ?? '')));
        $pw = (string)($_POST['password'] ?? '');
        $err = null;
        if ($first && too_many_attempts()) $err = 'Zu viele Versuche. Bitte warte ein paar Minuten.';
        elseif ($first && !hash_equals((string)setup_key(), (string)($_POST['setup_key'] ?? ''))) {
            record_attempt();
            $err = 'Der Einrichtungsschlüssel stimmt nicht.';
        }
        elseif (!filter_var($d['email'], FILTER_VALIDATE_EMAIL)) $err = 'Bitte gib eine gültige E-Mail-Adresse an.';
        elseif ($p = password_problem($pw)) $err = $p;
        elseif ($pw !== (string)($_POST['password2'] ?? '')) $err = 'Die Passwörter stimmen nicht überein.';
        // Jede Registrierung zählt (gleich, ob es die Adresse gibt) – begrenzt auch Mails an bestehende Konten
        if (!$err && !$first) {
            if (too_many_attempts()) $err = 'Zu viele Versuche. Bitte warte ein paar Minuten.';
            else record_attempt();
        }
        $exists = !$err && val('SELECT id FROM users WHERE email = ?', [$d['email']]);
        // Ohne E-Mail-Bestätigung würde die Registrierung direkt anmelden – dann lässt sich „gibt es schon“ nicht verbergen
        if ($exists && !cfg('require_email_verification', true)) $err = 'Für diese E-Mail-Adresse gibt es schon ein Konto.';
        if ($err) {
            flash($err, 'err');
        } elseif ($exists) {
            // Gleiche Antwort wie bei einer neuen Registrierung, damit niemand testen kann, welche Adressen ein Konto haben
            password_hash($pw, PASSWORD_DEFAULT);
            $link = absolute_url(url('forgot'));
            send_mail($d['email'], 'Du hast schon ein Garage-Konto', "Hallo,\n\njemand (vermutlich du) wollte mit dieser Adresse ein neues Konto anlegen. Du hast aber schon eins.\n\nPasswort vergessen? Hier kannst du ein neues festlegen:\n$link\n\nWarst du das nicht? Dann kannst du diese E-Mail ignorieren.",
                mail_html('Du hast schon ein Konto', '<p>Jemand (vermutlich du) wollte mit dieser Adresse ein neues Konto anlegen. Du hast aber schon eins.</p><p style="color:#666">Warst du das nicht? Dann kannst du diese E-Mail ignorieren.</p>', 'Passwort vergessen?', $link));
            auth_card('Fast fertig', 'Wir haben dir eine E-Mail an <strong>' . e($d['email']) . '</strong> geschickt. Klicke auf den Link darin, um dein Konto zu aktivieren.', '<a class="btn btn-block" href="' . e(url('login')) . '">Zur Anmeldung</a>');
            exit;
        } else {
            $verified = $first || !cfg('require_email_verification', true);
            $id = insert('users', [
                'email' => $d['email'], 'name' => $d['name'] ?: null,
                'password_hash' => password_hash($pw, PASSWORD_DEFAULT),
                'is_admin' => $first ? 1 : 0,
                'verified_at' => $verified ? now() : null,
                'created_at' => now(),
            ]);
            $u = row('SELECT * FROM users WHERE id = ?', [$id]);
            if ($verified) {
                login_user($u, true);
                flash($first ? 'Willkommen! Dein Admin-Konto ist eingerichtet. Lege jetzt dein erstes Fahrzeug an.' : 'Willkommen in deiner Garage!');
                redirect(url($first ? 'vehicle_edit' : 'dashboard'));
            }
            send_verification($u);
            auth_card('Fast fertig', 'Wir haben dir eine E-Mail an <strong>' . e($d['email']) . '</strong> geschickt. Klicke auf den Link darin, um dein Konto zu aktivieren.', '<a class="btn btn-block" href="' . e(url('login')) . '">Zur Anmeldung</a>');
            exit;
        }
    }
    $body = form_open(url('register'))
        . ($first ? f_text('setup_key', 'Einrichtungsschlüssel', '', ['type' => 'password', 'autocomplete' => 'off', 'required' => true, 'hint' => '<code>setup_key</code> aus der config.php']) : '')
        . f_text('name', 'Name', $d['name'], ['autocomplete' => 'name', 'placeholder' => 'Wie sollen wir dich nennen?'])
        . f_text('email', 'E-Mail', $d['email'], ['type' => 'email', 'autocomplete' => 'email', 'required' => true])
        . f_text('password', 'Passwort', '', ['type' => 'password', 'autocomplete' => 'new-password', 'required' => true, 'hint' => 'Mindestens 10 Zeichen'])
        . f_text('password2', 'Passwort wiederholen', '', ['type' => 'password', 'autocomplete' => 'new-password', 'required' => true])
        . '<button class="btn btn-primary btn-block btn-lg" type="submit">Konto erstellen</button></form>';
    auth_card($first ? 'Garage einrichten' : 'Konto erstellen', $first ? 'Du bist der erste Nutzer – dein Konto wird zum Admin-Konto.' : 'Verwalte deine Fahrzeuge an einem Ort.', $body, 'Schon ein Konto? <a href="' . e(url('login')) . '">Anmelden</a>');
    break;

case 'verify':
    $u = row('SELECT * FROM users WHERE id = ?', [(int)($_GET['u'] ?? 0)]);
    $t = (string)($_GET['t'] ?? '');
    if ($u && $u['verify_token'] && $u['verify_expires'] > now() && hash_equals($u['verify_token'], hash('sha256', $t))) {
        update('users', ['verified_at' => now(), 'verify_token' => null, 'verify_expires' => null], 'id = ?', [$u['id']]);
        login_user($u, true);
        flash('Deine E-Mail-Adresse ist bestätigt. Willkommen!');
        redirect(url());
    }
    flash('Der Bestätigungslink ist ungültig oder abgelaufen. Melde dich an – dann schicken wir dir einen neuen.', 'err');
    redirect(url('login'));

case 'email_confirm':
    // Bestätigt eine neue E-Mail-Adresse (Link aus der Mail an die neue Adresse); meldet nicht an
    $u = row('SELECT * FROM users WHERE id = ?', [(int)($_GET['u'] ?? 0)]);
    $t = (string)($_GET['t'] ?? '');
    $ok = $u && $u['email_token'] && $u['pending_email'] && $u['email_token_expires'] > now() && hash_equals($u['email_token'], hash('sha256', $t));
    if ($ok && val('SELECT id FROM users WHERE email = ? AND id <> ?', [$u['pending_email'], $u['id']])) {
        flash('Diese E-Mail-Adresse wird inzwischen von einem anderen Konto verwendet.', 'err');
    } elseif ($ok) {
        update('users', ['email' => $u['pending_email'], 'pending_email' => null, 'email_token' => null, 'email_token_expires' => null], 'id = ?', [$u['id']]);
        flash('Deine neue E-Mail-Adresse ist bestätigt.');
    } else {
        flash('Der Bestätigungslink ist ungültig oder abgelaufen.', 'err');
    }
    redirect(current_user() ? url('settings') : url('login'));

case 'forgot':
    if (is_post()) {
        csrf_check();
        $email = mb_strtolower(trim((string)($_POST['email'] ?? '')));
        $u = row('SELECT * FROM users WHERE email = ?', [$email]);
        // Versuch zählt unabhängig davon, ob es das Konto gibt
        $limited = too_many_attempts();
        if (!$limited) record_attempt();
        if ($u && !$limited) {
            $token = bin2hex(random_bytes(24));
            update('users', ['reset_hash' => hash('sha256', $token), 'reset_expires' => gmdate('Y-m-d H:i:s', time() + 3600)], 'id = ?', [$u['id']]);
            $link = absolute_url(url('reset', ['u' => $u['id'], 't' => $token]));
            send_mail($u['email'], 'Passwort zurücksetzen', "Hallo,\n\nüber diesen Link kannst du ein neues Passwort festlegen (1 Stunde gültig):\n$link\n\nWenn du das nicht angefordert hast, ignoriere diese E-Mail einfach.",
                mail_html('Passwort zurücksetzen', '<p>Über den Button kannst du ein neues Passwort festlegen. Der Link ist eine Stunde gültig.</p><p style="color:#666">Wenn du das nicht angefordert hast, ignoriere diese E-Mail einfach.</p>', 'Neues Passwort festlegen', $link));
        }
        auth_card('E-Mail unterwegs', 'Falls ein Konto mit dieser Adresse existiert, haben wir dir einen Link zum Zurücksetzen geschickt.', '<a class="btn btn-block" href="' . e(url('login')) . '">Zur Anmeldung</a>');
        exit;
    }
    $body = form_open(url('forgot')) . f_text('email', 'E-Mail', '', ['type' => 'email', 'required' => true, 'autofocus' => true])
        . '<button class="btn btn-primary btn-block btn-lg" type="submit">Link anfordern</button></form>';
    auth_card('Passwort vergessen', 'Wir schicken dir einen Link, mit dem du ein neues Passwort festlegen kannst.', $body, '<a href="' . e(url('login')) . '">Zurück zur Anmeldung</a>');
    break;

case 'reset':
    $u = row('SELECT * FROM users WHERE id = ?', [(int)($_GET['u'] ?? 0)]);
    $t = (string)($_GET['t'] ?? '');
    $valid = $u && $u['reset_hash'] && $u['reset_expires'] > now() && hash_equals($u['reset_hash'], hash('sha256', $t));
    if (!$valid) {
        flash('Der Link ist ungültig oder abgelaufen.', 'err');
        redirect(url('forgot'));
    }
    if (is_post()) {
        csrf_check();
        $pw = (string)($_POST['password'] ?? '');
        if ($p = password_problem($pw)) flash($p, 'err');
        elseif ($pw !== (string)($_POST['password2'] ?? '')) flash('Die Passwörter stimmen nicht überein.', 'err');
        else {
            // Reset = Konto zurückholen: auch den API-Schlüssel widerrufen, falls ihn jemand Fremdes hat
            update('users', ['password_hash' => password_hash($pw, PASSWORD_DEFAULT), 'reset_hash' => null, 'reset_expires' => null, 'verified_at' => $u['verified_at'] ?: now(),
                'api_token_hash' => null, 'api_token_hint' => null], 'id = ?', [$u['id']]);
            invalidate_sessions((int)$u['id'], false);
            login_user(row('SELECT * FROM users WHERE id = ?', [$u['id']]), true);
            flash($u['api_token_hash'] ? 'Dein Passwort wurde geändert. Der API-Schlüssel wurde widerrufen – bitte unter Einstellungen neu erzeugen.' : 'Dein Passwort wurde geändert.');
            redirect(url());
        }
    }
    $body = form_open(url('reset', ['u' => $u['id'], 't' => $t]))
        . f_text('password', 'Neues Passwort', '', ['type' => 'password', 'autocomplete' => 'new-password', 'required' => true, 'hint' => 'Mindestens 10 Zeichen'])
        . f_text('password2', 'Passwort wiederholen', '', ['type' => 'password', 'autocomplete' => 'new-password', 'required' => true])
        . '<button class="btn btn-primary btn-block btn-lg" type="submit">Passwort speichern</button></form>';
    auth_card('Neues Passwort', 'Lege ein neues Passwort für <strong>' . e($u['email']) . '</strong> fest.', $body);
    break;
}
