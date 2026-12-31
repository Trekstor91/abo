<?php
// Gemeinsamer Start jeder Seite: Konfiguration, Fehlerbehandlung, Datenbank, Sitzung, Anmeldung.
declare(strict_types=1);

require __DIR__ . '/abo.php';
require __DIR__ . '/layout.php';

const APP_NAME = 'Meine Abos';
const SCHEMA_VERSION = 2;

ini_set('display_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);
date_default_timezone_set('Europe/Berlin');

set_error_handler(static function (int $level, string $message, string $file, int $line): bool {
    if (error_reporting() & $level) {
        throw new ErrorException($message, 0, $level, $file, $line);
    }
    return false;
});
set_exception_handler(static function (Throwable $e): void {
    error_log((string) $e);
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, "Fehler, siehe Fehlerprotokoll\n");
        exit(1);
    }
    http_response_code(500);
    echo '<!doctype html><html lang="de"><meta charset="utf-8"><title>Fehler</title>'
        . '<h1>Das hat nicht geklappt</h1><p>Auf dem Server ist ein Fehler aufgetreten. Versuche es in ein paar Minuten noch einmal.</p>';
    exit(1);
});
ob_start();

/** Die Datei schreibt setup.php; solange sie fehlt, führt jede Seite dorthin. */
function config_file(): string
{
    return getenv('ABO_CONFIG') ?: dirname(__DIR__) . '/config.php';
}

function installed(): bool
{
    return is_file(config_file());
}

function config(string $key): mixed
{
    static $config = null;
    $config ??= require config_file();
    return $config[$key] ?? throw new RuntimeException("config.php: Eintrag \"$key\" fehlt");
}

function connect(array $c): PDO
{
    return new PDO("mysql:host={$c['host']};dbname={$c['name']};charset=utf8mb4", $c['user'], $c['password'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::ATTR_TIMEOUT => 10,
    ]);
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $pdo = connect(config('db'));
        try {
            $version = (int) $pdo->query('SELECT MAX(version) FROM schema_version')->fetchColumn();
        } catch (PDOException $e) {
            if ($e->getCode() !== '42S02') { // Tabelle fehlt: Stand vor Version 2
                throw $e;
            }
            $version = 1;
        }
        if ($version < SCHEMA_VERSION) {
            install_schema($pdo);
        }
    }
    return $pdo;
}

/** Legt fehlende Tabellen und Spalten an. Die Nummer des Stands trägt schema.sql selbst als letzten Schritt ein. */
function install_schema(PDO $pdo): void
{
    foreach (preg_split('/;\R/', file_get_contents(__DIR__ . '/schema.sql')) as $sql) {
        if (trim($sql) !== '') {
            $pdo->exec($sql);
        }
    }
}

function query(string $sql, array $params = []): PDOStatement
{
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return $stmt;
}

function now(string $modify = 'now'): string
{
    return (new DateTimeImmutable($modify))->format('Y-m-d H:i:s');
}

function today(): DateTimeImmutable
{
    return new DateTimeImmutable('today');
}

function redirect(string $to): never
{
    header("Location: $to", true, 303);
    exit;
}

/** POST-Feld als Text; Arrays und fehlende Felder werden zu "". */
function post(string $key): string
{
    return is_string($_POST[$key] ?? null) ? $_POST[$key] : '';
}

function flash(string $message): void
{
    $_SESSION['flash'] = $message;
}

function csrf_token(): string
{
    return $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
}

/** True bei einem gültigen POST; bricht bei fehlendem oder falschem CSRF-Token ab. */
function is_post(): bool
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        return false;
    }
    if (!hash_equals(csrf_token(), post('csrf'))) {
        http_response_code(400);
        page_start('Seite abgelaufen');
        echo '<section class="narrow"><h1>Diese Seite ist abgelaufen</h1><p>Lade sie neu und sende das Formular noch einmal ab.</p></section>';
        page_end();
        exit;
    }
    return true;
}

/** Sitzungen hängen am Passwort: Wird es geändert, sind alle anderen Geräte abgemeldet. */
function login(array $user): void
{
    session_regenerate_id(true);
    $_SESSION['user_id'] = $user['id'];
    $_SESSION['auth'] = hash('sha256', $user['password_hash']);
}

function current_user(): ?array
{
    static $user = false;
    if ($user === false) {
        $user = null;
        if (isset($_SESSION['user_id'], $_SESSION['auth'])) {
            $row = query('SELECT * FROM users WHERE id = ?', [$_SESSION['user_id']])->fetch();
            if ($row && $row['password_hash'] !== null && hash_equals($_SESSION['auth'], hash('sha256', $row['password_hash']))) {
                $user = $row;
            }
        }
    }
    return $user;
}

function require_user(): array
{
    return current_user() ?? redirect('login.php');
}

/** @return list<array<string, mixed>> */
function user_abos(int $userId): array
{
    return query('SELECT * FROM subscriptions WHERE user_id = ? ORDER BY name', [$userId])->fetchAll();
}

/** Zählt einen Versuch und meldet, ob das Limit je Stunde überschritten ist. */
function rate_limited(string $bucket, int $limit): bool
{
    $hash = hash('sha256', $bucket);
    query('INSERT INTO attempts (bucket, created_at) VALUES (?, ?)', [$hash, now()]);
    $count = query('SELECT COUNT(*) FROM attempts WHERE bucket = ? AND created_at > ?', [$hash, now('-1 hour')])->fetchColumn();
    return $count > $limit;
}

function password_error(string $password, string $repeat): ?string
{
    // bcrypt wertet nur die ersten 72 Byte aus
    return match (true) {
        mb_strlen($password) < 10 => 'Das Passwort braucht mindestens 10 Zeichen.',
        strlen($password) > 72 => 'Das Passwort ist zu lang. Nimm höchstens 72 Zeichen.',
        $password !== $repeat => 'Die beiden Passwörter stimmen nicht überein.',
        default => null,
    };
}

/** Adresse der App; vor dem Setup aus der Anfrage abgeleitet. */
function base_url(): string
{
    if (installed()) {
        return config('base_url');
    }
    $scheme = ($_SERVER['HTTPS'] ?? 'off') !== 'off' || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https' ? 'https' : 'http';
    return "$scheme://{$_SERVER['HTTP_HOST']}" . rtrim(dirname($_SERVER['SCRIPT_NAME']), '/\\');
}

if (PHP_SAPI !== 'cli') {
    header("Content-Security-Policy: default-src 'self'; base-uri 'none'; form-action 'self'; frame-ancestors 'none'; object-src 'none'");
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
    $month = 30 * 24 * 3600;
    ini_set('session.gc_maxlifetime', (string) $month);
    session_start([
        'name' => 'abo',
        'cookie_lifetime' => $month,
        'cookie_httponly' => true,
        'cookie_samesite' => 'Lax',
        'cookie_secure' => str_starts_with(base_url(), 'https://'),
        'use_strict_mode' => true,
    ]);
    if (!installed() && basename($_SERVER['SCRIPT_NAME']) !== 'setup.php') {
        redirect('setup.php');
    }
}
