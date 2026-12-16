<?php
require_once('/var/www/html/ci_guard.php');
require_once 'db.php';

ignore_user_abort(false);

$id          = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$start       = isset($_GET['start']) ? max(0, (float)$_GET['start']) : 0.0;
$audioTrack  = isset($_GET['audio_track']) ? max(0, (int)$_GET['audio_track']) : 0;
$quality     = $_GET['quality'] ?? 'auto';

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

// ── Media Probing via ffprobe ────────────────────────────────────────────────
function probeMediaFile($filePath) {
    $escaped = escapeshellarg($filePath);
    $cmd = "ffprobe -v quiet -print_format json -show_format -show_streams {$escaped}";
    $json = shell_exec($cmd);
    if (!$json) return null;
    return json_decode($json, true);
}

$probe = probeMediaFile($file);

$videoCodec = 'h264';
$audioCodec = 'aac';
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
    if (!empty($videoStreams[0]['codec_name'])) {
        $videoCodec = strtolower($videoStreams[0]['codec_name']);
    }
    if (!empty($audioStreams[$audioTrack]['codec_name'])) {
        $audioCodec = strtolower($audioStreams[$audioTrack]['codec_name']);
    } elseif (!empty($audioStreams[0]['codec_name'])) {
        $audioCodec = strtolower($audioStreams[0]['codec_name']);
    }
}

// Browser native capabilities
$browserVideoCodecs = ['h264', 'av1', 'vp9'];
$browserAudioCodecs = ['aac', 'mp3', 'opus', 'flac', 'vorbis'];

$canNativeStream = in_array($ext, ['mp4', 'webm'])
    && in_array($videoCodec, $browserVideoCodecs)
    && in_array($audioCodec, $browserAudioCodecs)
    && $audioTrack == 0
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

    if (isset($_SERVER['HTTP_RANGE'])) {
        $c_start = $startByte;
        $c_end   = $endByte;
        list(, $range) = explode('=', $_SERVER['HTTP_RANGE'], 2);
        if (strpos($range, ',') !== false) {
            http_response_code(416);
            header("Content-Range: bytes $startByte-$endByte/$size");
            exit;
        }
        if ($range == '-') {
            $c_start = $size - (int)substr($range, 1);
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

// ── Smart FFmpeg Remux / Transcode Pipeline ──────────────────────────────────
$escapedFile = escapeshellarg($file);

// Video Codec Decision
$videoParam = "-c:v copy";
if (!in_array($videoCodec, ['h264']) || $quality === '720p' || $quality === '480p') {
    $scale = "";
    if ($quality === '720p') $scale = " -vf scale=-2:720";
    elseif ($quality === '480p') $scale = " -vf scale=-2:480";
    $videoParam = "-c:v libx264 -preset ultrafast -crf 23{$scale}";
}

// Audio Codec Decision
$audioParam = "-c:a copy";
if (!in_array($audioCodec, $browserAudioCodecs)) {
    $audioParam = "-c:a aac -ac 2 -b:a 192k";
}

$ssParam = ($start > 0) ? "-ss " . sprintf("%.2f", $start) : "";

$audioMap = "-map 0:a:{$audioTrack}?";
if (empty($audioStreams)) {
    $audioMap = "";
    $audioParam = "";
}

$cmd = "ffmpeg -loglevel quiet {$ssParam} -i {$escapedFile} "
     . "-map 0:v:0 {$audioMap} "
     . "{$videoParam} {$audioParam} "
     . "-avoid_negative_ts make_zero "
     . "-movflags frag_keyframe+empty_moov+default_base_moof "
     . "-f mp4 pipe:1";


header('Content-Type: video/mp4');
header('Cache-Control: no-cache, no-store, must-revalidate');
header('X-Accel-Buffering: no');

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
