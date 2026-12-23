<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/bootstrap.php';

use NN\App;
use NN\Totp;
use NN\Crypto;

/** A scripted caller: drives App::handle() exactly like api.php does, against a throw-away SQLite DB. */
final class Caller
{
    public ?string $token = null;
    public array $last = [];
    public string $log = '';
    public function __construct(public array $cfg, public NN\Db $db, public string $ip = '10.0.0.1') {}

    public function send(?string $input = null, array $extra = []): string
    {
        $app = new App($this->cfg, $this->db);
        $req = ['token' => $this->token, 'ip' => $this->ip] + $extra;
        if ($input !== null) $req['input'] = $input;
        $this->last = $app->handle($req);
        if ($this->last['token'] !== null) $this->token = $this->last['token'];
        if ($this->last['bye']) $this->token = null;
        $plain = preg_replace('/\x1b\[[0-9;]*[A-Za-z]|\x1b_[^\x1b]*\x1b\\\\/', '', $this->last['out']);
        $this->log .= $plain;
        return $plain;
    }
    public function mode(): string { return $this->last['prompt']['mode'] ?? ''; }
    /** Send several inputs; returns the output of the last one. */
    public function seq(string ...$inputs): string { $o = ''; foreach ($inputs as $i) $o = $this->send($i); return $o; }
    public function totp(string $handle): string
    {
        $u = $this->db->one('SELECT * FROM users WHERE handle_lc=?', [strtolower($handle)]);
        return Totp::code(Crypto::open($u['totp_secret'], Crypto::key($this->cfg)), intdiv(time(), 30));
    }
}

function nn_test_env(): array
{
    $dir = sys_get_temp_dir() . '/nn-test-' . bin2hex(random_bytes(4));
    mkdir($dir, 0700, true);
    $cfg = ['name' => 'Test BBS', 'sysop' => 'Sysop', 'url' => 'http://localhost', 'db' => ['dsn' => getenv('NN_TEST_DSN') ?: 'sqlite::memory:', 'user' => getenv('NN_TEST_USER') ?: null, 'pass' => getenv('NN_TEST_PASS') ?: null],
        'app_key' => base64_encode(random_bytes(32)), 'storage' => $dir, 'secure_cookie' => false, 'call_minutes' => 90, 'max_upload_kb' => 64];
    [$cfg, $db] = nn_boot($cfg);
    if ($db->driver === 'mysql') foreach ($db->all('SHOW TABLES') as $r) $db->pdo->exec('DROP TABLE ' . reset($r));
    NN\Setup::run($cfg, $db);
    return [$cfg, $db, $dir];
}

$GLOBALS['nn_fail'] = 0; $GLOBALS['nn_pass'] = 0;
function ok(bool $cond, string $what): void
{
    if ($cond) { $GLOBALS['nn_pass']++; if (getenv('NN_VERBOSE')) echo "  ok   $what\n"; }
    else { $GLOBALS['nn_fail']++; echo "  FAIL $what\n"; }
}
function has(string $hay, string $needle, string $what): void { ok(str_contains($hay, $needle), "$what (expected to see \"$needle\")" ); }

/** Register a caller through the real screens, including MFA enrolment. Leaves them at the main menu. */
function nn_register(Caller $c, string $handle, string $pass = 'correct horse battery'): void
{
    $c->send(); $c->seq('NEW', $handle, strtolower(str_replace(' ', '', $handle)) . '@example.com', 'Testville, TS', $pass);
    $c->send($pass);
    $d = json_decode($c->db->one('SELECT state FROM sessions ORDER BY last_active DESC, created_at DESC LIMIT 1')['state'], true);
    foreach ($c->db->all('SELECT state FROM sessions') as $r) { $x = json_decode($r['state'], true); if (($x['d']['handle'] ?? '') === $handle) $d = $x; }
    $secret = Crypto::open($d['d']['sec'], Crypto::key($c->cfg));
    $c->send(Totp::code($secret, intdiv(time(), 30)));
    $c->send('');            // backup codes shown -> logon
    $c->send('');            // logon banner pause -> main menu
}
