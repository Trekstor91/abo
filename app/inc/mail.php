<?php
declare(strict_types=1);

require __DIR__ . '/phpmailer/Exception.php';
require __DIR__ . '/phpmailer/PHPMailer.php';
require __DIR__ . '/phpmailer/SMTP.php';

/** Sendet eine Text-Mail über SMTP; wirft bei einem Fehler eine Exception. $c nur im Setup angeben. */
function send_mail(string $to, string $subject, string $text, ?array $c = null): void
{
    $c ??= config('smtp');
    $mail = new PHPMailer\PHPMailer\PHPMailer(true);
    $mail->isSMTP();
    $mail->Host = $c['host'];
    $mail->Port = $c['port'];
    $mail->SMTPAuth = $c['user'] !== '';
    $mail->Username = $c['user'];
    $mail->Password = $c['password'];
    // Verschlüsselung ist Pflicht; nur ein lokaler Testserver darf darauf verzichten.
    if ($c['host'] === '127.0.0.1') {
        $mail->SMTPAutoTLS = false;
    } else {
        $mail->SMTPSecure = $c['port'] === 465 ? $mail::ENCRYPTION_SMTPS : $mail::ENCRYPTION_STARTTLS;
    }
    $mail->Timeout = 15;
    $mail->CharSet = 'UTF-8';
    $mail->setFrom($c['from'], APP_NAME);
    $mail->addAddress($to);
    $mail->Subject = $subject;
    $mail->Body = $text;
    $mail->send();
}

/** Schickt den Link, mit dem man ein Passwort festlegt (Registrierung und Passwort vergessen). */
function send_password_link(int $userId, string $email, string $subject, string $intro): void
{
    $token = bin2hex(random_bytes(32));
    query('INSERT INTO tokens (token_hash, user_id, expires_at) VALUES (?, ?, ?)',
        [hash('sha256', $token), $userId, now('+2 hours')]);
    send_mail($email, $subject, "$intro\n\n" . config('base_url') . "/passwort-neu.php?token=$token\n\n"
        . "Der Link gilt 2 Stunden. Wenn du das nicht angefordert hast, kannst du diese E-Mail ignorieren.\n");
}

/**
 * Gemeinsamer Ablauf für Registrierung und "Passwort vergessen". Die Seite zeigt in jedem Fall dieselbe
 * Antwort, damit niemand herausfinden kann, welche Adressen ein Konto haben.
 *
 * @return string|null Fehlermeldung
 */
function request_link(string $email, bool $register): ?string
{
    $email = mb_strtolower(trim($email));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) {
        return 'Gib eine gültige E-Mail-Adresse ein.';
    }
    if (rate_limited('mail-ip ' . $_SERVER['REMOTE_ADDR'], 10) || rate_limited("mail $email", 3)) {
        return 'Zu viele Anfragen. Versuche es in einer Stunde noch einmal.';
    }
    if ($register) {
        query('INSERT IGNORE INTO users (email, created_at) VALUES (?, ?)', [$email, now()]);
    }
    $user = query('SELECT * FROM users WHERE email = ?', [$email])->fetch();
    try {
        if (!$user) {
            send_mail($email, 'Kein Konto bei ' . APP_NAME, "Für diese E-Mail-Adresse gibt es kein Konto bei " . APP_NAME . ".\n\n"
                . "Du kannst dir hier eines anlegen:\n" . config('base_url') . "/registrieren.php\n\n"
                . "Wenn du das nicht angefordert hast, kannst du diese E-Mail ignorieren.\n");
        } elseif ($user['password_hash'] === null) {
            send_password_link($user['id'], $email, 'Konto bei ' . APP_NAME . ' bestätigen',
                "Willkommen bei " . APP_NAME . ".\n\nLege hier dein Passwort fest, dann ist dein Konto fertig:");
        } else {
            send_password_link($user['id'], $email, 'Neues Passwort für ' . APP_NAME,
                ($register ? "Du hast schon ein Konto bei " . APP_NAME . " und kannst dich einfach anmelden.\n\nFalls du dein Passwort vergessen hast, lege" : 'Lege')
                . " hier ein neues fest:");
        }
    } catch (PHPMailer\PHPMailer\Exception $e) {
        error_log((string) $e);
        return 'Die E-Mail konnte nicht gesendet werden. Versuche es später noch einmal.';
    }
    return null;
}
