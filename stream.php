<?php
require_once('/var/www/html/ci_guard.php');
if (session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}
require_once 'db.php';

ignore_user_abort(false);

$id             = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$start          = isset($_GET['start']) ? max(0, (float)$_GET['start']) : 0.0;
$audioTrack     = isset($_GET['audio_track']) ? max(0, (int)$_GET['audio_track']) : 0;
$quality        = strtolower((string)($_GET['quality'] ?? 'auto'));
$clientHevc     = !empty($_GET['hevc']);
$forceTranscode = !empty($_GET['force_transcode']) || !empty($_GET['compat']);

$db = getDb();
$stmt = $db->prepare("SELECT file_path FROM movies WHERE id = ?");
$stmt->execute([$id]);
$movie = $stmt->fetch();

if (!$movie) {
    http_response_code(404);
    die('Entry not found in database');
}

$file = $movie['file_path'];
if (!file_exists($file)) {
    $upStmt = $db->prepare("UPDATE movies SET is_available = 0 WHERE id = ?");
    $upStmt->execute([$id]);
    http_response_code(404);
    die('Media file currently unavailable on disk.');
}

$ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));

// ── Cached Media Probing via ffprobe (zero repeated ffprobe spawns across Range chunks!) ──
function probeMediaFile($filePath) {
    $st = @stat($filePath);
    $sig = $st ? ($st['size'] . '|' . $st['mtime']) : '';
    $cacheDir = '/tmp/mflix_probe_cache';
    if (!is_dir($cacheDir)) @mkdir($cacheDir, 0777, true);
    $cacheFile = $cacheDir . '/' . md5($filePath) . '.json';
    if ($sig !== '' && is_file($cacheFile)) {
        $cached = @json_decode((string)@file_get_contents($cacheFile), true);
        if (is_array($cached) && ($cached['sig'] ?? '') === $sig && !empty($cached['probe'])) {
            return $cached['probe'];
        }
    }
    $escaped = escapeshellarg($filePath);
    $cmd = "ffprobe -v quiet -print_format json -show_format -show_streams {$escaped}";
    $json = shell_exec($cmd);
    if (!$json) return null;
    $parsed = json_decode($json, true);
    if (is_array($parsed) && $sig !== '') {
        @file_put_contents($cacheFile, json_encode(['sig' => $sig, 'probe' => $parsed]), LOCK_EX);
    }
    return $parsed;
}

$probe = probeMediaFile($file);

$videoCodec   = 'h264';
$videoProfile = '';
$videoPixFmt  = 'yuv420p';
$videoLevel   = 40;
$videoWidth   = 0;
$videoHeight  = 0;
$audioCodec   = 'aac';
$audioProfile = '';
$videoStreams = [];
$audioStreams = [];

if ($probe && !empty($probe['streams'])) {
    foreach ($probe['streams'] as $st) {
        if (($st['codec_type'] ?? '') === 'video' && ($st['disposition']['attached_pic'] ?? 0) == 0) {
            $videoStreams[] = $st;
        } elseif (($st['codec_type'] ?? '') === 'audio') {
            $audioStreams[] = $st;
        }
    }
    if (!empty($videoStreams[0])) {
        $v0 = $videoStreams[0];
        if (!empty($v0['codec_name'])) $videoCodec = strtolower((string)$v0['codec_name']);
        $videoProfile = strtolower((string)($v0['profile'] ?? ''));
        $videoPixFmt  = strtolower((string)($v0['pix_fmt'] ?? 'yuv420p'));
        $videoLevel   = (int)($v0['level'] ?? 40);
        $videoWidth   = (int)($v0['width'] ?? 0);
        $videoHeight  = (int)($v0['height'] ?? 0);
    }
    $a0 = $audioStreams[$audioTrack] ?? ($audioStreams[0] ?? null);
    if (!empty($a0)) {
        if (!empty($a0['codec_name'])) $audioCodec = strtolower((string)$a0['codec_name']);
        $audioProfile = strtolower((string)($a0['profile'] ?? ''));
    }
}

// Browser native capabilities & container/codec compatibility guards
$browserVideoCodecs = ['h264', 'av1', 'vp9'];
$browserAudioCodecs = ['aac', 'mp3', 'opus', 'flac', 'vorbis'];

// Detect anime/encode quirks that fail in desktop browsers if streamed raw:
// 1. 10-bit H.264 (High 10 / yuv420p10le) — unsupported by Chrome/Firefox HTML5 <video>
$is10BitVideo = (strpos($videoPixFmt, '10') !== false || strpos($videoProfile, '10') !== false);
// 2. 1080p H.264 mis-flagged at Level < 4.0 (e.g. AnimePahe Rokujouma 1920x1080 L3.1)
$isBadH264Level = ($videoCodec === 'h264' && ($videoWidth > 1280 || $videoHeight > 720) && $videoLevel > 0 && $videoLevel < 40);
// 3. HE-AACv2 / HE-AAC parametric stereo — often silent or rejected in Linux Firefox / strict decoders
$isHeAac = ($audioCodec === 'aac' && strpos($audioProfile, 'he-aac') !== false);

$canNativeStream = !$forceTranscode
    && in_array($ext, ['mp4', 'webm'], true)
    && in_array($videoCodec, $browserVideoCodecs, true)
    && in_array($audioCodec, $browserAudioCodecs, true)
    && !$is10BitVideo
    && !$isBadH264Level
    && !$isHeAac
    && $audioTrack == 0
    && $start <= 0.0
    && ($quality === 'auto' || $quality === 'original');

// ── Direct HTTP Range Streaming for compatible MP4/WebM ─────────────────────
if ($canNativeStream) {
    $fp = @fopen($file, 'rb');
    if (!$fp) {
        http_response_code(500);
        die('Could not open file');
    }

    $size   = filesize($file);
    $length = $size;
    $startByte  = 0;
    $endByte    = $size - 1;

    $mime = ($ext === 'webm') ? 'video/webm' : 'video/mp4';

    header("Content-Type: $mime");
    header("Accept-Ranges: bytes");
    header("X-MFlix-Stream-Mode: direct");

    if (isset($_SERVER['HTTP_RANGE'])) {
        $c_start = $startByte;
        $c_end   = $endByte;
        list(, $range) = explode('=', $_SERVER['HTTP_RANGE'], 2);
        if (strpos($range, ',') !== false) {
            http_response_code(416);
            header("Content-Range: bytes $startByte-$endByte/$size");
            exit;
        }
        if (strlen($range) > 0 && $range[0] === '-') {
            $suffixLen = (int)substr($range, 1);
            $c_start = max(0, $size - $suffixLen);
        } else {
            $range   = explode('-', $range);
            $c_start = (int)$range[0];
            $c_end   = (isset($range[1]) && is_numeric($range[1])) ? (int)$range[1] : $size - 1;
        }
        $c_end = ($c_end > $endByte) ? $endByte : $c_end;
        if ($c_start > $c_end || $c_start > $size - 1 || $c_end >= $size) {
            http_response_code(416);
            header("Content-Range: bytes $startByte-$endByte/$size");
            exit;
        }
        $startByte  = $c_start;
        $endByte    = $c_end;
        $length = $endByte - $startByte + 1;
        http_response_code(206);
        header("Content-Range: bytes $startByte-$endByte/$size");
    }

    header("Content-Length: $length");
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'HEAD') {
        fclose($fp);
        exit;
    }
    fseek($fp, $startByte);

    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    $buffer = 65536;
    while (!feof($fp) && ($p = ftell($fp)) <= $endByte && !connection_aborted()) {
        if ($p + $buffer > $endByte) {
            $buffer = $endByte - $p + 1;
        }
        set_time_limit(0);
        echo fread($fp, $buffer);
        flush();
    }
    fclose($fp);
    exit;
}

// ── Smart Hardware-Accelerated (Intel VAAPI) / HEVC Remux Pipeline ──────────
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'HEAD') {
    header('Content-Type: video/mp4');
    header('Cache-Control: no-cache, no-store, must-revalidate');
    header('X-MFlix-Stream-Mode: hw-pipeline');
    exit;
}

// 1. Prefer local Intel VAAPI GPU Hardware Streaming Worker (127.0.0.1:45457)
$workerKeyPath = __DIR__ . '/.hwstream_key';
$workerKey = is_file($workerKeyPath) ? trim((string)@file_get_contents($workerKeyPath)) : '';
if ($workerKey !== '') {
    $sock = @stream_socket_client('tcp://127.0.0.1:45457', $errno, $errstr, 1.5);
    if ($sock) {
        $qs = http_build_query([
            'id' => $id,
            'start' => sprintf('%.2f', $start),
            'audio_track' => $audioTrack,
            'quality' => $quality,
            'hevc' => $clientHevc ? '1' : '0',
            'force_transcode' => $forceTranscode ? '1' : '0',
        ]);
        $req = "GET /stream?{$qs} HTTP/1.1\r\n"
             . "Host: 127.0.0.1:45457\r\n"
             . "X-MFlix-Worker-Key: {$workerKey}\r\n"
             . "Connection: close\r\n\r\n";
        fwrite($sock, $req);
        stream_set_timeout($sock, 15);

        $statusLine = fgets($sock);
        if ($statusLine !== false && preg_match('/HTTP\/1\.[01]\s+200/', $statusLine)) {
            $streamMode = 'vaapi-hw';
            while (($hdr = fgets($sock)) !== false) {
                $trimmed = trim($hdr);
                if ($trimmed === '') break;
                if (stripos($trimmed, 'X-MFlix-Stream-Mode:') === 0) {
                    $streamMode = trim(substr($trimmed, strlen('X-MFlix-Stream-Mode:')));
                }
            }
            header('Content-Type: video/mp4');
            header('Cache-Control: no-cache, no-store, must-revalidate');
            header('X-Accel-Buffering: no');
            header('X-MFlix-Stream-Mode: ' . $streamMode);

            while (ob_get_level() > 0) {
                ob_end_clean();
            }
            set_time_limit(0);
            stream_set_timeout($sock, 60);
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
        @fclose($sock);
    }
}

// 2. Fallback: Direct Local FFmpeg Pipeline (Direct VAAPI if accessible, HEVC remux, or fast multi-threaded CPU)
$escapedFile = escapeshellarg($file);
$canDirectVaapi = is_readable('/dev/dri/renderD128') && is_writable('/dev/dri/renderD128');
$wantScale = 0;
if ($quality === '720p' && ($videoHeight === 0 || $videoHeight > 720)) $wantScale = 720;
elseif ($quality === '480p' && ($videoHeight === 0 || $videoHeight > 480)) $wantScale = 480;
elseif ($quality === '1080p' && $videoHeight > 1080) $wantScale = 1080;

$aChannels = (int)(($audioStreams[$audioTrack]['channels'] ?? $audioStreams[0]['channels'] ?? 2));
$audioParam = "-c:a copy";
if (!in_array($audioCodec, $browserAudioCodecs, true) || $isHeAac || $aChannels > 2 || $forceTranscode) {
    $audioParam = "-c:a aac -ac 2 -b:a 192k";
}
$audioMap = "-map 0:a:{$audioTrack}?";
if (empty($audioStreams)) {
    $audioMap = "";
    $audioParam = "";
}
$ssParam = ($start > 0) ? "-ss " . sprintf("%.2f", $start) : "";

$canHevcRemux = !$forceTranscode && $wantScale === 0 && $clientHevc && $videoCodec === 'hevc' && !$is10BitVideo;
$canH264Remux = !$forceTranscode && $wantScale === 0 && $videoCodec === 'h264' && !$is10BitVideo;

$streamMode = 'cpu-sw';
if ($canHevcRemux) {
    $streamMode = 'hevc-remux';
    $cmd = "ffmpeg -hide_banner -loglevel quiet {$ssParam} -i {$escapedFile} "
         . "-map 0:v:0 {$audioMap} -map_chapters -1 -dn -sn "
         . "-c:v copy -tag:v hvc1 {$audioParam} "
         . "-avoid_negative_ts make_zero -movflags frag_keyframe+empty_moov+default_base_moof -f mp4 pipe:1";
} elseif ($canH264Remux) {
    $streamMode = 'h264-remux';
    $vParam = $isBadH264Level ? "-c:v copy -bsf:v h264_metadata=level=4.1" : "-c:v copy";
    $cmd = "ffmpeg -hide_banner -loglevel quiet {$ssParam} -i {$escapedFile} "
         . "-map 0:v:0 {$audioMap} -map_chapters -1 -dn -sn "
         . "{$vParam} {$audioParam} "
         . "-avoid_negative_ts make_zero -movflags frag_keyframe+empty_moov+default_base_moof -f mp4 pipe:1";
} elseif ($canDirectVaapi) {
    $qp = ($wantScale === 480) ? 24 : 23;
    if ($wantScale === 0 && !$is10BitVideo && in_array($videoCodec, ['h264', 'hevc', 'vp9', 'vp8', 'mpeg2video', 'vc1'], true)) {
        $streamMode = 'vaapi-hw';
        $cmd = "LIBVA_DRIVER_NAME=iHD ffmpeg -hide_banner -loglevel quiet "
             . "-hwaccel vaapi -hwaccel_device /dev/dri/renderD128 -hwaccel_output_format vaapi "
             . "{$ssParam} -i {$escapedFile} -map 0:v:0 {$audioMap} -map_chapters -1 -dn -sn "
             . "-vf 'scale_vaapi=format=nv12' -c:v h264_vaapi -qp {$qp} -profile:v high -level:v 4.1 -bf 0 {$audioParam} "
             . "-avoid_negative_ts make_zero -movflags frag_keyframe+empty_moov+default_base_moof -f mp4 pipe:1";
    } else {
        $streamMode = 'vaapi-hybrid';
        $scalePrefix = $wantScale > 0 ? "scale=-2:{$wantScale}," : "";
        $cmd = "LIBVA_DRIVER_NAME=iHD ffmpeg -hide_banner -loglevel quiet -vaapi_device /dev/dri/renderD128 "
             . "{$ssParam} -i {$escapedFile} -map 0:v:0 {$audioMap} -map_chapters -1 -dn -sn "
             . "-vf '{$scalePrefix}format=nv12,hwupload' -c:v h264_vaapi -qp {$qp} -profile:v high -level:v 4.1 -bf 0 {$audioParam} "
             . "-avoid_negative_ts make_zero -movflags frag_keyframe+empty_moov+default_base_moof -f mp4 pipe:1";
    }
} else {
    $scaleArg = $wantScale > 0 ? "-vf scale=-2:{$wantScale}" : "";
    $cmd = "ffmpeg -hide_banner -loglevel quiet {$ssParam} -i {$escapedFile} "
         . "-map 0:v:0 {$audioMap} -map_chapters -1 -dn -sn {$scaleArg} "
         . "-c:v libx264 -preset veryfast -tune zerolatency -crf 23 -pix_fmt yuv420p -profile:v high -level:v 4.1 -threads 0 "
         . "{$audioParam} -avoid_negative_ts make_zero -movflags frag_keyframe+empty_moov+default_base_moof -f mp4 pipe:1";
}

header('Content-Type: video/mp4');
header('Cache-Control: no-cache, no-store, must-revalidate');
header('X-Accel-Buffering: no');
header('X-MFlix-Stream-Mode: ' . $streamMode);

while (ob_get_level() > 0) {
    ob_end_clean();
}

$descriptorspec = [
    0 => ['pipe', 'r'],
    1 => ['pipe', 'w'],
    2 => ['file', '/dev/null', 'a']
];

$proc = proc_open($cmd, $descriptorspec, $pipes);
if (!$proc) {
    http_response_code(500);
    die('FFmpeg process launch failed');
}

fclose($pipes[0]);

set_time_limit(0);
register_shutdown_function(function() use ($proc, $pipes) {
    if (is_resource($pipes[1])) @fclose($pipes[1]);
    if (is_resource($proc)) {
        @proc_terminate($proc);
        @proc_close($proc);
    }
});

while (!feof($pipes[1]) && !connection_aborted()) {
    $buffer = fread($pipes[1], 65536);
    if ($buffer !== false && strlen($buffer) > 0) {
        echo $buffer;
        flush();
    }
}

@fclose($pipes[1]);
@proc_terminate($proc);
@proc_close($proc);
exit;
?>
