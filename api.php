<?php
declare(strict_types=1);
/**
 * The only HTTP endpoint. One POST = one turn: {input} in, {out, prompt} back.
 *   POST api.php            JSON {input?, hello?}  or multipart with "file" (uploads)
 *   GET  api.php?dl=<id>    file-area download (needs a logged-on session)   ?dl=example -> example door zip
 * Session token: HttpOnly cookie "nnsid" (browser) or X-NN-Session header (terminal client).
 */
require __DIR__ . '/app/bootstrap.php';

use NN\App;
use NN\Door\Package;
use NN\Setup;

header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

function nn_json(array $data, int $code = 200): never
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

try {
    [$cfg, $db] = nn_boot();
    Setup::ensure($cfg, $db);
    $token = (string)($_SERVER['HTTP_X_NN_SESSION'] ?? $_COOKIE['nnsid'] ?? '');
    $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');

    if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['dl'])) {
        $sess = preg_match('/^[0-9a-f]{64}$/', $token) ? $db->one('SELECT user_id FROM sessions WHERE id=? AND last_active>=?', [hash('sha256', $token), time() - App::IDLE]) : null;
        $user = $sess && (int)$sess['user_id'] ? $db->one('SELECT * FROM users WHERE id=? AND locked=0', [(int)$sess['user_id']]) : null;
        if (!$user) { http_response_code(403); exit('Log on first.'); }
        if ($_GET['dl'] === 'example') {
            $path = rtrim($cfg['storage'], '/') . '/tmp/example-' . bin2hex(random_bytes(6)) . '.zip';
            Package::zipDir(__DIR__ . '/doors/example', $path);
            $name = 'example-door.zip'; $temp = true;
        } else {
            $f = $db->one('SELECT f.*, a.min_level FROM files f JOIN file_areas a ON a.id=f.area_id WHERE f.id=?', [(int)$_GET['dl']]);
            $sysop = (int)$user['level'] >= App::SYSOP;
            if (!$f || (int)$f['min_level'] > (int)$user['level'] || (!(int)$f['approved'] && !$sysop)) { http_response_code(404); exit('No such file.'); }
            $path = rtrim($cfg['storage'], '/') . '/files/' . basename($f['stored']);
            $name = $f['filename']; $temp = false;
            $db->q('UPDATE files SET downloads=downloads+1 WHERE id=?', [(int)$f['id']]);
            $db->q('UPDATE users SET downloads=downloads+1 WHERE id=?', [(int)$user['id']]);
        }
        if (!is_file($path)) { http_response_code(404); exit('File is missing.'); }
        header('Content-Type: application/octet-stream');
        header('Content-Disposition: attachment; filename="' . preg_replace('/[^A-Za-z0-9._-]/', '_', $name) . '"');
        header('Content-Length: ' . filesize($path));
        readfile($path);
        if ($temp) @unlink($path);
        exit;
    }

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') nn_json(['error' => 'POST only'], 405);
    // A custom header cannot be sent by a cross-site form, so this (plus the SameSite cookie) stops CSRF.
    $client = (string)($_SERVER['HTTP_X_NN_CLIENT'] ?? '');
    if ($client === '') nn_json(['error' => 'missing X-NN-Client header'], 400);

    $req = ['token' => $token, 'ip' => $ip];
    if (str_starts_with((string)($_SERVER['CONTENT_TYPE'] ?? ''), 'multipart/form-data')) {
        $f = $_FILES['file'] ?? null;
        if ($f && $f['error'] === UPLOAD_ERR_OK && is_uploaded_file($f['tmp_name'])) {
            $tmpDir = rtrim($cfg['storage'], '/') . '/tmp';
            if (!is_dir($tmpDir)) mkdir($tmpDir, 0700, true);
            $tmp = $tmpDir . '/up-' . bin2hex(random_bytes(12));
            if (move_uploaded_file($f['tmp_name'], $tmp)) $req['upload'] = ['name' => (string)$f['name'], 'tmp' => $tmp, 'size' => (int)$f['size']];
        }
        $req['input'] = '';
    } else {
        $body = json_decode((string)file_get_contents('php://input', false, null, 0, 8192), true) ?: [];
        if (!empty($body['hello'])) $req['hello'] = true;
        if (isset($body['input']) && is_string($body['input'])) $req['input'] = $body['input'];
    }

    $app = new App($cfg, $db);
    $res = $app->handle($req);
    if (isset($req['upload']) && is_file($req['upload']['tmp'])) @unlink($req['upload']['tmp']);   // not claimed by a screen

    if ($res['token'] !== null) {
        setcookie('nnsid', $res['token'], ['expires' => 0, 'path' => '/', 'secure' => (bool)$cfg['secure_cookie'], 'httponly' => true, 'samesite' => 'Strict']);
    }
    if ($res['bye']) setcookie('nnsid', '', ['expires' => 1, 'path' => '/', 'secure' => (bool)$cfg['secure_cookie'], 'httponly' => true, 'samesite' => 'Strict']);
    if ($client !== 'cli') unset($res['token']);          // browsers only ever hold the token in the HttpOnly cookie
    nn_json($res);
} catch (Throwable $e) {
    $log = isset($cfg['storage']) ? rtrim($cfg['storage'], '/') . '/error.log' : null;
    if ($log) @file_put_contents($log, gmdate('c') . ' ' . get_class($e) . ': ' . $e->getMessage() . ' @ ' . $e->getFile() . ':' . $e->getLine() . "\n", FILE_APPEND);
    else error_log('nn1337bbs: ' . $e->getMessage());
    nn_json(['out' => "\r\n\x1b[1;31m SYSTEM ERROR - the sysop has been notified. Press a key to reconnect.\x1b[0m\r\n", 'prompt' => ['mode' => 'pause'], 'bye' => true], 500);
}
