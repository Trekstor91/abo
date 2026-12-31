<?php
// Kompletter Ablauf über HTTP mit echter MariaDB und Test-Mailserver.
// Braucht eine leere Testdatenbank: TEST_DB_NAME, TEST_DB_USER, TEST_DB_PASSWORD (Server 127.0.0.1:3306).
declare(strict_types=1);

require __DIR__ . '/lib.php';

$dbName = getenv('TEST_DB_NAME') ?: '';
if ($dbName === '') {
    if (getenv('CI')) {
        fwrite(STDERR, "TEST_DB_NAME fehlt\n");
        exit(1);
    }
    echo "ÜBERSPRUNGEN: TEST_DB_NAME ist nicht gesetzt\n";
    exit(0);
}
date_default_timezone_set('Europe/Berlin');
$db = new PDO("mysql:host=127.0.0.1;dbname=$dbName", getenv('TEST_DB_USER'), getenv('TEST_DB_PASSWORD'));
if ($db->query('SHOW TABLES')->fetchAll()) {
    fwrite(STDERR, "Die Testdatenbank \"$dbName\" ist nicht leer\n");
    exit(1);
}

$dir = sys_get_temp_dir() . '/abo-test-' . bin2hex(random_bytes(4));
mkdir("$dir/mail", 0700, true);

function free_port(): int
{
    $socket = stream_socket_server('tcp://127.0.0.1:0');
    return (int) explode(':', stream_socket_get_name($socket, false))[1];
}

function start(array $command, array $env): mixed
{
    global $dir;
    return proc_open($command, [['file', '/dev/null', 'r'], ['file', "$dir/log", 'a'], ['file', "$dir/log", 'a']], $pipes, null, $env + getenv());
}

$port = free_port();
$smtpPort = free_port();
$base = "http://127.0.0.1:$port";
$processes = [
    start([PHP_BINARY, '-S', "127.0.0.1:$port", '-t', dirname(__DIR__) . '/app'], ['ABO_CONFIG' => "$dir/config.php"]),
    start([PHP_BINARY, __DIR__ . '/smtp_sink.php', (string) $smtpPort, "$dir/mail"], []),
];
register_shutdown_function(static function () use ($processes, $dir, $db): void {
    array_map(proc_terminate(...), $processes);
    $db->exec('DROP TABLE IF EXISTS attempts, tokens, subscriptions, users, schema_version');
    $log = (string) file_get_contents("$dir/log");
    if (preg_match('/PHP (Warning|Fatal|Notice|Deprecated).*|Exception.*/', $log, $m)) {
        fwrite(STDERR, "Fehlerprotokoll: $m[0]\n");
    }
    array_map(unlink(...), [...glob("$dir/mail/*"), ...array_filter(glob("$dir/*"), is_file(...))]);
    rmdir("$dir/mail");
    rmdir($dir);
});
foreach ([$port, $smtpPort] as $p) {
    for ($i = 0; !($socket = @fsockopen('127.0.0.1', $p)); $i++) {
        same(true, $i < 100, "Server auf Port $p startet");
        usleep(50000);
    }
    fclose($socket);
}

/** Ein Browser mit eigenen Cookies. */
final class Browser
{
    private CurlHandle $curl;
    public string $body = '';
    public int $status = 0;
    public string $url = '';

    public function __construct(private string $base)
    {
        $this->curl = curl_init();
        curl_setopt_array($this->curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_COOKIEFILE => '', CURLOPT_FOLLOWLOCATION => true, CURLOPT_PROXY => '', CURLOPT_TIMEOUT => 20]);
    }

    public function get(string $path): self
    {
        curl_setopt_array($this->curl, [CURLOPT_HTTPGET => true, CURLOPT_URL => str_starts_with($path, 'http') ? $path : "$this->base/$path"]);
        return $this->run();
    }

    /** Lädt die Seite, übernimmt das CSRF-Token und sendet das Formular ab. */
    public function post(string $path, array $fields): self
    {
        $this->get($path);
        preg_match('/name="csrf" value="(\w+)"/', $this->body, $m);
        return $this->postRaw($path, $fields + ['csrf' => $m[1] ?? '']);
    }

    public function postRaw(string $path, array $fields): self
    {
        curl_setopt_array($this->curl, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query($fields), CURLOPT_URL => str_starts_with($path, 'http') ? $path : "$this->base/$path"]);
        return $this->run();
    }

    private function run(): self
    {
        $this->body = (string) curl_exec($this->curl);
        $this->status = curl_getinfo($this->curl, CURLINFO_RESPONSE_CODE);
        $this->url = basename(parse_url(curl_getinfo($this->curl, CURLINFO_EFFECTIVE_URL), PHP_URL_PATH));
        return $this;
    }

    public function shows(string $text, string $what): self
    {
        if (!str_contains(html_entity_decode($this->body), $text) && !str_contains(html_entity_decode(strip_tags($this->body)), $text)) {
            same($text, trim(preg_replace('/\s+/', ' ', strip_tags($this->body))), $what);
        }
        return $this;
    }
}

function mails(): array
{
    global $dir;
    return array_map(static function (string $file): string {
        $mail = (string) file_get_contents($file);
        return str_contains($mail, 'quoted-printable') ? quoted_printable_decode($mail) : $mail;
    }, glob("$dir/mail/*.eml"));
}

function last_link(): string
{
    preg_match('#http\S+passwort-neu\.php\?token=\w+#', mails()[count(mails()) - 1], $m);
    return $m[0];
}

// --- Setup
$anna = new Browser($base);
$anna->get('konto.php');
same('setup.php', $anna->url, 'ohne config.php führt jede Seite zum Setup');
$setup = ['base_url' => $base, 'db_host' => '127.0.0.1', 'db_name' => $dbName, 'db_user' => getenv('TEST_DB_USER'), 'db_password' => 'falsch',
    'smtp_host' => '127.0.0.1', 'smtp_port' => $smtpPort, 'smtp_user' => 'falsch', 'smtp_password' => "p'\"\\\$x", 'smtp_from' => 'app@example.org',
    'email' => 'Anna@Example.org', 'password' => 'anna-passwort', 'repeat' => 'anna-passwort'];
$anna->post('setup.php', $setup)->shows('Die Datenbank meldet', 'falsches Datenbank-Passwort');
$setup['db_password'] = getenv('TEST_DB_PASSWORD');
$anna->post('setup.php', $setup)->shows('Die Test-E-Mail konnte nicht gesendet werden', 'falsches Postfach-Passwort');
same(false, is_file("$dir/config.php"), 'bei Fehlern keine config.php');
$setup['smtp_user'] = 'postfach';
$anna->post('setup.php', $setup)->shows('Alles eingerichtet', 'Setup klappt');
$config = require "$dir/config.php";
same("p'\"\\\$x", $config['smtp']['password'], 'Sonderzeichen im Passwort bleiben erhalten');
same(1, count(mails()), 'Test-Mail kommt an');
same('login.php', (new Browser($base))->get('setup.php')->get('konto.php')->url, 'Setup ist danach gesperrt');
$anna->get('setup.php')->shows('Trag dein erstes Abo ein', 'nach dem Setup angemeldet, leere Übersicht');

// --- Abos
$today = new DateTimeImmutable('today');
$abo = ['name' => '<b>Gym</b>', 'price' => '99,00', 'billing_interval' => 'm12', 'first_payment' => $today->modify('+3 days')->format('Y-m-d'),
    'category' => 'sport', 'payment_method' => 'lastschrift', 'person' => 'Mia', 'contract' => 'fixed', 'term_end' => $today->modify('+20 days')->format('Y-m-d'),
    'renew_months' => '12', 'notice_count' => '10', 'notice_unit' => 'day', 'note' => ''];
$anna->post('abo.php', ['price' => 'x'] + $abo)->shows('Noch nicht gespeichert', 'ungültiger Preis');
$anna->shows('value="<b>Gym</b>"', 'Eingaben bleiben stehen');
$anna->post('abo.php', $abo)->shows("Deine Abos kosten 99,00\u{00A0}€ im Jahr", 'Jahreskosten')->shows("im Schnitt 8,25\u{00A0}€ im Monat", 'Monatskosten')->shows('für Mia', 'Person')->shows('Bald entscheiden', 'nahe Frist')->shows('in 10 Tagen', 'Tage bis zur Frist');
same(false, str_contains($anna->body, '<b>Gym'), 'Namen werden maskiert');
$anna->get('kosten.php')->shows('Sport und Gesundheit', 'Kostenseite')->shows('Nach Person', 'Kosten nach Person');
$anna->get('kalender.php?monat=' . $today->modify('+3 days')->format('Y-m'))->shows('Lastschrift', 'Kalenderseite');
same(200, $anna->get('kalender.php?monat[]=x')->status, 'Unsinn in der Adresse stört nicht');
$anna->get('konto.php')->shows('anna@example.org', 'Kontoseite');
$id = $db->query('SELECT id FROM subscriptions')->fetchColumn();
$anna->post("abo.php?id=$id", ['name' => 'Fitness'] + $abo)->shows('Fitness', 'Bearbeiten');

// --- Update von 0.2.0.0: Spalte und Tabelle fehlen noch, die Daten bleiben erhalten
$db->exec('ALTER TABLE subscriptions DROP COLUMN person');
$db->exec('DROP TABLE schema_version');
$anna->get('index.php')->shows('Fitness', 'Datenbank wird beim Aufruf angepasst');
same('2', (string) $db->query('SELECT MAX(version) FROM schema_version')->fetchColumn(), 'neuer Stand ist vermerkt');

// --- Preiserhöhung und Probeabo
$rise = ['name' => 'Fitness', 'new_price' => '111,00', 'new_price_from' => $today->modify('+2 days')->format('Y-m-d')];
$anna->post("abo.php?id=$id", $rise + $abo)->shows("111,00\u{00A0}€ statt 99,00\u{00A0}€", 'Preiserhöhung in der Übersicht');
$anna->get('kalender.php?monat=' . $today->modify('+3 days')->format('Y-m'))->shows("111,00\u{00A0}€ werden in diesem Monat abgebucht", 'Zahlung nach dem Stichtag kostet mehr');
$anna->get('kosten.php')->shows("+ 12,00\u{00A0}€", 'Preiserhöhung auf der Kostenseite');
$anna->get("abo.php?id=$id")->shows('value="111,00"', 'Formular zeigt die geplante Änderung');
$anna->post('abo.php', ['name' => 'Hörbücher', 'price' => '10', 'billing_interval' => 'm1', 'contract' => 'trial', 'trial_notice' => '1',
    'first_payment' => $today->modify('+5 days')->format('Y-m-d'), 'term_end' => $today->modify('+4 days')->format('Y-m-d')] + $abo)
    ->shows("Deine Abos kosten 99,00\u{00A0}€ im Jahr", 'Probeabo zählt noch nicht')->shows("danach 10,00\u{00A0}€", 'Preis nach der Probezeit')
    ->shows("kommen 120,00\u{00A0}€ im Jahr dazu", 'Ausblick auf Probeabos');

// --- Registrierung
$ben = new Browser($base);
$ben->post('registrieren.php', ['email' => 'ben@example.org'])->shows('Sieh in dein Postfach', 'Registrierung');
$link = last_link();
$ben->post('login.php', ['email' => 'ben@example.org', 'password' => ''])->shows('stimmt nicht', 'ohne Bestätigung keine Anmeldung');
$ben->post($link, ['password' => 'kurz', 'repeat' => 'kurz'])->shows('mindestens 10 Zeichen', 'kurzes Passwort');
$ben->post($link, ['password' => 'ben-passwort', 'repeat' => 'ben-passwort'])->shows('Trag dein erstes Abo ein', 'Konto fertig');
(new Browser($base))->get($link)->shows('gilt nicht mehr', 'Link gilt nur einmal');
(new Browser($base))->post('registrieren.php', ['email' => 'ben@example.org'])->shows('Sieh in dein Postfach', 'gleiche Antwort bei vorhandenem Konto');
(new Browser($base))->post('passwort-vergessen.php', ['email' => 'niemand@example.org'])->shows('Sieh in dein Postfach', 'gleiche Antwort ohne Konto');

// --- Fremde Abos und CSRF
same(404, $ben->get("abo.php?id=$id")->status, 'fremdes Abo ist nicht sichtbar');
$ben->get('konto.php');
preg_match('/name="csrf" value="(\w+)"/', $ben->body, $m);
same(404, $ben->postRaw("abo.php?id=$id", ['csrf' => $m[1], 'action' => 'delete'])->status, 'fremdes Abo ist nicht löschbar');
same(400, $anna->postRaw("abo.php?id=$id", ['action' => 'delete'])->status, 'ohne CSRF-Token keine Änderung');
same('login.php', (new Browser($base))->get('index.php')->get('kosten.php')->url, 'ohne Anmeldung kein Zugriff');

// --- Passwort ändern meldet andere Geräte ab
$phone = new Browser($base);
$phone->post('login.php', ['email' => 'anna@example.org', 'password' => 'anna-passwort'])->shows('Fitness', 'Anmeldung');
$anna->post('konto.php', ['action' => 'password', 'current' => 'anna-passwort', 'password' => 'neues-passwort', 'repeat' => 'neues-passwort'])->shows('ist gespeichert', 'Passwort ändern');
same('konto.php', $anna->get('konto.php')->url, 'dieses Gerät bleibt angemeldet');
same('login.php', $phone->get('konto.php')->url, 'anderes Gerät ist abgemeldet');

// --- Erinnerungen
$cron = new Browser($base);
same(403, $cron->get('cron.php')->status, 'Cron ohne Schlüssel');
$before = count(mails());
$cron->get("cron.php?key={$config['cron_key']}")->shows('Gesendet: 1, fehlgeschlagen: 0', 'Erinnerung geht raus');
same(true, str_contains(mails()[$before], 'Fitness (für Mia): bis ' . $today->modify('+10 days')->format('d.m.Y')), 'Erinnerung nennt Abo und Frist');
same(true, str_contains(mails()[$before], 'teurer'), 'Erinnerung nennt die Preiserhöhung');
same(true, str_contains(mails()[$before], 'Hörbücher (für Mia): bis'), 'Erinnerung nennt das Probeabo');
$cron->get("cron.php?key={$config['cron_key']}")->shows('Gesendet: 0, fehlgeschlagen: 0', 'nur einmal je Frist');

// --- Zu viele Versuche
$attacker = new Browser($base);
for ($i = 0; $i < 11; $i++) {
    $attacker->post('login.php', ['email' => 'ben@example.org', 'password' => 'geraten']);
}
$attacker->shows('Zu viele Versuche', 'Anmeldung wird begrenzt');

// --- Löschen
$anna->post("abo.php?id=$id", ['action' => 'delete'])->shows('ist gelöscht', 'Abo löschen');
$anna->post('konto.php', ['action' => 'delete', 'current' => 'falsch'])->shows('stimmt nicht', 'Konto löschen braucht das Passwort');
$anna->post('konto.php', ['action' => 'delete', 'current' => 'neues-passwort'])->shows('sind gelöscht', 'Konto löschen');
same('login.php', $anna->get('konto.php')->url, 'danach abgemeldet');
foreach (['impressum.php', 'datenschutz.php', 'login.php', 'registrieren.php', 'index.php'] as $page) {
    same(200, (new Browser($base))->get($page)->status, $page);
}
