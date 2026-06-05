<?php
require_once 'db.php';

$id = (int)($_GET['id'] ?? 0);
if (!$id) {
    header('Content-Type: image/png');
    readfile(__DIR__ . '/icon.png');
    exit;
}

$db = getDb();
$stmt = $db->prepare("SELECT file_path, poster_path FROM movies WHERE id = ?");
$stmt->execute([$id]);
$movie = $stmt->fetch();

if (!$movie) {
    header('Content-Type: image/png');
    readfile(__DIR__ . '/icon.png');
    exit;
}

$thumbDir = __DIR__ . '/thumbnails';
if (!is_dir($thumbDir)) {
    mkdir($thumbDir, 0777, true);
}

$thumbPath = $thumbDir . '/' . $id . '.jpg';

if (!file_exists($thumbPath)) {
    if (!empty($movie['poster_path']) && file_exists(__DIR__ . $movie['poster_path'])) {
        $thumbPath = __DIR__ . $movie['poster_path'];
    } else {
        $file = $movie['file_path'];
        if (file_exists($file)) {
            // Attempt to extract frame at 5 minutes in, fallback to 1 minute, fallback to 10 seconds
            $times = ['00:05:00', '00:01:00', '00:00:10'];
            foreach ($times as $t) {
                $cmd = escapeshellcmd("ffmpeg -y -ss $t -i ") . escapeshellarg($file) . escapeshellcmd(" -vframes 1 -q:v 2 ") . escapeshellarg($thumbPath) . " 2>&1";
                exec($cmd);
                if (file_exists($thumbPath) && filesize($thumbPath) > 0) {
                    break;
                }
            }
        }
    }
}

if (file_exists($thumbPath) && filesize($thumbPath) > 0) {
    header('Content-Type: image/jpeg');
    readfile($thumbPath);
} else {
    header('Content-Type: image/png');
    readfile(__DIR__ . '/icon.png');
}
?>
