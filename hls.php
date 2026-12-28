<?php
/**
 * hls.php — Authenticated On-Demand Intel VAAPI HLS Endpoint for MFlix.
 *
 * Serves exact-duration VOD playlists (`action=playlist`) and 6-second MPEG-TS segments
 * (`action=seg`) generated on demand by `mphatic-mflix-hwstream.service` (127.0.0.1:45457).
 *
 * Benefits over single continuous HTTP pipes:
 *   - Exact full duration known from second 0 (never Infinity / fake EOF).
 *   - Instant arbitrary seeking anywhere in 2-hour HEVC 2026 movies (<0.5s).
 *   - Immune to Cloudflare Tunnel / proxy idle timeouts and mid-movie cutoffs.
 *   - Releases PHP session lock immediately so parallel segments & progress saves never block.
 */
require_once('/var/www/html/ci_guard.php');
if (session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}

ignore_user_abort(false);

$workerKeyPath = __DIR__ . '/.hwstream_key';
$workerKey = is_file($workerKeyPath) ? trim((string)@file_get_contents($workerKeyPath)) : '';
if ($workerKey === '') {
    http_response_code(503);
    die('Hardware HLS worker key not initialized.');
}

$action = $_GET['action'] ?? 'playlist';

function proxyWorkerRequest(string $pathWithQuery, string $workerKey, int $readTimeout = 30): void {
    $sock = @stream_socket_client('tcp://127.0.0.1:45457', $errno, $errstr, 2.0);
    if (!$sock) {
        http_response_code(503);
        die('MFlix HLS worker unreachable.');
    }

    $req = "GET {$pathWithQuery} HTTP/1.1\r\n"
         . "Host: 127.0.0.1:45457\r\n"
         . "X-MFlix-Worker-Key: {$workerKey}\r\n"
         . "Connection: close\r\n\r\n";
    fwrite($sock, $req);
    stream_set_timeout($sock, $readTimeout);

    $statusLine = fgets($sock);
    if ($statusLine === false) {
        @fclose($sock);
        http_response_code(502);
        die('Empty response from HLS worker.');
    }

    $statusCode = 200;
    if (preg_match('/HTTP\/1\.[01]\s+(\d{3})/', $statusLine, $m)) {
        $statusCode = (int)$m[1];
    }

    $forwardHeaders = [
        'content-type',
        'content-length',
        'cache-control',
        'x-mflix-hls-key',
        'x-mflix-duration',
        'x-mflix-stream-mode',
    ];
    $respHeaders = [];
    while (($hdr = fgets($sock)) !== false) {
        $trimmed = trim($hdr);
        if ($trimmed === '') break;
        $colon = strpos($trimmed, ':');
        if ($colon !== false) {
            $name = strtolower(trim(substr($trimmed, 0, $colon)));
            $val  = trim(substr($trimmed, $colon + 1));
            if (in_array($name, $forwardHeaders, true)) {
                $respHeaders[$name] = $val;
            }
        }
    }

    http_response_code($statusCode);
    foreach ($respHeaders as $k => $v) {
        header("{$k}: {$v}");
    }
    header('X-Accel-Buffering: no');

    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    set_time_limit(0);
    while (!feof($sock) && !connection_aborted()) {
        $chunk = fread($sock, 65536);
        if ($chunk === false || $chunk === '') {
            $meta = stream_get_meta_data($sock);
            if (!empty($meta['timed_out']) || feof($sock)) break;
            continue;
        }
        echo $chunk;
        flush();
    }
    @fclose($sock);
    exit;
}

if ($action === 'playlist') {
    $id         = max(0, (int)($_GET['id'] ?? 0));
    $audioTrack = max(0, (int)($_GET['audio_track'] ?? 0));
    $quality    = strtolower((string)($_GET['quality'] ?? 'auto'));
    $compat     = !empty($_GET['compat']) ? '1' : '0';

    if ($id <= 0) {
        http_response_code(400);
        die('Missing media id');
    }

    // Include recovery metadata on segment URLs so segments survive worker restarts automatically
    $segPrefix = "hls.php?action=seg&key={KEY}&id={$id}&audio_track={$audioTrack}&quality=" . rawurlencode($quality) . "&compat={$compat}&seg=";
    $qs = http_build_query([
        'id' => $id,
        'audio_track' => $audioTrack,
        'quality' => $quality,
        'compat' => $compat,
        'seg_prefix' => $segPrefix,
    ]);
    proxyWorkerRequest("/hls/playlist.m3u8?{$qs}", $workerKey, 15);
}

if ($action === 'seg') {
    $key        = preg_replace('/[^a-f0-9]/', '', strtolower((string)($_GET['key'] ?? '')));
    $seg        = max(0, (int)($_GET['seg'] ?? 0));
    $id         = max(0, (int)($_GET['id'] ?? 0));
    $audioTrack = max(0, (int)($_GET['audio_track'] ?? 0));
    $quality    = strtolower((string)($_GET['quality'] ?? 'auto'));
    $compat     = !empty($_GET['compat']) ? '1' : '0';

    if ($key === '') {
        http_response_code(400);
        die('Invalid HLS key');
    }

    $qs = http_build_query([
        'id' => $id,
        'audio_track' => $audioTrack,
        'quality' => $quality,
        'compat' => $compat,
    ]);
    proxyWorkerRequest("/hls/seg/{$key}/{$seg}.ts?{$qs}", $workerKey, 30);
}

http_response_code(400);
die('Unknown HLS action');

