<?php
require_once 'db.php';

$id = $_GET['id'] ?? 0;
$db = getDb();
$stmt = $db->prepare("SELECT file_path FROM movies WHERE id = ?");
$stmt->execute([$id]);
$movie = $stmt->fetch();

if (!$movie || !file_exists($movie['file_path'])) {
    http_response_code(404);
    die('File not found');
}

$file = $movie['file_path'];
$fp = @fopen($file, 'rb');
if (!$fp) {
    http_response_code(500);
    die('Could not open file');
}

$size   = filesize($file);
$length = $size;
$start  = 0;
$end    = $size - 1;

// Set correct mime type based on extension
$ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
$mimeTypes = [
    'mp4' => 'video/mp4',
    'mkv' => 'video/x-matroska',
    'webm' => 'video/webm',
    'avi' => 'video/x-msvideo'
];
$mime = $mimeTypes[$ext] ?? 'application/octet-stream';

header("Content-Type: $mime");
header("Accept-Ranges: bytes");

if (isset($_SERVER['HTTP_RANGE'])) {
    $c_start = $start;
    $c_end   = $end;
    list(, $range) = explode('=', $_SERVER['HTTP_RANGE'], 2);
    if (strpos($range, ',') !== false) {
        http_response_code(416);
        header("Content-Range: bytes $start-$end/$size");
        exit;
    }
    if ($range == '-') {
        $c_start = $size - substr($range, 1);
    } else {
        $range  = explode('-', $range);
        $c_start = $range[0];
        $c_end   = (isset($range[1]) && is_numeric($range[1])) ? $range[1] : $size - 1;
    }
    $c_end = ($c_end > $end) ? $end : $c_end;
    if ($c_start > $c_end || $c_start > $size - 1 || $c_end >= $size) {
        http_response_code(416);
        header("Content-Range: bytes $start-$end/$size");
        exit;
    }
    $start  = $c_start;
    $end    = $c_end;
    $length = $end - $start + 1;
    http_response_code(206);
    header("Content-Range: bytes $start-$end/$size");
}

header("Content-Length: $length");
fseek($fp, $start);

$buffer = 1024 * 64; // 64kb buffer
while (!feof($fp) && ($p = ftell($fp)) <= $end) {
    if ($p + $buffer > $end) {
        $buffer = $end - $p + 1;
    }
    set_time_limit(0);
    echo fread($fp, $buffer);
    flush();
}
fclose($fp);
?>
