<?php
require_once('/var/www/html/ci_guard.php');
if (session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}
require_once 'db.php';

ignore_user_abort(false);

$id    = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$track = $_GET['track'] ?? '';

if (!$id || !$track) {
    http_response_code(400);
    die('Missing parameters');
}

$db = getDb();
$stmt = $db->prepare("SELECT file_path FROM movies WHERE id = ?");
$stmt->execute([$id]);
$movie = $stmt->fetch();

if (!$movie || !file_exists($movie['file_path'])) {
    http_response_code(404);
    die('Movie not found');
}

$file = $movie['file_path'];

$download = !empty($_GET['download']);
$baseName = pathinfo($file, PATHINFO_FILENAME);

// ── External Subtitle File Handler (strictly confined to movie directory + subtitle extensions) ──
if (strpos($track, 'ext_') === 0) {
    $rawPath = base64_decode(substr($track, 4), true);
    $movieDir = realpath(dirname($file));
    $extPath = ($rawPath !== false && is_string($rawPath)) ? realpath($rawPath) : false;
    $allowedSubExts = ['srt', 'vtt', 'ass', 'ssa', 'sub'];
    $fileExt = $extPath ? strtolower(pathinfo($extPath, PATHINFO_EXTENSION)) : '';
    $inMovieDir = ($extPath && $movieDir && (strpos($extPath, rtrim($movieDir, '/') . '/') === 0));
    if ($inMovieDir && in_array($fileExt, $allowedSubExts, true) && is_file($extPath) && is_readable($extPath)) {
        $content = file_get_contents($extPath);
        
        if ($download) {
            header('Content-Type: application/octet-stream');
            header('Content-Disposition: attachment; filename="' . rawurlencode($baseName . '.' . $fileExt) . '"');
            echo $content;
            exit;
        }

        header('Content-Type: text/vtt; charset=utf-8');
        header('Access-Control-Allow-Origin: *');

        if ($fileExt === 'vtt') {
            echo $content;
            exit;
        } else {
            // Convert SRT / ASS to WebVTT
            $content = str_replace(["\r\n", "\r"], "\n", $content);
            $content = preg_replace('/(\d{2}:\d{2}:\d{2}),(\d{3})/', '$1.$2', $content);
            echo "WEBVTT\n\n" . trim($content) . "\n";
            exit;
        }
    }
}

// ── Embedded MKV Subtitle Handler ──────────────────────────────────────────
if (strpos($track, 'emb_') === 0) {
    $embIndex = (int)substr($track, 4);
    $escapedFile = escapeshellarg($file);
    
    if ($download) {
        header('Content-Type: application/x-subrip; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . rawurlencode($baseName . '_sub.srt') . '"');
        $format = 'srt';
    } else {
        header('Content-Type: text/vtt; charset=utf-8');
        header('Access-Control-Allow-Origin: *');
        $format = 'webvtt';
    }
    
    $cmd = "ffmpeg -loglevel quiet -i {$escapedFile} -map 0:{$embIndex} -f {$format} pipe:1";
    
    $descriptorspec = [
        0 => ['pipe', 'r'],
        1 => ['pipe', 'w'],
        2 => ['file', '/dev/null', 'a']
    ];
    $proc = proc_open($cmd, $descriptorspec, $pipes);
    if ($proc) {
        fclose($pipes[0]);
        while (!feof($pipes[1]) && !connection_aborted()) {
            echo fread($pipes[1], 8192);
            flush();
        }
        fclose($pipes[1]);
        proc_terminate($proc);
        proc_close($proc);
        exit;
    }
}

header('Content-Type: text/vtt; charset=utf-8');
header('Access-Control-Allow-Origin: *');
echo "WEBVTT\n\n1\n00:00:00.000 --> 00:00:05.000\nNo subtitle content available\n";
exit;
?>
