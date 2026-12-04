<?php
declare(strict_types=1);

$u = current_user();
$newToken = null;

// Sicherung herunterladen (nur Admin – enthält die Daten aller Konten)
if (!is_post() && isset($_GET['backup']) && $u['is_admin']) {
    $path = backup_path((string)$_GET['backup']);
    if (!$path) not_found();
    session_write_close();
    header('Content-Type: application/zip');
    header('Content-Disposition: attachment; filename="' . basename($path) . '"');
    header('Content-Length: ' . filesize($path));
    readfile($path);
    exit;
}

if (is_post()) {
    csrf_check();
    $do = $_POST['do'] ?? '';
    switch ($do) {
        case 'profile':
            $email = mb_strtolower(trim((string)$_POST['email']));
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) { flash('Ungültige E-Mail-Adresse.', 'err'); break; }
            update('users', ['name' => str_or_null($_POST['name'], 120)], 'id = ?', [$u['id']]);
            if ($email === $u['email']) { flash('Profil gespeichert.'); break; }
            // Neue Anmeldeadresse nur mit Passwort und erst nach Bestätigung über einen Link an die neue Adresse
            if (!confirm_password($u, (string)($_POST['current'] ?? ''), 'Zum Ändern der E-Mail-Adresse bitte dein aktuelles Passwort angeben.')) break;
            if (val('SELECT id FROM users WHERE email = ? AND id <> ?', [$email, $u['id']])) { flash('Diese E-Mail-Adresse wird schon verwendet.', 'err'); break; }
            $token = bin2hex(random_bytes(24));
            update('users', ['pending_email' => $email, 'email_token' => hash('sha256', $token), 'email_token_expires' => gmdate('Y-m-d H:i:s', time() + 86400)], 'id = ?', [$u['id']]);
            $link = absolute_url(url('email_confirm', ['u' => $u['id'], 't' => $token]));
            send_mail($email, 'Neue E-Mail-Adresse bestätigen', "Hallo,

bitte bestätige deine neue E-Mail-Adresse für Garage (24 Stunden gültig):
$link
",
                mail_html('Neue E-Mail-Adresse bestätigen', '<p>Mit dem Button wird diese Adresse deine neue Anmeldeadresse. Der Link ist 24 Stunden gültig.</p>', 'Adresse bestätigen', $link));
            send_mail($u['email'], 'Deine E-Mail-Adresse soll geändert werden', "Hallo,

für dein Garage-Konto wurde eine Änderung der E-Mail-Adresse auf $email angefordert. Sie wird erst wirksam, wenn sie über den Link an die neue Adresse bestätigt wird.

Warst du das nicht? Dann ändere bitte sofort dein Passwort.",
                mail_html('E-Mail-Adresse soll geändert werden', '<p>Für dein Konto wurde eine Änderung der Anmeldeadresse auf <strong>' . e($email) . '</strong> angefordert. Sie wird erst wirksam, wenn sie über den Link an die neue Adresse bestätigt wird.</p><p>Warst du das nicht? Dann ändere bitte sofort dein Passwort.</p>'));
            flash('Wir haben einen Bestätigungslink an ' . $email . ' geschickt. Bis dahin bleibt die bisherige Adresse aktiv.');
            break;
        case 'password':
            if (!confirm_password($u, (string)($_POST['current'] ?? ''), 'Das aktuelle Passwort stimmt nicht.')) break;
            if ($p = password_problem((string)$_POST['password'])) { flash($p, 'err'); break; }
            if ($_POST['password'] !== $_POST['password2']) { flash('Die Passwörter stimmen nicht überein.', 'err'); break; }
            update('users', ['password_hash' => password_hash((string)$_POST['password'], PASSWORD_DEFAULT)], 'id = ?', [$u['id']]);
            invalidate_sessions((int)$u['id'], true);
            flash('Passwort geändert. Andere Geräte wurden abgemeldet.');
            break;
        case 'theme':
            $t = in_array($_POST['theme'] ?? '', ['system', 'light', 'dark'], true) ? $_POST['theme'] : 'system';
            update('users', ['theme' => $t], 'id = ?', [$u['id']]);
            flash('Design gespeichert.');
            break;
        case 'notify':
            update('users', ['notify_email' => (int)!empty($_POST['notify_email'])], 'id = ?', [$u['id']]);
            flash('Gespeichert.');
            break;
        case 'testmail':
            $ok = send_mail($u['email'], 'Testnachricht von Garage', "Hallo,\n\ndas ist eine Testnachricht. Der E-Mail-Versand funktioniert.", mail_html('Alles klar!', '<p>Der E-Mail-Versand deiner Garage funktioniert.</p>'));
            flash($ok ? 'Test-E-Mail verschickt an ' . $u['email'] . '.' : 'Der Versand ist fehlgeschlagen (Details in data/mail.log).', $ok ? 'ok' : 'err');
            break;
        case 'token':
            $newToken = 'gar_' . bin2hex(random_bytes(20));
            update('users', ['api_token_hash' => hash('sha256', $newToken), 'api_token_hint' => substr($newToken, -6)], 'id = ?', [$u['id']]);
            $_SESSION['new_token'] = $newToken;
            flash('Neuer API-Schlüssel erstellt. Er wird nur einmal angezeigt.');
            redirect(url('settings', ['s' => 'api']));
        case 'token_revoke':
            update('users', ['api_token_hash' => null, 'api_token_hint' => null], 'id = ?', [$u['id']]);
            flash('API-Schlüssel widerrufen.');
            break;
        case 'backup_now':
            if ($u['is_admin']) {
                try {
                    $b = backup_create();
                    flash('Sicherung erstellt (' . fmt_bytes((int)$b['size']) . ', ' . $b['files'] . ' Dateien).');
                } catch (Throwable $e) {
                    flash('Sicherung fehlgeschlagen: ' . $e->getMessage(), 'err');
                }
                redirect(url('settings') . '#sicherung');
            }
            break;
        case 'registration':
            if ($u['is_admin']) { setting_set('registration_open', !empty($_POST['open']) ? '1' : '0'); flash('Gespeichert.'); }
            break;
        case 'delete_account':
            if (!confirm_password($u, (string)($_POST['current'] ?? ''), 'Das Passwort stimmt nicht.')) break;
            delete_user_files();
            // Ohne Fremdschlüssel auf users: Dokumente ohne Fahrzeug, Protokoll, Abgleich-Zeitstempel
            q('DELETE FROM documents WHERE user_id = ? AND vehicle_id IS NULL', [$u['id']]);
            q('DELETE FROM sync_log WHERE user_id = ?', [$u['id']]);
            q('DELETE FROM settings WHERE k = ?', ['skoda_last_' . $u['id']]);
            q('DELETE FROM users WHERE id = ?', [$u['id']]);
            logout_user();
            flash('Dein Konto wurde gelöscht.');
            redirect(url('login'));
    }
    redirect(url('settings', ['s' => $_GET['s'] ?? '']));
}

$newToken = $_SESSION['new_token'] ?? null;
unset($_SESSION['new_token']);
$section = $_GET['s'] ?? '';
$base = rtrim(absolute_url(rtrim((string)cfg('base_url'), '/') . '/'), '/');

page_header('Einstellungen', ['nav' => 'settings', 'back' => url('more')]);
?>
<div class="grid grid-2">
<div>
  <div class="card">
    <h2 class="mb">Profil</h2>
    <form method="post" action="<?= e(url('settings')) ?>" class="form"><?= csrf_field() ?><input type="hidden" name="do" value="profile">
      <?= f_text('name', 'Name', $u['name'], ['autocomplete' => 'name']) ?>
      <?= f_text('email', 'E-Mail (Anmeldung)', $u['email'], ['type' => 'email', 'required' => true]) ?>
      <?php if ($u['pending_email'] && $u['email_token_expires'] > now()): ?><p class="muted small">Wartet auf Bestätigung: <?= e($u['pending_email']) ?></p><?php endif; ?>
      <?= f_text('current', 'Aktuelles Passwort', '', ['type' => 'password', 'autocomplete' => 'current-password', 'hint' => 'Nur nötig, wenn du die E-Mail-Adresse änderst.']) ?>
      <div class="form-actions"><button class="btn btn-primary" type="submit">Speichern</button></div>
    </form>
  </div>

  <div class="card">
    <h2 class="mb">Design</h2>
    <form method="post" action="<?= e(url('settings')) ?>" class="form"><?= csrf_field() ?><input type="hidden" name="do" value="theme">
      <div class="seg" style="width:100%">
        <?php foreach (['system' => ['Automatisch', 'monitor'], 'light' => ['Hell', 'sun'], 'dark' => ['Dunkel', 'moon']] as $k => [$l, $ic]): ?>
          <label style="flex:1"><input type="radio" name="theme" value="<?= $k ?>" hidden<?= $u['theme'] === $k ? ' checked' : '' ?> onchange="this.form.querySelectorAll('.seg-btn').forEach(b=>b.classList.toggle('on',b.previousElementSibling.checked));this.form.submit()"><span class="seg-btn<?= $u['theme'] === $k ? ' on' : '' ?>" style="width:100%;justify-content:center"><?= icon($ic) ?><?= $l ?></span></label>
        <?php endforeach; ?>
      </div>
    </form>
  </div>

  <div class="card">
    <h2 class="mb">Benachrichtigungen</h2>
    <form method="post" action="<?= e(url('settings')) ?>"><?= csrf_field() ?><input type="hidden" name="do" value="notify">
      <?= f_toggle('notify_email', 'E-Mail bei fälligen Fristen', (bool)$u['notify_email'], 'Einmal pro Frist, wenn sie in den Vorlauf kommt, und wenn sie überfällig wird.') ?>
      <div class="form-actions"><button class="btn btn-ghost" type="submit" formaction="<?= e(url('settings')) ?>" name="do" value="testmail">Test-E-Mail</button><button class="btn btn-primary" type="submit">Speichern</button></div>
    </form>
    <p class="muted small mt">Voraussetzung: ein täglicher Cronjob auf dem Webspace (siehe README).</p>
  </div>

  <div class="card">
    <h2 class="mb">Passwort ändern</h2>
    <form method="post" action="<?= e(url('settings')) ?>" class="form"><?= csrf_field() ?><input type="hidden" name="do" value="password">
      <?= f_text('current', 'Aktuelles Passwort', '', ['type' => 'password', 'autocomplete' => 'current-password', 'required' => true]) ?>
      <?= f_text('password', 'Neues Passwort', '', ['type' => 'password', 'autocomplete' => 'new-password', 'required' => true, 'hint' => 'Mindestens 10 Zeichen']) ?>
      <?= f_text('password2', 'Wiederholen', '', ['type' => 'password', 'autocomplete' => 'new-password', 'required' => true]) ?>
      <div class="form-actions"><button class="btn btn-primary" type="submit">Ändern</button></div>
    </form>
  </div>
</div>

<div>
  <div class="card flush settings-nav" id="daten">
    <h2 style="padding:18px 18px 4px">Daten</h2>
    <ul class="list">
      <li><a class="list-item" href="<?= e(url('import')) ?>"><span class="li-ic c-teal"><?= icon('refresh') ?></span><span class="li-main"><span class="li-title">Import &amp; Abgleich</span><span class="li-sub">Spritmonitor, MySkoda, CSV</span></span><?= icon('chevron-right', 'li-chev') ?></a></li>
      <li><a class="list-item" href="<?= e(url('export', ['what' => 'all'])) ?>"><span class="li-ic c-sky"><?= icon('download') ?></span><span class="li-main"><span class="li-title">Daten exportieren</span><span class="li-sub">Alle Einträge als CSV (ZIP)</span></span><?= icon('chevron-right', 'li-chev') ?></a></li>
    </ul>
  </div>

  <div class="card" id="api">
    <h2 class="mb">API-Schlüssel</h2>
    <p class="muted small">Für den automatischen MySkoda-Abgleich, das Home-Dashboard oder eigene Skripte.</p>
    <?php if ($newToken): ?>
      <div class="banner warn mb"><?= icon('key') ?><p>Kopiere den Schlüssel jetzt – er wird nicht noch einmal angezeigt.</p></div>
      <div class="token mb"><span><?= e($newToken) ?></span><button class="icon-btn" type="button" data-copy="<?= e($newToken) ?>" aria-label="Kopieren"><?= icon('copy') ?></button></div>
    <?php elseif ($u['api_token_hint']): ?>
      <div class="token mb"><span>gar_••••••••••••<?= e($u['api_token_hint']) ?></span><?= icon('lock') ?></div>
    <?php endif; ?>
    <div class="row wrap">
      <form method="post" action="<?= e(url('settings')) ?>" class="inline"><?= csrf_field() ?><input type="hidden" name="do" value="token"><button class="btn" type="submit"><?= icon('key') ?> <?= $u['api_token_hint'] ? 'Neu erzeugen' : 'Schlüssel erzeugen' ?></button></form>
      <?php if ($u['api_token_hint']): ?><form method="post" action="<?= e(url('settings')) ?>" class="inline" data-confirm="Schlüssel widerrufen? Verbundene Dienste funktionieren dann nicht mehr."><?= csrf_field() ?><input type="hidden" name="do" value="token_revoke"><button class="btn btn-ghost btn-danger" type="submit">Widerrufen</button></form><?php endif; ?>
    </div>
    <dl class="kv mt small">
      <dt>API-Adresse</dt><dd><code><?= e($base) ?>/api.php</code></dd>
    </dl>
  </div>

  <?php if ($u['is_admin']): $backups = backup_list(); $last = $backups[0] ?? null; ?>
  <div class="card flush" id="sicherung">
    <div class="card-head"><h2>Datensicherung</h2>
      <form method="post" action="<?= e(url('settings')) ?>" class="inline"><?= csrf_field() ?><input type="hidden" name="do" value="backup_now"><button class="btn btn-sm" type="submit"><?= icon('archive') ?> Jetzt sichern</button></form>
    </div>
    <p class="muted small" style="padding:0 18px">Täglich automatisch über den Cronjob: Datenbank und alle Belege, Dokumente und Fotos als ZIP. Die letzten <?= max(1, (int)cfg('backup_keep', 14)) ?> Sicherungen bleiben erhalten.</p>
    <?php if ($last && $last['time'] < time() - 2 * 86400): ?>
      <div class="banner warn" style="margin:0 18px 12px"><?= icon('alert') ?><p>Die letzte Sicherung ist <?= e(rel_days(date('Y-m-d', $last['time']))) ?> entstanden – läuft der tägliche Cronjob?</p></div>
    <?php endif; ?>
    <?php if ($backups): ?>
      <ul class="list">
        <?php foreach (array_slice($backups, 0, 5) as $b): ?>
          <li><a class="list-item" href="<?= e(url('settings', ['backup' => $b['name']])) ?>" download><span class="li-ic c-slate"><?= icon('archive') ?></span>
            <span class="li-main"><span class="li-title"><?= e(date('d.m.Y, H:i', $b['time'])) ?> Uhr</span><span class="li-sub"><?= e(fmt_bytes((int)$b['size'])) ?></span></span><?= icon('download', 'li-chev') ?></a></li>
        <?php endforeach; ?>
      </ul>
      <?php if (count($backups) > 5): ?><p class="muted xs" style="padding:0 18px 14px">+ <?= count($backups) - 5 ?> ältere auf dem Webspace unter <code>data/backups</code></p><?php endif; ?>
    <?php else: ?>
      <p class="muted small" style="padding:0 18px 18px">Noch keine Sicherung vorhanden.</p>
    <?php endif; ?>
  </div>

  <div class="card">
    <h2 class="mb">Administration</h2>
    <form method="post" action="<?= e(url('settings')) ?>"><?= csrf_field() ?><input type="hidden" name="do" value="registration">
      <?= f_toggle('open', 'Registrierung offen', setting_get('registration_open', '0') === '1', 'Andere können sich selbst ein Konto anlegen (z. B. Partnerin/Partner). Danach am besten wieder schließen.') ?>
      <div class="form-actions"><button class="btn btn-primary" type="submit">Speichern</button></div>
    </form>
    <div class="mt">
      <div class="label mb">Konten</div>
      <?php foreach (rows('SELECT email, name, is_admin, last_login FROM users ORDER BY id') as $x): ?>
        <div class="stat-line"><span><?= e($x['name'] ?: $x['email']) ?> <?= $x['is_admin'] ? '<span class="pill pill-accent">Admin</span>' : '' ?></span><span class="muted small"><?= $x['last_login'] ? fmt_date($x['last_login']) : '–' ?></span></div>
      <?php endforeach; ?>
    </div>
  </div>
  <?php endif; ?>

  <div class="card">
    <h2 class="mb">Konto löschen</h2>
    <p class="muted small">Löscht dein Konto mit allen Fahrzeugen, Einträgen und Dokumenten endgültig.</p>
    <form method="post" action="<?= e(url('settings')) ?>" class="form" data-confirm="Konto und alle Daten endgültig löschen?"><?= csrf_field() ?><input type="hidden" name="do" value="delete_account">
      <?= f_text('current', 'Passwort zur Bestätigung', '', ['type' => 'password', 'required' => true, 'autocomplete' => 'current-password']) ?>
      <div class="form-actions"><button class="btn btn-ghost btn-danger" type="submit"><?= icon('trash') ?> Konto löschen</button></div>
    </form>
  </div>
</div>
</div>
<?php page_footer();
