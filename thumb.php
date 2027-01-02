<?php
if (!defined('MFLIX_MOBILE_THUMB_PROXY')) {
    require_once('/var/www/html/ci_guard.php');
}
// Release PHP session lock immediately so parallel thumbnails & API calls never block each other
if (session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}
require_once 'db.php';

$id = (int)($_GET['id'] ?? 0);
$queueId = (int)($_GET['queue_id'] ?? 0);
$type = (($_GET['type'] ?? 'poster') === 'backdrop') ? 'backdrop' : 'poster';
$thumbDir = __DIR__ . '/thumbnails';
if (!is_dir($thumbDir)) {
    @mkdir($thumbDir, 0777, true);
}
$thumbKey = $queueId ? ('q_' . $queueId) : (string)$id;
$wantsRaster = (($_GET['format'] ?? '') === 'png') || (($_GET['mobile'] ?? '') === '1') || (stripos($_SERVER['HTTP_USER_AGENT'] ?? '', 'Dart') !== false);

/**
 * Find any user-dropped cover image inside a series folder (poster/cover/folder preferred,
 * otherwise any valid .jpg/.jpeg/.png/.webp/.avif image in that folder).
 */
function findFolderCoverArt(string $dir, string $type = 'poster'): ?string {
    if ($dir === '' || !is_dir($dir)) {
        return null;
    }
    // Never treat the library root directories themselves as a series cover folder
    $realDir = rtrim((string)@realpath($dir), '/');
    if ($realDir === '' || $realDir === '/mnt/ssd_e' || $realDir === '/mnt/ssd_e/mflix' || $realDir === '/home/mphatic/Videos/MFlix' || $realDir === '/home/mphatic/Downloads') {
        return null;
    }
    $entries = @scandir($realDir);
    if (!is_array($entries)) {
        return null;
    }
    $imgExts = ['jpg', 'jpeg', 'png', 'webp', 'avif'];
    $candidates = [];
    foreach ($entries as $entry) {
        if ($entry === '.' || $entry === '..' || $entry[0] === '.') continue;
        $full = $realDir . '/' . $entry;
        if (!is_file($full)) continue;
        $ext = strtolower(pathinfo($entry, PATHINFO_EXTENSION));
        if (!in_array($ext, $imgExts, true)) continue;
        $sz = @filesize($full);
        if (!$sz || $sz < 1024) continue;

        $stem = strtolower(pathinfo($entry, PATHINFO_FILENAME));
        $priority = 50;
        if ($type === 'backdrop') {
            if (preg_match('/^(backdrop|fanart|banner|bg|background)/', $stem)) $priority = 1;
            elseif (preg_match('/^(cover|poster|folder|thumb|art)/', $stem)) $priority = 10;
        } else {
            if (preg_match('/^(poster|cover|folder|thumb|art)/', $stem)) $priority = 1;
            elseif (preg_match('/^(backdrop|fanart|banner)/', $stem)) $priority = 10;
        }
        $candidates[] = ['path' => $full, 'prio' => $priority, 'name' => strtolower($entry)];
    }
    if (empty($candidates)) {
        return null;
    }
    usort($candidates, function ($a, $b) {
        if ($a['prio'] !== $b['prio']) return $a['prio'] <=> $b['prio'];
        return strcmp($a['name'], $b['name']);
    });
    return $candidates[0]['path'];
}

function serveLocalImageFile(string $imgPath, bool $wantsRaster): bool {
    if (!is_file($imgPath) || !is_readable($imgPath)) {
        return false;
    }
    $size = @filesize($imgPath);
    if (!$size || $size < 500) {
        return false;
    }
    $ext = strtolower(pathinfo($imgPath, PATHINFO_EXTENSION));
    $mimeMap = [
        'jpg'  => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png'  => 'image/png',
        'webp' => 'image/webp',
        'avif' => 'image/avif',
        'gif'  => 'image/gif',
        'svg'  => 'image/svg+xml',
    ];
    $mime = $mimeMap[$ext] ?? (@mime_content_type($imgPath) ?: 'image/jpeg');
    if ($wantsRaster && stripos($mime, 'svg') !== false) {
        return false;
    }

    $mtime = @filemtime($imgPath) ?: time();
    $etag = '"' . md5($imgPath . '|' . $size . '|' . $mtime) . '"';
    if (isset($_SERVER['HTTP_IF_NONE_MATCH']) && trim($_SERVER['HTTP_IF_NONE_MATCH']) === $etag) {
        http_response_code(304);
        exit;
    }
    header('Content-Type: ' . $mime);
    header('Content-Length: ' . $size);
    header('ETag: ' . $etag);
    header('Last-Modified: ' . gmdate('D, d M Y H:i:s', $mtime) . ' GMT');
    header('Cache-Control: public, max-age=3600, must-revalidate');
    @readfile($imgPath);
    exit;
}

if (!$id && !$queueId) {
    if ($wantsRaster) {
        serveFallbackPng("Media Entry", "2026", $type, $thumbDir, 'generic');
    }
    serveFallbackSvg("Media Entry", "2026", $type);
    exit;
}

$db = getDb();
$movie = null;

if ($queueId) {
    try {
        $stmtQ = $db->prepare("SELECT id, title, series_name, year, type, file_path, poster_path, backdrop_path FROM import_queue WHERE id = ?");
        $stmtQ->execute([$queueId]);
        $movie = $stmtQ->fetch();
    } catch (Exception $e) {}
}

if (!$movie && $id) {
    try {
        $stmt = $db->prepare("SELECT id, title, series_name, year, type, file_path, poster_path, backdrop_path FROM movies WHERE id = ?");
        $stmt->execute([$id]);
        $movie = $stmt->fetch();
    } catch (Exception $e) {}
}

if (!$movie) {
    if ($wantsRaster) {
        serveFallbackPng("Media Entry", "2026", $type, $thumbDir, $thumbKey ?: 'generic');
    }
    serveFallbackSvg("Media Entry", "2026", $type);
    exit;
}

$file = (string)($movie['file_path'] ?? '');
$fileDir = $file !== '' ? dirname($file) : '';

// 1. Live folder-wise cover art ALWAYS takes top priority (drop any image into the series folder!)
if ($fileDir !== '') {
    $folderCover = findFolderCoverArt($fileDir, $type);
    if ($folderCover !== null) {
        serveLocalImageFile($folderCover, $wantsRaster);
    }
}

// 2. Explicit poster/backdrop URL or local file path stored in DB
$targetUrl = ($type === 'backdrop')
    ? ($movie['backdrop_path'] ?: $movie['poster_path'])
    : ($movie['poster_path'] ?: $movie['backdrop_path']);

if (!empty($targetUrl) && strpos($targetUrl, 'thumb.php') === false) {
    if (preg_match('#^https?://#i', $targetUrl)) {
        // Offline-first local cache: download external cover once into thumbnails/ instead of 302-redirecting offline clients
        $extCacheFile = $thumbDir . '/ext_' . substr(md5($targetUrl), 0, 16) . '.jpg';
        if (!is_file($extCacheFile) || @filesize($extCacheFile) < 1000) {
            $ctx = stream_context_create([
                'http' => [
                    'timeout' => 3.5,
                    'header' => "User-Agent: MFlix/2.2\r\nAccept: image/*\r\n",
                ],
                'ssl' => ['verify_peer' => true, 'verify_peer_name' => true],
            ]);
            $rawImg = @file_get_contents($targetUrl, false, $ctx);
            if (is_string($rawImg) && strlen($rawImg) >= 1000 && strpos(substr($rawImg, 0, 32), '<html') === false) {
                $tmpExt = $extCacheFile . '.tmp.' . getmypid();
                if (@file_put_contents($tmpExt, $rawImg) !== false) {
                    @chmod($tmpExt, 0666);
                    @rename($tmpExt, $extCacheFile);
                }
            }
        }
        if (is_file($extCacheFile) && @filesize($extCacheFile) >= 1000) {
            serveLocalImageFile($extCacheFile, $wantsRaster);
        }
        // If offline and not yet cached, fall through cleanly to local keyframe/fallback PNG
    } else {
        // Confine local DB paths strictly to MFlix webroot, Big NVMe library, or Small SSD library
        $realTarget = @realpath($targetUrl);
        $allowedRoots = array_filter([@realpath(__DIR__), @realpath('/mnt/ssd_e/mflix'), @realpath('/home/mphatic/Videos/MFlix')]);
        if ($realTarget && is_file($realTarget)) {
            foreach ($allowedRoots as $ar) {
                if (strpos($realTarget, rtrim($ar, '/') . '/') === 0) {
                    serveLocalImageFile($realTarget, $wantsRaster);
                }
            }
        }
        $localPath = @realpath(__DIR__ . '/' . ltrim($targetUrl, '/'));
        $baseReal = @realpath(__DIR__);
        if ($localPath && $baseReal && strpos($localPath, rtrim($baseReal, '/') . '/') === 0 && is_file($localPath)) {
            serveLocalImageFile($localPath, $wantsRaster);
        }
    }
}

// 3. Cached fast keyframe snapshot (shared per series folder if series, else per video ID)
$cacheStem = $thumbKey;
if (!empty($movie['series_name']) && $type === 'poster') {
    $cacheStem = 's_' . substr(md5(strtolower(trim((string)$movie['series_name']))), 0, 12);
}
$thumbPath = $thumbDir . '/' . $cacheStem . '_' . $type . '.jpg';

if (!file_exists($thumbPath) || filesize($thumbPath) < 3000) {
    if ($file !== '' && is_file($file) && is_readable($file)) {
        $lockFile = $thumbDir . '/.' . $cacheStem . '_' . $type . '.lock';
        $lfp = @fopen($lockFile, 'c');
        if ($lfp) {
            @flock($lfp, LOCK_EX);
        }
        // Re-check after acquiring per-thumb lock
        if (!file_exists($thumbPath) || filesize($thumbPath) < 3000) {
            $scale = ($type === 'backdrop') ? 'scale=960:-2' : 'scale=480:-2';
            $tmpThumb = $thumbPath . '.tmp.' . getmypid() . '.jpg';
            // Fast input-seeking single keyframe capture (~120ms, hard 4s timeout)
            $cmd1 = "timeout 4 ffmpeg -y -loglevel error -ss 00:00:45 -i " . escapeshellarg($file)
                  . " -frames:v 1 -vf " . escapeshellarg($scale) . " -q:v 4 " . escapeshellarg($tmpThumb) . " 2>/dev/null";
            @exec($cmd1);
            if (!is_file($tmpThumb) || @filesize($tmpThumb) < 2500) {
                $cmd2 = "timeout 4 ffmpeg -y -loglevel error -ss 00:00:05 -i " . escapeshellarg($file)
                      . " -frames:v 1 -vf " . escapeshellarg($scale) . " -q:v 4 " . escapeshellarg($tmpThumb) . " 2>/dev/null";
                @exec($cmd2);
            }
            if (is_file($tmpThumb) && @filesize($tmpThumb) >= 2000) {
                @chmod($tmpThumb, 0666);
                @rename($tmpThumb, $thumbPath);
            } else {
                @unlink($tmpThumb);
            }
        }
        if ($lfp) {
            @flock($lfp, LOCK_UN);
            @fclose($lfp);
        }
    }
}

if (file_exists($thumbPath) && filesize($thumbPath) >= 2000) {
    serveLocalImageFile($thumbPath, $wantsRaster);
}

if (!empty($wantsRaster)) {
    serveFallbackPng($movie['series_name'] ?: ($movie['title'] ?? 'MFlix Video'), (string)($movie['year'] ?? '2026'), $type, $thumbDir, $thumbKey);
}

serveFallbackSvg($movie['series_name'] ?: ($movie['title'] ?? 'MFlix Video'), (string)($movie['year'] ?? '2026'), $type);

function serveFallbackPng($title, $year, $type, $thumbDir, $thumbKey) {
    $pngPath = $thumbDir . '/' . $thumbKey . '_' . $type . '_fallback.png';
    if (!file_exists($pngPath) || filesize($pngPath) < 500) {
        $w = ($type === 'backdrop') ? 640 : 400;
        $h = ($type === 'backdrop') ? 360 : 600;
        $safeTitle = substr(preg_replace('/[^\x20-\x7E]/', '', (string)$title), 0, 36) ?: 'MFlix Media';
        $py = 'import sys; from PIL import Image, ImageDraw; '
            . 'w,h,t,p = int(sys.argv[1]),int(sys.argv[2]),sys.argv[3],sys.argv[4]; '
            . 'img = Image.new("RGB",(w,h),(16,18,28)); d = ImageDraw.Draw(img); '
            . 'd.rectangle([0,0,w,6], fill=(229,9,20)); '
            . 'd.ellipse([w//2-44,h//2-64,w//2+44,h//2+24], outline=(229,9,20), width=4); '
            . 'd.text((24, h//2+46), t, fill=(241,245,249)); '
            . 'd.text((24, h//2+72), "MFLIX OFFLINE STREAM", fill=(229,9,20)); '
            . 'img.save(p, "PNG")';
        $cmd = "python3 -c " . escapeshellarg($py) . " {$w} {$h} " . escapeshellarg($safeTitle) . " " . escapeshellarg($pngPath) . " 2>/dev/null";
        @exec($cmd);
    }
    if (file_exists($pngPath) && filesize($pngPath) > 200) {
        header('Content-Type: image/png');
        header('Cache-Control: public, max-age=3600');
        readfile($pngPath);
        exit;
    }
    header('Content-Type: image/png');
    echo base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=');
    exit;
}

function serveFallbackSvg($title, $year, $type) {
    header('Content-Type: image/svg+xml');
    header('Cache-Control: public, max-age=3600');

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
