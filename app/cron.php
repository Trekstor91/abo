<?php
// Täglich aufrufen: cron.php?key=<cron_key aus config.php> oder "php cron.php" auf der Kommandozeile.
// Schickt Kündigungserinnerungen und räumt abgelaufene Daten auf.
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

$today = today();
$sent = $failed = 0;
foreach (query('SELECT * FROM users WHERE password_hash IS NOT NULL AND remind_days > 0')->fetchAll() as $user) {
    $lines = $done = [];
    foreach (user_abos($user['id']) as $abo) {
        $next = next_deadline($abo, $today);
        if (!$next || $next['deadline'] > $today->modify("+{$user['remind_days']} days")
            || $abo['reminded_for'] === $next['deadline']->format('Y-m-d')) {
            continue;
        }
        $lines[] = sprintf("%s: bis %s kündigen (%s), sonst verlängert sich der Vertrag am %s. Kosten: %s im Monat.",
            $abo['name'], date_de($next['deadline']), in_days($next['deadline'], $today), date_de($next['end']), euro(monthly_cents($abo)));
        $done[] = [$next['deadline']->format('Y-m-d'), $abo['id']];
    }
    if (!$lines) {
        continue;
    }
    try {
        send_mail($user['email'], count($lines) === 1 ? 'Eine Kündigungsfrist läuft bald ab' : count($lines) . ' Kündigungsfristen laufen bald ab',
            implode("\n\n", $lines) . "\n\nZu deinen Abos: " . config('base_url')
            . "\n\nErinnerungen kannst du unter \"Konto\" ändern oder abschalten.\n");
    } catch (PHPMailer\PHPMailer\Exception $e) {
        error_log((string) $e);
        $failed++; // reminded_for bleibt leer, der nächste Lauf versucht es erneut
        continue;
    }
    foreach ($done as $params) {
        query('UPDATE subscriptions SET reminded_for = ? WHERE id = ?', $params);
    }
    $sent++;
}
if ($failed) {
    http_response_code(500);
}
echo "Gesendet: $sent, fehlgeschlagen: $failed\n";
exit($failed ? 1 : 0);
