<?php
require_once('/var/www/html/ci_guard.php');
require_once 'db.php';

$id = (int)($_GET['id'] ?? 0);
$queueId = (int)($_GET['queue_id'] ?? 0);
$type = $_GET['type'] ?? 'poster'; // poster or backdrop

if (!$id && !$queueId) {
    serveFallbackSvg("Media Entry", "2026", $type);
    exit;
}

$db = getDb();
$movie = null;

if ($queueId) {
    try {
        $stmtQ = $db->prepare("SELECT id, title, year, type, file_path, poster_path, backdrop_path FROM import_queue WHERE id = ?");
        $stmtQ->execute([$queueId]);
        $movie = $stmtQ->fetch();
    } catch(Exception $e) {}
}

if (!$movie && $id) {
    try {
        $stmt = $db->prepare("SELECT id, title, year, type, file_path, poster_path, backdrop_path FROM movies WHERE id = ?");
        $stmt->execute([$id]);
        $movie = $stmt->fetch();
    } catch(Exception $e) {}
}

if (!$movie && $id) {
    try {
        $stmtQ = $db->prepare("SELECT id, title, year, type, file_path, poster_path, backdrop_path FROM import_queue WHERE id = ?");
        $stmtQ->execute([$id]);
        $movie = $stmtQ->fetch();
    } catch(Exception $e) {}
}

if (!$movie) {
    serveFallbackSvg("Media Entry", "2026", $type);
    exit;
}

// 1. If explicit poster or backdrop URL exists (HTTP or local path), serve/redirect directly
$targetUrl = ($type === 'backdrop') ? ($movie['backdrop_path'] ?: $movie['poster_path']) : ($movie['poster_path'] ?: $movie['backdrop_path']);
if (!empty($targetUrl)) {
    if (strpos($targetUrl, 'http') === 0) {
        header("Location: " . $targetUrl);
        exit;
    }
    $localPath = __DIR__ . '/' . ltrim($targetUrl, '/');
    if (file_exists($localPath) && filesize($localPath) > 500) {
        $mime = @mime_content_type($localPath) ?: 'image/jpeg';
        header('Content-Type: ' . $mime);
        header('Cache-Control: public, max-age=86400');
        @readfile($localPath);
        exit;
    }
}

$thumbDir = __DIR__ . '/thumbnails';
if (!is_dir($thumbDir)) {
    mkdir($thumbDir, 0777, true);
}

$thumbPath = $thumbDir . '/' . $id . '_' . $type . '.jpg';

// Require minimum 5KB for valid JPEG image
if (!file_exists($thumbPath) || filesize($thumbPath) < 5000) {
    $file = $movie['file_path'];
    $fileDir = !empty($file) ? dirname($file) : '';

    // 2. Check local folder for cover art
    if (!empty($fileDir) && is_dir($fileDir)) {
        $folderImages = ['poster.jpg', 'cover.jpg', 'folder.jpg', 'fanart.jpg', 'poster.png', 'cover.png'];
        foreach ($folderImages as $img) {
            $imgPath = $fileDir . '/' . $img;
            if (file_exists($imgPath) && filesize($imgPath) > 5000) {
                copy($imgPath, $thumbPath);
                break;
            }
        }
    }

    // 3. Extract embedded container cover image via FFmpeg (-update 1)
    if ((!file_exists($thumbPath) || filesize($thumbPath) < 5000) && file_exists($file)) {
        $cmdEmbedded = "ffmpeg -y -i " . escapeshellarg($file) . " -an -vcodec copy -update 1 " . escapeshellarg($thumbPath) . " 2>&1";
        @exec($cmdEmbedded);
    }

    // 4. Capture movie frame snapshot via FFmpeg (Fast single keyframe capture)
    if ((!file_exists($thumbPath) || filesize($thumbPath) < 3000) && file_exists($file)) {
        $cmdFrame = "ffmpeg -y -ss 00:01:00 -i " . escapeshellarg($file) . " -vframes 1 -q:v 3 -update 1 " . escapeshellarg($thumbPath) . " 2>&1";
        @exec($cmdFrame);
        if (!file_exists($thumbPath) || filesize($thumbPath) < 2000) {
            $cmdFrame2 = "ffmpeg -y -ss 00:00:05 -i " . escapeshellarg($file) . " -vframes 1 -q:v 3 -update 1 " . escapeshellarg($thumbPath) . " 2>&1";
            @exec($cmdFrame2);
        }
    }
}


if (file_exists($thumbPath) && filesize($thumbPath) > 3000) {
    header('Content-Type: image/jpeg');
    header('Cache-Control: public, max-age=86400');
    readfile($thumbPath);
    exit;
}

// Fallback to dynamic SVG artwork
serveFallbackSvg($movie['title'] ?? 'MFlix Video', $movie['year'] ?? '2026', $type);

function serveFallbackSvg($title, $year, $type) {
    header('Content-Type: image/svg+xml');
    header('Cache-Control: public, max-age=86400');

    $w = ($type === 'backdrop') ? 1280 : 600;
    $h = ($type === 'backdrop') ? 720 : 900;
    $truncated = (function_exists('mb_strimwidth')) ? mb_strimwidth($title, 0, 26, '...') : (strlen($title) > 26 ? substr($title, 0, 23) . '...' : $title);
    $safeTitle = htmlspecialchars($truncated, ENT_QUOTES, 'UTF-8');

    echo <<<SVG
<svg xmlns="http://www.w3.org/2000/svg" width="{$w}" height="{$h}" viewBox="0 0 {$w} {$h}">
  <defs>
    <linearGradient id="bg" x1="0%" y1="0%" x2="100%" y2="100%">
      <stop offset="0%" stop-color="#181824"/>
      <stop offset="50%" stop-color="#0f1018"/>
      <stop offset="100%" stop-color="#07080c"/>
    </linearGradient>
  </defs>
  <rect width="{$w}" height="{$h}" fill="url(#bg)"/>
  <circle cx="50%" cy="42%" r="80" fill="#e50914" opacity="0.15"/>
  <polygon points="50%,36% 50%,48% 54%,42%" fill="#e50914" transform="translate(-12, -15) scale(1.5)"/>
  <text x="50%" y="68%" font-family="Inter, system-ui, sans-serif" font-size="24" font-weight="800" fill="#f1f5f9" text-anchor="middle">{$safeTitle}</text>
  <text x="50%" y="74%" font-family="Inter, system-ui, sans-serif" font-size="14" font-weight="700" fill="#e50914" text-anchor="middle">OFFLINE HD MEDIA • {$year}</text>
</svg>
SVG;
    exit;
}
?>
