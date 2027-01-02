<?php
/**
 * mobile_api.php — Dedicated Local-Only Native Mobile Backend for MFlix Flutter APK.
 *
 * Architecture & Features:
 *   1. Strictly Local-Network Only (rejects non-LAN / Cloudflare requests to guarantee 0 mobile data usage).
 *   2. Zero-Config Radar Auto-Discovery Beacon (`action=beacon`) for instant gateway detection.
 *   3. One-Time Master Password Pairing (`action=pair`) issuing a 256-bit cryptographic token.
 *   4. Fast Mobile Catalog API (`action=catalog`) optimized for Flutter mobile rendering:
 *      - Hero Carousel (featured top rated anime & movies)
 *      - Continue Watching (synchronized watch progress per device)
 *      - Anime Series with Episode Sheets (Detective Conan, Bleach, Sakamoto Days, Slime, etc.)
 *      - Standalone Movies
 *   5. RFC 7233 HTTP Range Streaming (`action=stream`) for instant <250ms hardware playback.
 *   6. Full File Binary Download (`action=download`) for smart 10-item caching & offline vault.
 *   7. Watch Progress Synchronization (`action=progress`).
 */

require_once __DIR__ . '/db.php';
if (session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}
require_once '/var/www/html/mobile_cloud_guard.php';
require_once '/var/www/html/gateway_qr_lib.php';

header('Cache-Control: no-store, no-cache, must-revalidate');
header('Pragma: no-cache');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Content-Type, X-MFlix-Token, X-Device-Id, Range');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

if (!isStrictLocalLanClient() && !isCloudflareTunnelRequest()) {
    header('Content-Type: application/json');
    http_response_code(403);
    echo json_encode([
        'ok'    => false,
        'error' => 'MFlix Mobile API denies external public IPs outside Local Wi-Fi / paired Cloud Tunnel.'
    ]);
    exit;
}

/**
 * Retrieve master password from CI guard or default
 */
function getMasterPassword(): string {
    static $pwd = null;
    if ($pwd !== null) return $pwd;
    if (function_exists('gwQrMasterPassword')) {
        $pwd = gwQrMasterPassword();
        if ($pwd !== '') return $pwd;
    }
    $envVal = getenv('GATEWAY_MASTER_PASSWORD');
    if (is_string($envVal) && trim($envVal) !== '') {
        $pwd = trim($envVal);
        return $pwd;
    }
    foreach (['/etc/mphatic-gateway.env', '/home/mphatic/.config/mphatic-gateway/gateway.env', '/var/www/html/.env'] as $envPath) {
        if (!is_readable($envPath)) continue;
        foreach ((array)@file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === '#') continue;
            if (strpos($line, 'GATEWAY_MASTER_PASSWORD=') === 0) {
                $val = trim(substr($line, strlen('GATEWAY_MASTER_PASSWORD=')), " \t\n\r\0\x0B\"'");
                if ($val !== '') {
                    $pwd = $val;
                    return $pwd;
                }
            }
        }
    }
    $guardPath = '/var/www/html/ci_guard.php';
    if (file_exists($guardPath)) {
        $content = file_get_contents($guardPath);
        if (preg_match('/\$MASTER_PASSWORD\s*=\s*[\'"]([^\'"]+)[\'"]/', $content, $m)) {
            $pwd = $m[1];
            return $pwd;
        }
    }
    $pwd = '';
    return $pwd;
}

/**
 * Ensure device pairing table exists in mflix.db
 */
function ensurePairedDevicesTable(PDO $db): void {
    $db->exec("
        CREATE TABLE IF NOT EXISTS paired_devices (
            device_id TEXT PRIMARY KEY,
            device_name TEXT NOT NULL,
            device_model TEXT DEFAULT '',
            token_hash TEXT NOT NULL,
            last_ip TEXT DEFAULT '',
            paired_at TEXT NOT NULL,
            last_seen_at TEXT NOT NULL
        )
    ");
}

/**
 * Validate mobile auth token
 */
function authenticateMobileClient(PDO $db): ?array {
    $token = $_SERVER['HTTP_X_MFLIX_TOKEN'] ?? $_REQUEST['token'] ?? '';
    $deviceId = $_SERVER['HTTP_X_DEVICE_ID'] ?? $_REQUEST['device_id'] ?? '';
    if (empty($token)) {
        return null;
    }
    ensurePairedDevicesTable($db);
    $tokenHash = hash('sha256', $token);

    if (!empty($deviceId)) {
        $stmt = $db->prepare("SELECT * FROM paired_devices WHERE device_id = ? AND token_hash = ? LIMIT 1");
        $stmt->execute([$deviceId, $tokenHash]);
        $device = $stmt->fetch();
    } else {
        $stmt = $db->prepare("SELECT * FROM paired_devices WHERE token_hash = ? LIMIT 1");
        $stmt->execute([$tokenHash]);
        $device = $stmt->fetch();
    }

    if ($device) {
        $remoteIp = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
        $lastSeenTs = strtotime((string)($device['last_seen_at'] ?? '')) ?: 0;
        if (($device['last_ip'] ?? '') !== $remoteIp || (time() - $lastSeenTs) > 30) {
            try {
                $upStmt = $db->prepare("UPDATE paired_devices SET last_seen_at = datetime('now'), last_ip = ? WHERE device_id = ?");
                $upStmt->execute([$remoteIp, $device['device_id']]);
            } catch (Throwable $e) {
                // Non-fatal telemetry write; never fail an authenticated stream/catalog call on transient lock
            }
        }
        return $device;
    }
    return null;
}

// Route Handling
$action = $_REQUEST['action'] ?? 'beacon';
$db = getDb();

switch ($action) {

    // ─────────────────────────────────────────────────────────────────────────
    // 1. BEACON / DISCOVERY PROBE
    // ─────────────────────────────────────────────────────────────────────────
    case 'beacon':
        ensurePairedDevicesTable($db);
        $device = authenticateMobileClient($db);
        if (isCloudflareTunnelRequest() && !$device) {
            header('Content-Type: application/json');
            http_response_code(403);
            echo json_encode(['ok' => false, 'error' => 'Paired device token required over Cloud Tunnel.']);
            exit;
        }
        $totalItems = (int)$db->query("SELECT COUNT(*) FROM movies WHERE is_available = 1")->fetchColumn();
        $totalSeries = (int)$db->query("SELECT COUNT(DISTINCT series_name) FROM movies WHERE is_available = 1 AND series_name IS NOT NULL AND series_name != ''")->fetchColumn();
        $physLanIp = detectGatewayPhysicalLanIp();
        $netInfo = function_exists('gwQrDetectNetwork') ? gwQrDetectNetwork(false, false) : ['ssid' => ''];

        header('Content-Type: application/json');
        echo json_encode([
            'ok'             => true,
            'service'        => 'MFLIX_GATEWAY_V1',
            'name'           => 'MFlix Cinema & Anime Gateway',
            'version'        => '1.2.0',
            'gateway_id'     => hash('sha256', gethostname() . getMasterPassword()),
            'lan_ip'         => $physLanIp ?: ($_SERVER['SERVER_ADDR'] ?? '192.168.0.10'),
            'wifi_ssid'      => (string)($netInfo['ssid'] ?? ''),
            'hostname'       => 'mphatic.local',
            'http_port'      => (int)($_SERVER['SERVER_PORT'] ?? 80),
            'items_count'    => $totalItems,
            'series_count'   => $totalSeries,
            'requires_auth'  => true,
            'token_valid'    => ($device !== null),
            'via_cloud'      => isCloudflareTunnelRequest(),
            'timestamp'      => time()
        ]);
        exit;

    // ─────────────────────────────────────────────────────────────────────────
    // 2. ONE-TIME PAIRING (Strictly Local LAN Only)
    // ─────────────────────────────────────────────────────────────────────────
    case 'pair':
        enforcePairingLocalOnly();
        ensurePairedDevicesTable($db);
        $password    = trim($_POST['password'] ?? $_GET['password'] ?? '');
        $deviceId    = trim($_POST['device_id'] ?? $_GET['device_id'] ?? '');
        $deviceName  = trim($_POST['device_name'] ?? $_GET['device_name'] ?? 'Android Phone');
        $deviceModel = trim($_POST['device_model'] ?? $_GET['device_model'] ?? 'Galaxy A17');

        if (empty($password)) {
            header('Content-Type: application/json');
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'Password is required.']);
            exit;
        }

        $masterPassword = getMasterPassword();
        if ($masterPassword === '' || !hash_equals($masterPassword, $password)) {
            header('Content-Type: application/json');
            http_response_code(401);
            echo json_encode(['ok' => false, 'error' => 'Incorrect master password.']);
            exit;
        }

        if (empty($deviceId)) {
            $deviceId = 'device_' . bin2hex(random_bytes(8));
        }

        $token = bin2hex(random_bytes(32)); // 256-bit token
        $tokenHash = hash('sha256', $token);
        $now = date('Y-m-d H:i:s');
        $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';

        $ins = $db->prepare("
            INSERT INTO paired_devices (device_id, device_name, device_model, token_hash, last_ip, paired_at, last_seen_at)
            VALUES (?, ?, ?, ?, ?, ?, ?)
            ON CONFLICT(device_id) DO UPDATE SET
                device_name = excluded.device_name,
                device_model = excluded.device_model,
                token_hash = excluded.token_hash,
                last_ip = excluded.last_ip,
                last_seen_at = excluded.last_seen_at
        ");
        $ins->execute([$deviceId, $deviceName, $deviceModel, $tokenHash, $ip, $now, $now]);

        header('Content-Type: application/json');
        echo json_encode([
            'ok'          => true,
            'token'       => $token,
            'device_id'   => $deviceId,
            'device_name' => $deviceName,
            'gateway_id'  => hash('sha256', gethostname() . $masterPassword),
            'message'     => 'Pairing successful! Welcome to MFlix Cinema.'
        ]);
        exit;

    // ─────────────────────────────────────────────────────────────────────────
    // 2b. 1-SCAN SIGNED QR PAIRING (Strictly Local LAN Only — Zero Typing)
    // ─────────────────────────────────────────────────────────────────────────
    case 'qr_pair':
        enforcePairingLocalOnly();
        ensurePairedDevicesTable($db);
        $rawBody = @file_get_contents('php://input');
        $jsonBody = is_string($rawBody) && trim($rawBody) !== '' ? @json_decode($rawBody, true) : [];
        $input = is_array($jsonBody) ? array_merge($_GET, $_POST, $jsonBody) : array_merge($_GET, $_POST);

        $ticket      = trim((string)($input['ticket'] ?? $input['q'] ?? ''));
        $deviceId    = trim((string)($input['device_id'] ?? ''));
        $deviceName  = trim((string)($input['device_name'] ?? 'Android Phone'));
        $deviceModel = trim((string)($input['device_model'] ?? 'Android'));

        if (!gwQrVerifyTicket('mflix', $ticket)) {
            header('Content-Type: application/json');
            http_response_code(401);
            echo json_encode(['ok' => false, 'error' => 'QR ticket expired or invalid. Refresh QR on MFlix PC and scan again.']);
            exit;
        }

        if ($deviceId === '') {
            $deviceId = 'mflix_' . bin2hex(random_bytes(8));
        }

        $token = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $token);
        $now = date('Y-m-d H:i:s');
        $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';

        $ins = $db->prepare("
            INSERT INTO paired_devices (device_id, device_name, device_model, token_hash, last_ip, paired_at, last_seen_at)
            VALUES (?, ?, ?, ?, ?, ?, ?)
            ON CONFLICT(device_id) DO UPDATE SET
                device_name = excluded.device_name,
                device_model = excluded.device_model,
                token_hash = excluded.token_hash,
                last_ip = excluded.last_ip,
                last_seen_at = excluded.last_seen_at
        ");
        $ins->execute([$deviceId, $deviceName, $deviceModel, $tokenHash, $ip, $now, $now]);

        $net = gwQrDetectNetwork(false, false);
        $totalItems = (int)$db->query("SELECT COUNT(*) FROM movies WHERE is_available = 1")->fetchColumn();
        $totalSeries = (int)$db->query("SELECT COUNT(DISTINCT series_name) FROM movies WHERE is_available = 1 AND series_name IS NOT NULL AND series_name != ''")->fetchColumn();

        header('Content-Type: application/json');
        echo json_encode([
            'ok'           => true,
            'service'      => 'MFLIX_GATEWAY_V1',
            'token'        => $token,
            'device_id'    => $deviceId,
            'device_name'  => $deviceName,
            'gateway_id'   => hash('sha256', gethostname() . getMasterPassword()),
            'lan_ip'       => $net['lan_ip'],
            'wifi_ssid'    => $net['ssid'],
            'items_count'  => $totalItems,
            'series_count' => $totalSeries,
            'message'      => 'QR Pairing successful! Welcome to MFlix Cinema.'
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        exit;

    // ─────────────────────────────────────────────────────────────────────────
    // 3. VERIFY TOKEN
    // ─────────────────────────────────────────────────────────────────────────
    case 'verify_token':
        $device = authenticateMobileClient($db);
        header('Content-Type: application/json');
        if ($device) {
            echo json_encode(['ok' => true, 'valid' => true, 'device' => $device]);
        } else {
            http_response_code(401);
            echo json_encode(['ok' => false, 'valid' => false, 'error' => 'Token invalid or revoked.']);
        }
        exit;

    // ─────────────────────────────────────────────────────────────────────────
    // 4. MOBILE CATALOG (Hero Carousel, Continue Watching, Series & Episodes)
    // ─────────────────────────────────────────────────────────────────────────
    case 'catalog':
        $device = authenticateMobileClient($db);
        if (!$device) {
            header('Content-Type: application/json');
            http_response_code(401);
            echo json_encode(['ok' => false, 'error' => 'Unauthorized. Please pair device first.']);
            exit;
        }

        $deviceId = $device['device_id'];

        // 4.1 All available entries verified playable on disk
        $stmt = $db->query("
            SELECT id, title, year, rating, overview, poster_path, backdrop_path, genres, runtime, file_path, file_size, type, season, episode, series_name, episode_title, added_at
            FROM movies
            WHERE is_available = 1
            ORDER BY series_name ASC, season ASC, episode ASC, title ASC
        ");
        $rawEntries = $stmt->fetchAll();
        $allEntries = [];
        $archStmt = $db->prepare("
            INSERT INTO deleted_files (original_id, title, series_name, season, episode, episode_title, file_path, file_size, poster_path, backdrop_path, type, reason)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $ssdMounted = is_dir('/mnt/ssd_e/mflix');
        foreach ($rawEntries as $row) {
            $fp = $row['file_path'] ?? '';
            // CRITICAL MOUNT GUARD: Never wipe movies or watch_progress when Second SSD is temporarily unmounted!
            if (!$ssdMounted && strpos($fp, '/mnt/ssd_e/') === 0) {
                unset($row['file_path']);
                $allEntries[] = $row;
                continue;
            }
            $reason = null;
            if (empty($fp) || !file_exists($fp) || !is_file($fp)) {
                $reason = 'Missing physical file on disk';
            } elseif (!is_readable($fp)) {
                $reason = 'Permission denied (unreadable by gateway)';
            } elseif ((@filesize($fp) ?: 0) < 10240) {
                $reason = 'Empty or truncated file (< 10 KB)';
            }
            if ($reason !== null) {
                if (!empty($fp)) {
                    $db->prepare("DELETE FROM deleted_files WHERE file_path = ?")->execute([$fp]);
                }
                $archStmt->execute([
                    $row['id'], $row['title'], $row['series_name'] ?? null, $row['season'] ?? null,
                    $row['episode'] ?? null, $row['episode_title'] ?? null, $fp,
                    $row['file_size'] ?? 0, $row['poster_path'] ?? null, $row['backdrop_path'] ?? null,
                    $row['type'] ?? 'movie', $reason
                ]);
                $db->prepare("DELETE FROM movies WHERE id = ?")->execute([$row['id']]);
                $db->prepare("DELETE FROM watch_progress WHERE movie_id = ?")->execute([$row['id']]);
                continue;
            }
            unset($row['file_path']);
            $allEntries[] = $row;
        }

        // 4.2 Watch progress for this device
        $progStmt = $db->prepare("
            SELECT wp.movie_id, wp.position, wp.duration, wp.updated_at, m.title, m.series_name, m.season, m.episode, m.poster_path, m.backdrop_path, m.type
            FROM watch_progress wp
            JOIN movies m ON wp.movie_id = m.id
            WHERE wp.device_id = ? AND wp.position > 10 AND (wp.duration == 0 OR (wp.position / wp.duration) < 0.95)
            ORDER BY wp.updated_at DESC
            LIMIT 10
        ");
        $progStmt->execute([$deviceId]);
        $continueWatching = $progStmt->fetchAll();

        // 4.3 Group entries into Series vs Movies
        $seriesMap = [];
        $standaloneMovies = [];

        foreach ($allEntries as $item) {
            $isSeries = !empty($item['series_name']) || $item['type'] === 'anime' || $item['type'] === 'series';
            $sName = !empty($item['series_name']) ? $item['series_name'] : ($isSeries ? $item['title'] : null);

            if ($sName) {
                if (!isset($seriesMap[$sName])) {
                    $seriesMap[$sName] = [
                        'series_name'   => $sName,
                        'type'          => $item['type'] ?: 'anime',
                        'year'          => $item['year'],
                        'rating'        => $item['rating'],
                        'overview'      => $item['overview'],
                        'poster_path'   => $item['poster_path'],
                        'backdrop_path' => $item['backdrop_path'],
                        'genres'        => $item['genres'],
                        'episode_count' => 0,
                        'episodes'      => []
                    ];
                }
                $seriesMap[$sName]['episode_count']++;
                $seriesMap[$sName]['episodes'][] = [
                    'id'            => (int)$item['id'],
                    'title'         => $item['title'],
                    'season'        => (int)($item['season'] ?: 1),
                    'episode'       => (int)($item['episode'] ?: 1),
                    'episode_title' => $item['episode_title'] ?: "Episode " . ($item['episode'] ?: 1),
                    'runtime'       => (int)($item['runtime'] ?: 0),
                    'file_size'     => (int)$item['file_size'],
                    'rating'        => (float)($item['rating'] ?: 0),
                    'overview'      => $item['overview'],
                    'added_at'      => $item['added_at']
                ];
            } else {
                $standaloneMovies[] = [
                    'id'            => (int)$item['id'],
                    'title'         => $item['title'],
                    'year'          => $item['year'],
                    'rating'        => $item['rating'],
                    'overview'      => $item['overview'],
                    'poster_path'   => $item['poster_path'],
                    'backdrop_path' => $item['backdrop_path'],
                    'genres'        => $item['genres'],
                    'runtime'       => (int)($item['runtime'] ?: 0),
                    'file_size'     => (int)$item['file_size'],
                    'type'          => 'movie',
                    'added_at'      => $item['added_at']
                ];
            }
        }

        $seriesList = array_values($seriesMap);

        // 4.4 Featured Hero Items (top rated anime series or movies)
        $featured = [];
        $heroCandidates = !empty($seriesList) ? $seriesList : $standaloneMovies;
        // Pick up to 5 highest rated or prominent items
        usort($heroCandidates, function($a, $b) {
            return ($b['rating'] ?? 0) <=> ($a['rating'] ?? 0);
        });
        $featured = array_slice($heroCandidates, 0, 5);

        header('Content-Type: application/json');
        echo json_encode([
            'ok'                => true,
            'featured'          => $featured,
            'continue_watching' => $continueWatching,
            'series'            => $seriesList,
            'movies'            => $standaloneMovies,
            'total_items'       => count($allEntries),
            'timestamp'         => time()
        ]);
        exit;

    // ─────────────────────────────────────────────────────────────────────────
    // 5. GET OR UPDATE WATCH PROGRESS
    // ─────────────────────────────────────────────────────────────────────────
    case 'progress':
        $device = authenticateMobileClient($db);
        if (!$device) {
            header('Content-Type: application/json');
            http_response_code(401);
            echo json_encode(['ok' => false, 'error' => 'Unauthorized.']);
            exit;
        }

        $deviceId = $device['device_id'];
        $movieId = (int)($_REQUEST['movie_id'] ?? 0);

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $position = max(0, (float)($_POST['position'] ?? 0));
            $duration = max(0, (float)($_POST['duration'] ?? 0));

            if ($movieId > 0) {
                $stmt = $db->prepare("
                    INSERT INTO watch_progress (movie_id, device_id, position, duration, updated_at)
                    VALUES (?, ?, ?, ?, datetime('now'))
                    ON CONFLICT(movie_id, device_id) DO UPDATE SET
                        position = excluded.position,
                        duration = excluded.duration,
                        updated_at = excluded.updated_at
                ");
                $stmt->execute([$movieId, $deviceId, $position, $duration]);
            }
            header('Content-Type: application/json');
            echo json_encode(['ok' => true, 'saved' => true, 'position' => $position]);
            exit;
        } else {
            $stmt = $db->prepare("SELECT position, duration, updated_at FROM watch_progress WHERE movie_id = ? AND device_id = ?");
            $stmt->execute([$movieId, $deviceId]);
            $row = $stmt->fetch();
            header('Content-Type: application/json');
            echo json_encode([
                'ok'       => true,
                'position' => $row ? (float)$row['position'] : 0,
                'duration' => $row ? (float)$row['duration'] : 0
            ]);
            exit;
        }

    // ─────────────────────────────────────────────────────────────────────────
    // 6. RANGE-SUPPORTED STREAMING (Internal Player)
    // ─────────────────────────────────────────────────────────────────────────
    case 'stream':
        $device = authenticateMobileClient($db);
        if (!$device) {
            header('Content-Type: application/json');
            http_response_code(401);
            echo json_encode(['ok' => false, 'error' => 'Unauthorized.']);
            exit;
        }

        $movieId = (int)($_GET['id'] ?? 0);
        $stmt = $db->prepare("SELECT id, title, file_path, file_size FROM movies WHERE id = ?");
        $stmt->execute([$movieId]);
        $movie = $stmt->fetch();

        if (!$movie || !file_exists($movie['file_path'])) {
            http_response_code(404);
            die("Video file not found or unavailable.");
        }

        $filePath = $movie['file_path'];
        $fileSize = filesize($filePath);
        $ext = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
        $mime = ($ext === 'webm') ? 'video/webm' : (($ext === 'mkv') ? 'video/x-matroska' : 'video/mp4');
        $forceCompat = !empty($_GET['compat']) || !empty($_GET['force_transcode']);
        $audioTrack = isset($_GET['audio_track']) ? max(0, (int)$_GET['audio_track']) : 0;
        $quality = strtolower((string)($_GET['quality'] ?? 'auto'));
        $startSec = isset($_GET['start']) ? max(0.0, (float)$_GET['start']) : 0.0;

        // Auto-remux anime MP4 & MKV quirks (1080p L<4.0, 10-bit HEVC, or non-browser audio) using cached ffprobe
        $needsCompatRemux = $forceCompat || $audioTrack > 0 || ($quality !== 'auto' && $quality !== 'original') || $startSec > 0.0;
        $isBadH264Level = false;
        $isHeAac = false;
        $is10Bit = false;
        $isUnsupportedMobileAudio = false;
        $videoCodec = 'h264';
        if (in_array($ext, ['mp4', 'mkv', 'avi', 'mov', 'ts'], true) || $needsCompatRemux) {
            $stFile = @stat($filePath);
            $sig = $stFile ? ($stFile['size'] . '|' . $stFile['mtime']) : '';
            $cacheDir = '/tmp/mflix_probe_cache';
            if (!is_dir($cacheDir)) @mkdir($cacheDir, 0777, true);
            $cacheFile = $cacheDir . '/' . md5($filePath) . '.json';
            $probe = null;
            if ($sig !== '' && is_file($cacheFile)) {
                $cached = @json_decode((string)@file_get_contents($cacheFile), true);
                if (is_array($cached) && ($cached['sig'] ?? '') === $sig && !empty($cached['probe'])) {
                    $probe = $cached['probe'];
                }
            }
            if ($probe === null) {
                $probeRaw = @shell_exec("ffprobe -v quiet -print_format json -show_format -show_streams " . escapeshellarg($filePath));
                $probe = $probeRaw ? @json_decode($probeRaw, true) : null;
                if (is_array($probe) && $sig !== '') {
                    @file_put_contents($cacheFile, json_encode(['sig' => $sig, 'probe' => $probe]), LOCK_EX);
                }
            }
            if ($probe && !empty($probe['streams'])) {
                foreach ($probe['streams'] as $st) {
                    if (($st['codec_type'] ?? '') === 'video' && ($st['disposition']['attached_pic'] ?? 0) == 0) {
                        $videoCodec = strtolower((string)($st['codec_name'] ?? 'h264'));
                        $vPix = strtolower((string)($st['pix_fmt'] ?? ''));
                        $vProf = strtolower((string)($st['profile'] ?? ''));
                        $vLvl = (int)($st['level'] ?? 40);
                        $vW = (int)($st['width'] ?? 0);
                        $vH = (int)($st['height'] ?? 0);
                        if (strpos($vPix, '10') !== false || strpos($vProf, '10') !== false) $is10Bit = true;
                        if ($videoCodec === 'h264' && ($vW > 1280 || $vH > 720) && $vLvl > 0 && $vLvl < 40) $isBadH264Level = true;
                        break;
                    }
                }
                $aList = [];
                foreach ($probe['streams'] as $st) {
                    if (($st['codec_type'] ?? '') === 'audio') $aList[] = $st;
                }
                $a0 = $aList[$audioTrack] ?? ($aList[0] ?? null);
                if ($a0) {
                    $aCodec = strtolower((string)($a0['codec_name'] ?? 'aac'));
                    $aProf = strtolower((string)($a0['profile'] ?? ''));
                    if ($aCodec === 'aac' && strpos($aProf, 'he-aac') !== false) $isHeAac = true;
                    if (!in_array($aCodec, ['aac', 'mp3', 'opus', 'vorbis', 'flac'], true)) $isUnsupportedMobileAudio = true;
                }
            }
            if ($isBadH264Level || $is10Bit || $isUnsupportedMobileAudio) {
                $needsCompatRemux = true;
            }
        }

        if ($needsCompatRemux) {
            if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'HEAD') {
                header("Content-Type: video/mp4");
                header("Cache-Control: no-cache, no-store, must-revalidate");
                exit;
            }
            // Prefer local Intel VAAPI Hardware Worker on 127.0.0.1:45457 for zero-lag 1080p HW transcoding
            $workerKeyPath = __DIR__ . '/.hwstream_key';
            $workerKey = is_file($workerKeyPath) ? trim((string)@file_get_contents($workerKeyPath)) : '';
            if ($workerKey !== '') {
                $sock = @stream_socket_client('tcp://127.0.0.1:45457', $errno, $errstr, 1.5);
                if ($sock) {
                    $qs = http_build_query([
                        'id' => $movieId,
                        'start' => sprintf('%.2f', $startSec),
                        'audio_track' => $audioTrack,
                        'quality' => $quality,
                        'hevc' => '1',
                        'force_transcode' => !empty($_GET['force_transcode']) ? '1' : '0',
                    ]);
                    fwrite($sock, "GET /stream?{$qs} HTTP/1.1\r\nHost: 127.0.0.1:45457\r\nX-MFlix-Worker-Key: {$workerKey}\r\nConnection: close\r\n\r\n");
                    stream_set_timeout($sock, 15);
                    $statusLine = fgets($sock);
                    if ($statusLine !== false && preg_match('/HTTP\/1\.[01]\s+200/', $statusLine)) {
                        while (($hdr = fgets($sock)) !== false) {
                            if (trim($hdr) === '') break;
                        }
                        header("Content-Type: video/mp4");
                        header("Cache-Control: no-cache, no-store, must-revalidate");
                        header("X-Accel-Buffering: no");
                        while (ob_get_level() > 0) ob_end_clean();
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
            $esc = escapeshellarg($filePath);
            $ssArg = $startSec > 0 ? "-ss " . sprintf("%.2f", $startSec) : "";
            $vParam = ($videoCodec !== 'h264' || $is10Bit || !empty($_GET['force_transcode']))
                ? "-c:v libx264 -preset veryfast -tune zerolatency -crf 23 -pix_fmt yuv420p -profile:v high -level:v 4.1 -threads 0"
                : ($isBadH264Level ? "-c:v copy -bsf:v h264_metadata=level=4.1" : "-c:v copy");
            $aParam = ($isHeAac || $forceCompat) ? "-c:a aac -ac 2 -b:a 192k" : "-c:a copy";
            $cmd = "ffmpeg -hide_banner -loglevel quiet {$ssArg} -i {$esc} -map 0:v:0 -map 0:a:{$audioTrack}? -map_chapters -1 -dn -sn {$vParam} {$aParam} -avoid_negative_ts make_zero -movflags frag_keyframe+empty_moov+default_base_moof -f mp4 pipe:1";
            header("Content-Type: video/mp4");
            header("Cache-Control: no-cache, no-store, must-revalidate");
            header("X-Accel-Buffering: no");
            while (ob_get_level() > 0) ob_end_clean();
            $proc = proc_open($cmd, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['file', '/dev/null', 'a']], $pipes);
            if (!$proc) {
                http_response_code(500);
                die("Transcode pipeline failed.");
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
                $chunk = fread($pipes[1], 65536);
                if ($chunk !== false && strlen($chunk) > 0) {
                    echo $chunk;
                    flush();
                }
            }
            @fclose($pipes[1]);
            @proc_terminate($proc);
            @proc_close($proc);
            exit;
        }

        $fp = @fopen($filePath, 'rb');
        if (!$fp) {
            http_response_code(500);
            die("Could not open video file.");
        }

        $start = 0;
        $end = $fileSize - 1;

        header("Content-Type: $mime");
        header("Accept-Ranges: bytes");
        header("Cache-Control: private, max-age=3600");

        if (isset($_SERVER['HTTP_RANGE'])) {
            $range = $_SERVER['HTTP_RANGE'];
            if (preg_match('/bytes=(\d+)-(\d*)/', $range, $matches)) {
                $start = (float)$matches[1];
                if ($matches[2] !== '') {
                    $end = (float)$matches[2];
                }
            }
            if ($end >= $fileSize) {
                $end = $fileSize - 1;
            }
            if ($start > $end || $start >= $fileSize) {
                http_response_code(416);
                header("Content-Range: bytes */$fileSize");
                exit;
            }
            http_response_code(206);
            header("Content-Range: bytes $start-$end/$fileSize");
        }

        $length = $end - $start + 1;
        header("Content-Length: $length");
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'HEAD') {
            fclose($fp);
            exit;
        }

        fseek($fp, (int)$start);
        set_time_limit(0);
        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        $buffer = 128 * 1024; // 128KB chunks for high-throughput LAN Wi-Fi
        while (!feof($fp) && ($pos = ftell($fp)) <= $end && !connection_aborted()) {
            if ($pos + $buffer > $end) {
                $buffer = $end - $pos + 1;
            }
            echo fread($fp, $buffer);
            flush();
        }
        fclose($fp);
        exit;

    // ─────────────────────────────────────────────────────────────────────────
    // 7. FULL FILE DOWNLOAD (For 10-Item Smart Cache & Offline Vault)
    // ─────────────────────────────────────────────────────────────────────────
    case 'download':
        $device = authenticateMobileClient($db);
        if (!$device) {
            header('Content-Type: application/json');
            http_response_code(401);
            echo json_encode(['ok' => false, 'error' => 'Unauthorized.']);
            exit;
        }

        $movieId = (int)($_GET['id'] ?? 0);
        $stmt = $db->prepare("SELECT id, title, file_path, file_size FROM movies WHERE id = ?");
        $stmt->execute([$movieId]);
        $movie = $stmt->fetch();

        if (!$movie || !file_exists($movie['file_path'])) {
            http_response_code(404);
            die("File not found.");
        }

        $filePath = $movie['file_path'];
        $fileName = basename($filePath);
        $fileSize = filesize($filePath);
        $ext = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
        $mime = ($ext === 'webm') ? 'video/webm' : (($ext === 'mkv') ? 'video/x-matroska' : 'video/mp4');

        $dlStart = 0;
        $dlEnd = $fileSize - 1;
        header("Content-Type: $mime");
        header("Content-Disposition: attachment; filename=\"" . rawurlencode($fileName) . "\"");
        header("Accept-Ranges: bytes");
        header("Cache-Control: private, max-age=86400");

        if (isset($_SERVER['HTTP_RANGE']) && preg_match('/bytes=(\d+)-(\d*)/', $_SERVER['HTTP_RANGE'], $rm)) {
            $dlStart = (int)$rm[1];
            if ($rm[2] !== '') {
                $dlEnd = min($fileSize - 1, (int)$rm[2]);
            }
            if ($dlStart > $dlEnd || $dlStart >= $fileSize) {
                http_response_code(416);
                header("Content-Range: bytes */$fileSize");
                exit;
            }
            http_response_code(206);
            header("Content-Range: bytes $dlStart-$dlEnd/$fileSize");
        }
        $dlLength = $dlEnd - $dlStart + 1;
        header("Content-Length: $dlLength");
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'HEAD') {
            exit;
        }

        $fp = fopen($filePath, 'rb');
        fseek($fp, $dlStart);
        set_time_limit(0);
        while (ob_get_level() > 0) ob_end_clean();
        $buffer = 256 * 1024; // 256KB download chunks
        while (!feof($fp) && ($pos = ftell($fp)) <= $dlEnd && !connection_aborted()) {
            $toRead = min($buffer, $dlEnd - $pos + 1);
            echo fread($fp, $toRead);
            flush();
        }
        fclose($fp);
        exit;

    // ─────────────────────────────────────────────────────────────────────────
    // 8. THUMBNAIL PROXY (Always raster JPEG/PNG for Flutter Image.network)
    // ─────────────────────────────────────────────────────────────────────────
    case 'thumb':
        if (isCloudflareTunnelRequest() && !authenticateMobileClient($db)) {
            header('Content-Type: application/json');
            http_response_code(401);
            echo json_encode(['ok' => false, 'error' => 'Unauthorized thumbnail request.']);
            exit;
        }
        $movieId = (int)($_GET['id'] ?? 0);
        $thumbType = $_GET['type'] ?? 'poster';
        // Forward to thumb.php with raster PNG fallback guaranteed
        $_GET['id'] = $movieId;
        $_GET['type'] = $thumbType;
        $_GET['format'] = 'png';
        define('MFLIX_MOBILE_THUMB_PROXY', true);
        require __DIR__ . '/thumb.php';
        exit;

    default:
        header('Content-Type: application/json');
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => "Unknown action: {$action}"]);
        exit;
}

