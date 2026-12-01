<?php

declare(strict_types=1);

/**
 * GitHub push -> deploy handler untuk shared hosting (cPanel/LiteSpeed).
 *
 * Upload file ini ke docroot aplikasi (folder yang sama dengan index.php),
 * biasanya `backend/public/` di repo atau `public_html/` bila docroot di-flatten.
 * URL akhirnya: https://DOMAIN/webhook-deploy.php
 *
 * GitHub: Settings > Webhooks > Add webhook
 *   Payload URL  : https://DOMAIN/webhook-deploy.php
 *   Content type : application/json
 *   Secret       : isi file .hosting/webhook.secret (JANGAN nilai di kode)
 *   Events       : Just the push event
 *
 * Catatan desain:
 * - Membalas 202 lalu menjalankan deploy di background. GitHub memutus
 *   delivery setelah ~10 detik, jadi deploy sinkron selalu dilaporkan gagal.
 * - Secret dibaca dari file di luar docroot, bukan konstanta di repo.
 * - Delivery ID di-dedupe supaya retry GitHub tidak menjalankan deploy dua kali.
 */

const MAX_BODY_BYTES = 1048576; // 1 MB cukup untuk payload push
const BRANCH = 'main';

function respond(int $code, array $body): never
{
    http_response_code($code);
    header('Content-Type: application/json');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($body);
    exit;
}

/** Cari root repo: utamakan folder yang punya backend/artisan. */
function locateAppRoot(string $start): ?string
{
    $fallback = null;
    $dir = $start;

    for ($i = 0; $i < 5; $i++) {
        if (is_file($dir.'/backend/artisan')) {
            return $dir;
        }

        if ($fallback === null && is_file($dir.'/artisan')) {
            $fallback = $dir;
        }

        $parent = dirname($dir);
        if ($parent === $dir) {
            break;
        }

        $dir = $parent;
    }

    return $fallback;
}

$appRoot = locateAppRoot(__DIR__);
$stateDir = $appRoot !== null ? $appRoot.'/.hosting/state' : sys_get_temp_dir();

if (! is_dir($stateDir)) {
    @mkdir($stateDir, 0700, true);
}

$logFile = $stateDir.'/webhook.log';

$log = static function (string $msg, string $level = 'INFO') use ($logFile): void {
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'cli';
    @file_put_contents(
        $logFile,
        '['.date('Y-m-d H:i:s')."][$level][$ip] $msg\n",
        FILE_APPEND | LOCK_EX
    );
};

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' && ($_GET['setup'] ?? '') === '') {
    respond(405, ['error' => 'method not allowed']);
}

if ((int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > MAX_BODY_BYTES) {
    respond(413, ['error' => 'payload too large']);
}

if ($appRoot === null) {
    $log('app root tidak ditemukan dari '.$_SERVER['DOCUMENT_ROOT'], 'ERROR');
    respond(500, ['error' => 'app root not found']);
}

$secretFile = $appRoot.'/.hosting/webhook.secret';
$deployScript = $appRoot.'/.hosting/deploy.sh';

// ---- setup sekali jalan: buat secret tanpa perlu terminal ----
if (isset($_GET['setup']) && is_file($secretFile)) {
    respond(200, ['status' => 'already-configured', 'hint' => 'Secret sudah ada. Salin isi .hosting/webhook.secret bila perlu.']);
}

if (! is_file($secretFile)) {
    $setupKeyFile = $appRoot.'/.hosting/setup.key';
    $requested = (string) ($_GET['setup'] ?? '');
    $expected = is_file($setupKeyFile) ? trim((string) file_get_contents($setupKeyFile)) : '';

    if ($requested !== '' && $expected !== '' && hash_equals($expected, $requested)) {
        $fresh = bin2hex(random_bytes(32));
        @file_put_contents($secretFile, $fresh);
        @chmod($secretFile, 0600);
        $log('secret webhook dibuat lewat setup');

        respond(200, [
            'status' => 'secret-created',
            'secret' => $fresh,
            'next' => 'Tempel nilai secret ini ke GitHub > Settings > Webhooks > Secret, lalu simpan.',
        ]);
    }

    $log('secret belum ada, setup belum dijalankan', 'ERROR');
    respond(500, [
        'error' => 'webhook not configured',
        'hint' => 'Buka /webhook-deploy.php?setup=<isi .hosting/setup.key> sekali untuk membuat secret.',
    ]);
}

$secret = trim((string) file_get_contents($secretFile));

if ($secret === '') {
    $log('secret file kosong', 'ERROR');
    respond(500, ['error' => 'webhook not configured']);
}

$payload = (string) file_get_contents('php://input');

if ($payload === '') {
    respond(400, ['error' => 'empty body']);
}

$headers = function_exists('getallheaders') ? getallheaders() : [];
$signature = $headers['X-Hub-Signature-256']
    ?? $headers['x-hub-signature-256']
    ?? ($_SERVER['HTTP_X_HUB_SIGNATURE_256'] ?? '');

if (! is_string($signature) || $signature === '') {
    $log('signature kosong', 'WARN');
    respond(401, ['error' => 'missing signature']);
}

if (! hash_equals('sha256='.hash_hmac('sha256', $payload, $secret), $signature)) {
    $log('signature tidak valid', 'WARN');
    respond(403, ['error' => 'invalid signature']);
}

$event = $headers['X-GitHub-Event'] ?? ($_SERVER['HTTP_X_GITHUB_EVENT'] ?? 'unknown');
$delivery = $headers['X-GitHub-Delivery'] ?? ($_SERVER['HTTP_X_GITHUB_DELIVERY'] ?? '');

if ($event === 'ping') {
    $log('ping ok');
    respond(200, ['status' => 'pong']);
}

$data = json_decode($payload, true);

if (! is_array($data)) {
    respond(400, ['error' => 'invalid json']);
}

$ref = (string) ($data['ref'] ?? '');

if ($event !== 'push' || $ref !== 'refs/heads/'.BRANCH) {
    $log("abaikan event=$event ref=$ref");
    respond(202, ['status' => 'ignored', 'reason' => 'bukan push ke '.BRANCH]);
}

if (! is_file($deployScript)) {
    $log('deploy script hilang: '.$deployScript, 'ERROR');
    respond(500, ['error' => 'deploy script missing']);
}

// ---- dedupe delivery ----
if ($delivery !== '') {
    $seenFile = $stateDir.'/deliveries.json';
    $seen = is_file($seenFile)
        ? (array) json_decode((string) file_get_contents($seenFile), true)
        : [];

    if (in_array($delivery, $seen, true)) {
        $log('delivery duplikat diabaikan: '.$delivery);
        respond(200, ['status' => 'duplicate']);
    }

    $seen[] = $delivery;
    $seen = array_slice($seen, -200);
    @file_put_contents($seenFile, json_encode($seen), LOCK_EX);
}

foreach (['proc_open', 'shell_exec', 'exec'] as $fn) {
    $disabled = array_map('trim', explode(',', strtolower((string) ini_get('disable_functions'))));

    if (! function_exists($fn) || in_array($fn, $disabled, true)) {
        continue;
    }

    $haveRunner = true;
}

if (! isset($haveRunner)) {
    $log('proc_open/shell_exec/exec semuanya diblokir hosting', 'ERROR');
    respond(500, ['error' => 'exec disabled on host']);
}

$sha = (string) ($data['after'] ?? '');
$pusher = (string) ($data['pusher']['name'] ?? 'unknown');
$commits = count((array) ($data['commits'] ?? []));
$exitFile = $stateDir.'/last-deploy.json';

$log("push oleh $pusher ($commits commit, $sha) - deploy dijalankan di background");

// Lepas dari proses web: jawab 202 dulu, deploy jalan sendiri.
$inner = sprintf(
    'bash %s >> %s 2>&1; echo $? > %s.exit',
    escapeshellarg($deployScript),
    escapeshellarg($stateDir.'/deploy.log'),
    escapeshellarg($exitFile)
);

$cmd = 'nohup setsid bash -c '.escapeshellarg($inner).' > /dev/null 2>&1 &';

if (function_exists('exec') && ! in_array('exec', array_map('trim', explode(',', strtolower((string) ini_get('disable_functions')))), true)) {
    @exec($cmd);
} elseif (function_exists('shell_exec')) {
    @shell_exec($cmd);
} else {
    $proc = @proc_open($cmd, [], $pipes);
    if (is_resource($proc)) {
        @proc_close($proc);
    }
}

respond(202, [
    'status' => 'accepted',
    'sha' => $sha,
    'commits' => $commits,
    'deploy_log' => 'lihat .hosting/state/deploy.log di hosting',
]);
