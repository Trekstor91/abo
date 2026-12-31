<?php
// Täglich aufrufen: cron.php?key=<cron_key aus config.php> oder "php cron.php" auf der Kommandozeile.
// Erinnert an Kündigungsfristen und Preiserhöhungen und räumt abgelaufene Daten auf.
declare(strict_types=1);
require __DIR__ . '/inc/boot.php';
require __DIR__ . '/inc/mail.php';

header('Content-Type: text/plain; charset=utf-8');
if (PHP_SAPI !== 'cli') {
    $key = config('cron_key');
    if (strlen($key) < 32 || !hash_equals($key, is_string($_GET['key'] ?? null) ? $_GET['key'] : '')) {
        http_response_code(403);
        exit("Kein Zugriff\n");
    }
    session_write_close();
}
if (!query("SELECT GET_LOCK(CONCAT(DATABASE(), '.abo-cron'), 0)")->fetchColumn()) {
    exit("Läuft bereits\n");
}

query('DELETE FROM tokens WHERE expires_at < ?', [now()]);
query('DELETE FROM attempts WHERE created_at < ?', [now('-1 day')]);
query('DELETE FROM users WHERE password_hash IS NULL AND created_at < ?', [now('-7 days')]);

const TRIAL_REMIND_DAYS = 3; // Probezeiten sind kurz, 14 Tage vorher wäre oft schon am ersten Tag

$today = today();
$sent = $failed = 0;
foreach (query('SELECT * FROM users WHERE password_hash IS NOT NULL AND remind_days > 0')->fetchAll() as $user) {
    $lines = $done = [];
    foreach (user_abos($user['id']) as $abo) {
        $abo['name'] .= $abo['person'] !== '' ? " (für {$abo['person']})" : '';
        $next = next_deadline($abo, $today);
        $days = $abo['contract'] === 'trial' ? min(TRIAL_REMIND_DAYS, $user['remind_days']) : $user['remind_days'];
        if ($next && $next['deadline'] <= $today->modify("+$days days") && $abo['reminded_for'] !== $next['deadline']->format('Y-m-d')) {
            $lines[] = sprintf('%s: bis %s kündigen (%s), %s.',
                $abo['name'], date_de($next['deadline']), in_days($next['deadline'], $today), deadline_consequence($abo, $next['end']));
            $done[] = ['reminded_for', $next['deadline']->format('Y-m-d'), $abo['id']];
        }
        if (is_active($abo, $today) && price_rises($abo, $today, $today->modify("+{$user['remind_days']} days"))
            && $abo['price_reminded_for'] !== $abo['new_price_from']) {
            $lines[] = sprintf('%s: wird am %s teurer, %s statt %s (%s). Das sind %s mehr im Jahr.',
                $abo['name'], date_de(new DateTimeImmutable($abo['new_price_from'])), euro($abo['new_price_cents']), euro($abo['price_cents']),
                INTERVALS[$abo['billing_interval']], euro(yearly_increase($abo)));
            $done[] = ['price_reminded_for', $abo['new_price_from'], $abo['id']];
        }
    }
    if (!$lines) {
        continue;
    }
    try {
        send_mail($user['email'], count($lines) === 1 ? 'Ein Hinweis zu deinen Abos' : count($lines) . ' Hinweise zu deinen Abos',
            implode("\n\n", $lines) . "\n\nZu deinen Abos: " . config('base_url')
            . "\n\nErinnerungen kannst du unter \"Konto\" ändern oder abschalten.\n");
    } catch (PHPMailer\PHPMailer\Exception $e) {
        error_log((string) $e);
        $failed++; // nichts wird als erledigt vermerkt, der nächste Lauf versucht es erneut
        continue;
    }
    foreach ($done as [$column, $date, $id]) {
        query("UPDATE subscriptions SET $column = ? WHERE id = ?", [$date, $id]);
    }
    $sent++;
}
if ($failed) {
    http_response_code(500);
}
echo "Gesendet: $sent, fehlgeschlagen: $failed\n";
exit($failed ? 1 : 0);
