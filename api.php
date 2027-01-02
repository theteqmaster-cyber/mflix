<?php
require_once('/var/www/html/ci_guard.php');
if (session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}
require_once 'db.php';

header('Content-Type: application/json');

$action = $_GET['action'] ?? $_POST['action'] ?? '';
if ($action === 'queue') {
    $action = 'get_queue';
}
$db = getDb();

/**
 * Helper to clean video filenames into search-friendly titles, anime episodes, and strip site watermarks
 */
function cleanVideoTitle($filename) {
    $rawName = pathinfo($filename, PATHINFO_FILENAME);
    $rawName = preg_replace('/(\.(mkv|mp4|webm|avi|mov))+\b/i', '', $rawName);
    $normalized = trim(preg_replace('/[_\.]/', ' ', $rawName));

    $isAnime = false;
    $releaseGroup = null;
    $season = null;
    $episode = null;

    // 1. Check for Anime Release Group at start e.g. [SubsPlease] or Erai-raws or AnimePahe
    if (preg_match('/^(?:\[([^\]]+)\]|(SubsPlease|Erai\-raws|AnimePahe|Judas|HorribleSubs|ASW))\s*(.+)$/i', $normalized, $mGroup)) {
        $releaseGroup = trim($mGroup[1] ?: $mGroup[2]);
        $normalized = trim($mGroup[3]);
        $isAnime = true;
    }

    // 2. Check for Anime Checksum Hash at end e.g. [750D8854] or [A1D4D3C9]
    if (preg_match('/\[([a-f0-9]{8})\]/i', $normalized)) {
        $normalized = preg_replace('/\[[a-f0-9]{8}\]/i', '', $normalized);
        $isAnime = true;
    }

    // Strip brackets and parentheses
    $normalized = preg_replace('/\[[^\]]*\]/', '', $normalized);
    $normalized = preg_replace('/\([^\)]*\)/', '', $normalized);

    // 3. Extract Season & Episode
    if (preg_match('/S(\d+)\s*E(\d+)/i', $normalized, $mSeEp)) {
        $season = (int)$mSeEp[1];
        $episode = (int)$mSeEp[2];
        $normalized = preg_replace('/S\d+\s*E\d+/i', '', $normalized);
    } elseif (preg_match('/\b(\d+)(?:st|nd|rd|th)?\s*season\b/i', $normalized, $mSeason)) {
        $season = (int)$mSeason[1];
        $normalized = preg_replace('/\b\d+(?:st|nd|rd|th)?\s*season\b/i', '', $normalized);
    } elseif (preg_match('/\bseason\s*(\d+)\b/i', $normalized, $mSeason)) {
        $season = (int)$mSeason[1];
        $normalized = preg_replace('/\bseason\s*\d+\b/i', '', $normalized);
    } elseif (preg_match('/\bS(\d{1,2})\b/i', $normalized, $mSeasonS)) {
        $season = (int)$mSeasonS[1];
        $normalized = preg_replace('/\bS\d{1,2}\b/i', '', $normalized);
    }

    // Episode with version or raw tag (e.g. 01v2, 02v1, 05raw)
    if ($episode === null && preg_match('/\b(\d{1,4})(?:v\d+|raw)\b/i', $normalized, $mV)) {
        $episode = (int)$mV[1];
        if ($season === null) $season = 1;
        $normalized = preg_replace('/\b\d+(?:v\d+|raw)\b/i', '', $normalized);
    }

    if ($episode === null && preg_match('/(?:(?:\s*[\-\_]\s*|\b)(?:ep|episode)\s*|\s*[\-\_]\s*)(\d{1,4})\b/i', $normalized, $mEp)) {
        $episode = (int)$mEp[1];
        if ($season === null) $season = 1;
        $normalized = preg_replace('/(?:(?:\s*[\-\_]\s*|\b)(?:ep|episode)\s*|\s*[\-\_]\s*)\d{1,4}\b/i', '', $normalized);
    }

    // 4. Strip site watermarks, audio/video specs & release tags
    $watermarks = [
        'THENKIRI', 'DOWNLOADED', 'FROM', 'COM', 'NET', 'ORG', 'kissTVSeries', 'YTS', 'RARBG', '1337x', 'sf26',
        'SubsPlease', 'Erai-raws', 'AnimePahe', 'Judas', 'ASW', 'HorribleSubs', 'Golumpa', 'AH2',
        '1080p', '720p', '480p', '360p', '2160p', '4k', 'x264', 'x265', 'hevc', 'h264', 'h265', 'avc',
        'web-dl', 'webrip', 'hdrip', 'bluray', 'brrip', 'dvdrip', 'aac', 'ac3', '5.1', '7.1', '2.0',
        '720P HD', '1080P HD', '30fps', '60fps', 'uhd', 'hd', 'sd',
        'dv', 'hdr', 'hdr10', 'hdr10plus', '10bit', '8bit', 'hindi', 'english', 'ddp', 'ddp5.1', 'ddp7.1',
        'vialle', 'silence', '4khdhub', 'dual', 'multi', 'sub', 'dub',
        'ADN', 'CF-B', 'Netflix', 'DVD', 'BD', 'v0', 'v1', 'v2', 'v3', 'v4', 'v5'
    ];
    $pattern = '/\b(' . implode('|', array_map('preg_quote', $watermarks)) . ')\b/i';
    $normalized = preg_replace($pattern, '', $normalized);
    $normalized = preg_replace('/\b(?:v\d+|\d+raw)\b/i', '', $normalized);

    // 5. If episode still not extracted, check standalone numeric token (e.g. 01, 82)
    if ($episode === null && preg_match('/\b(\d{1,4})\b/', $normalized, $mNum)) {
        $candidate = (int)$mNum[1];
        if ($candidate < 1900 || $candidate > 2099) {
            $episode = $candidate;
            if ($season === null) $season = 1;
            $normalized = preg_replace('/\b' . $mNum[1] . '\b/', '', $normalized, 1);
        }
    }

    // 6. Extract year if present (19xx or 20xx)
    $year = null;
    if (preg_match('/\b(19|20)\d{2}\b/', $normalized, $matches)) {
        $year = (int)$matches[0];
        $normalized = preg_replace('/\b(19|20)\d{2}\b.*/', '', $normalized);
    }

    // Clean leading ID numbers (e.g. 7082651 or 10800300)
    $normalized = preg_replace('/^\d{5,}\s*/', '', $normalized);

    // Clean remaining punctuation and whitespace
    $cleanTitle = trim(preg_replace('/[\.\_\-\[\]\(\)]+/', ' ', $normalized));
    $cleanTitle = trim(preg_replace('/\b(?:\d+(?:st|nd|rd|th)?\s*season|season\s*\d+|s\d+|\d+(?:v\d+|raw)|v\d+|adn|cf\-b)\b/i', '', $cleanTitle));
    $cleanTitle = trim(preg_replace('/\s+/', ' ', $cleanTitle), " -");

    if (empty($cleanTitle) || strlen($cleanTitle) < 2) {
        $baseName = pathinfo($filename, PATHINFO_FILENAME);
        $cleanTitle = "Local Video (" . trim(preg_replace('/\s+/', ' ', preg_replace('/[^\w\s]/', ' ', $baseName))) . ")";
    }

    $detectedType = $isAnime ? 'anime' : (($season !== null || $episode !== null) ? 'series' : 'movie');

    $displayTitle = $cleanTitle;
    if ($episode !== null) {
        $displayTitle .= " - Ep " . sprintf("%02d", $episode);
    }

    return [
        'title' => $displayTitle,
        'clean_title' => $cleanTitle,
        'series_name' => ($detectedType === 'series' || $detectedType === 'anime') ? $cleanTitle : null,
        'year' => $year,
        'type' => $detectedType,
        'season' => $season,
        'episode' => $episode
    ];
}

/**
 * Helper to find existing series metadata (overview, poster_path, backdrop_path) from movies or import_queue
 */
function findSeriesMetadata($db, $seriesName) {
    if (!$seriesName) return null;
    $cleanSeries = trim(preg_replace('/(NKIRI|S\d+E\d+|Season \d+|\(.*\))/i', '', $seriesName));
    if (!$cleanSeries || strlen($cleanSeries) < 2) {
        $cleanSeries = $seriesName;
    }

    // 1. Search movies table
    $stmtM = $db->prepare("
        SELECT overview, poster_path, backdrop_path FROM movies 
        WHERE (series_name = ? OR title LIKE ? OR (type IN ('series', 'anime') AND title LIKE ?))
          AND ((overview IS NOT NULL AND overview != '' AND overview NOT LIKE 'Local high-definition%')
               OR (poster_path IS NOT NULL AND poster_path != ''))
        ORDER BY season ASC, episode ASC, id ASC
        LIMIT 1
    ");
    $stmtM->execute([$seriesName, '%' . $cleanSeries . '%', '%' . $cleanSeries . '%']);
    $rowM = $stmtM->fetch();
    if ($rowM && (!empty($rowM['overview']) || !empty($rowM['poster_path']))) {
        return [
            'overview' => (!empty($rowM['overview']) && strpos($rowM['overview'], 'Local high-definition') === false) ? $rowM['overview'] : null,
            'poster_path' => $rowM['poster_path'] ?? null,
            'backdrop_path' => $rowM['backdrop_path'] ?? null
        ];
    }

    // 2. Search import_queue table
    $stmtQ = $db->prepare("
        SELECT overview, poster_path, backdrop_path FROM import_queue 
        WHERE (series_name = ? OR title LIKE ?)
          AND ((overview IS NOT NULL AND overview != '' AND overview NOT LIKE 'Local high-definition%')
               OR (poster_path IS NOT NULL AND poster_path != ''))
        ORDER BY season ASC, episode ASC, id ASC
        LIMIT 1
    ");
    $stmtQ->execute([$seriesName, '%' . $cleanSeries . '%']);
    $rowQ = $stmtQ->fetch();
    if ($rowQ && (!empty($rowQ['overview']) || !empty($rowQ['poster_path']))) {
        return [
            'overview' => (!empty($rowQ['overview']) && strpos($rowQ['overview'], 'Local high-definition') === false) ? $rowQ['overview'] : null,
            'poster_path' => $rowQ['poster_path'] ?? null,
            'backdrop_path' => $rowQ['backdrop_path'] ?? null
        ];
    }

    return null;
}

function findSeriesOverview($db, $seriesName) {
    $meta = findSeriesMetadata($db, $seriesName);
    return $meta['overview'] ?? null;
}

define('MFLIX_SSD_MOUNT', '/mnt/ssd_e');
define('MFLIX_SSD_ROOT', '/mnt/ssd_e/mflix');
define('MFLIX_VIDEO_EXTENSIONS', ['mp4', 'mkv', 'webm', 'avi', 'mov', 'm4v', 'ts']);
define('MFLIX_SOURCE_ROOTS', ['/mnt/ssd_e', '/home/mphatic', '/media', '/mnt']);

/**
 * Return allowed browsable root presets for the MFlix staging folder browser.
 */
function getAllowedBrowseRoots(): array {
    $candidates = [
        ['label' => 'Second SSD (/mnt/ssd_e)', 'path' => MFLIX_SSD_MOUNT],
        ['label' => 'Second SSD /mflix', 'path' => MFLIX_SSD_ROOT],
        ['label' => 'Downloads', 'path' => '/home/mphatic/Downloads'],
        ['label' => 'Videos', 'path' => '/home/mphatic/Videos'],
        ['label' => 'Desktop', 'path' => '/home/mphatic/Desktop'],
    ];
    $roots = [];
    foreach ($candidates as $c) {
        if (is_dir($c['path']) && is_readable($c['path'])) {
            $roots[] = [
                'label' => $c['label'],
                'path' => realpath($c['path']) ?: $c['path'],
            ];
        }
    }
    return $roots;
}

/**
 * Validate that a filesystem path resolves inside one of the allowed local media roots.
 */
function isAllowedMflixSourcePath(string $path): ?string {
    if ($path === '' || strpos($path, "\0") !== false) {
        return null;
    }
    $real = realpath($path);
    if ($real === false) {
        return null;
    }
    foreach (MFLIX_SOURCE_ROOTS as $root) {
        $rootReal = realpath($root) ?: rtrim($root, '/');
        if ($real === $rootReal || strpos($real, $rootReal . '/') === 0) {
            return $real;
        }
    }
    return null;
}

/**
 * Infer a clean series folder hint from a relative upload path or parent folder,
 * ignoring generic container directories such as Downloads, Videos, mflix, or ssd_e.
 */
function inferFolderSeriesHint(string $relativePath, string $physicalPath = ''): ?string {
    $genericContainers = [
        'home', 'mphatic', 'downloads', 'videos', 'desktop', 'media', 'mnt',
        'ssd_e', 'mflix', 'unsorted', 'downlods', 'movies', 'temp', 'tmp'
    ];
    if ($relativePath !== '' && strpos($relativePath, '/') !== 0 && strpos($relativePath, '/') !== false) {
        $parts = explode('/', trim($relativePath, '/'));
        if (count($parts) > 1 && $parts[0] !== '' && !in_array(strtolower($parts[0]), $genericContainers, true)) {
            return $parts[0];
        }
    }
    if ($physicalPath !== '') {
        $parent = basename(dirname($physicalPath));
        if ($parent !== '' && $parent !== '.' && $parent !== '/' && !in_array(strtolower($parent), $genericContainers, true)) {
            // Only treat parent folder on /mnt/ssd_e/... as a series folder if directly under /mnt/ssd_e/<folder>
            $grandParent = dirname(dirname($physicalPath));
            if ($grandParent === MFLIX_SSD_MOUNT || $grandParent === MFLIX_SSD_ROOT || $grandParent === '/home/mphatic/Videos') {
                return $parent;
            }
        }
    }
    return null;
}

/**
 * Check if the Second SSD partition (/mnt/ssd_e) is actively mounted.
 */
function isSecondSsdMounted(): bool {
    if (!is_dir(MFLIX_SSD_ROOT)) {
        return false;
    }
    $mounts = @file_get_contents('/proc/mounts');
    if ($mounts === false) {
        return is_dir(MFLIX_SSD_ROOT);
    }
    foreach (explode("\n", $mounts) as $line) {
        $parts = preg_split('/\s+/', trim($line));
        if (isset($parts[1]) && $parts[1] === MFLIX_SSD_MOUNT) {
            return true;
        }
    }
    return false;
}

/**
 * Evaluate whether a media file physically exists, is readable, non-empty,
 * and (when $deepProbe is true) contains a valid playable video stream via ffprobe.
 * Returns null if playable, or an explicit error reason string otherwise.
 */
function evaluateMediaPlayability($filePath, bool $deepProbe = false): ?string {
    $path = trim((string)$filePath);
    if ($path === '') {
        return 'Empty file path recorded';
    }
    if (strpos($path, MFLIX_SSD_MOUNT . '/') === 0 && !isSecondSsdMounted()) {
        return 'Second SSD (' . MFLIX_SSD_MOUNT . ') is not mounted';
    }
    if (!file_exists($path) || !is_file($path)) {
        return 'Missing physical file on disk';
    }
    if (!is_readable($path)) {
        return 'Permission denied (unreadable by gateway)';
    }
    $size = @filesize($path);
    if ($size === false || $size < 10240) {
        return 'Empty or truncated file (< 10 KB)';
    }
    if ($deepProbe) {
        $cmd = 'ffprobe -v error -select_streams v:0 -show_entries stream=codec_type,codec_name -of json ' . escapeshellarg($path) . ' 2>&1';
        $outLines = [];
        $code = 0;
        @exec($cmd, $outLines, $code);
        $rawOut = trim(implode("\n", $outLines));
        if ($code !== 0) {
            $firstErr = strtok($rawOut, "\n") ?: "ffprobe exit {$code}";
            return 'Unplayable / corrupt media (' . substr($firstErr, 0, 110) . ')';
        }
        $parsed = @json_decode($rawOut, true);
        $streams = $parsed['streams'] ?? [];
        $hasVideo = false;
        foreach ($streams as $st) {
            if (($st['codec_type'] ?? '') === 'video' && !empty($st['codec_name'])) {
                $hasVideo = true;
                break;
            }
        }
        if (!$hasVideo) {
            return 'Unplayable file: no valid video stream detected';
        }
    }
    return null;
}

/**
 * Archive an unavailable / unplayable entry to deleted_files (deduplicated) and remove it from movies.
 */
function archiveEntryToDeleted(PDO $db, array $entry, string $reason): void {
    $filePath = $entry['file_path'] ?? '';
    if (!empty($filePath)) {
        $db->prepare("DELETE FROM deleted_files WHERE file_path = ?")->execute([$filePath]);
    }
    $archiveStmt = $db->prepare("
        INSERT INTO deleted_files (original_id, title, series_name, season, episode, episode_title, file_path, file_size, poster_path, backdrop_path, type, reason)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");
    $archiveStmt->execute([
        $entry['id'] ?? null,
        $entry['title'] ?? basename($filePath ?: 'Unknown'),
        $entry['series_name'] ?? null,
        $entry['season'] ?? null,
        $entry['episode'] ?? null,
        $entry['episode_title'] ?? null,
        $filePath,
        $entry['file_size'] ?? 0,
        $entry['poster_path'] ?? null,
        $entry['backdrop_path'] ?? null,
        $entry['type'] ?? 'movie',
        $reason
    ]);
    if (!empty($entry['id'])) {
        $db->prepare("DELETE FROM movies WHERE id = ?")->execute([$entry['id']]);
        $db->prepare("DELETE FROM watch_progress WHERE movie_id = ?")->execute([$entry['id']]);
    }
}

/**
 * Resolve destination directory inside /mnt/ssd_e/mflix and safely move/copy a video file there.
 */
function resolveSsdMflixDestination(string $filename, ?string $seriesName, string $relativePath = '', int $srcSize = 0): ?string {
    if (!isSecondSsdMounted() || !is_writable(MFLIX_SSD_ROOT)) {
        return null;
    }

    $targetFolder = null;
    if (!empty($seriesName)) {
        $targetFolder = $seriesName;
    } else {
        $targetFolder = inferFolderSeriesHint($relativePath);
    }

    $destDir = MFLIX_SSD_ROOT;
    if (!empty($targetFolder)) {
        $normTarget = trim(preg_replace('/[^a-z0-9]+/', ' ', strtolower($targetFolder)));
        $matchedSubdir = null;
        $bestPct = 0.0;
        $candDir = null;

        foreach (@scandir(MFLIX_SSD_ROOT) ?: [] as $sub) {
            if ($sub === '.' || $sub === '..' || !is_dir(MFLIX_SSD_ROOT . '/' . $sub)) {
                continue;
            }
            $normSub = trim(preg_replace('/[^a-z0-9]+/', ' ', strtolower($sub)));
            if ($normSub === $normTarget) {
                $matchedSubdir = $sub;
                break;
            }
            similar_text($normTarget, $normSub, $pct);
            if ($pct > $bestPct) {
                $bestPct = $pct;
                $candDir = $sub;
            }
        }

        if ($matchedSubdir !== null) {
            $destDir = MFLIX_SSD_ROOT . '/' . $matchedSubdir;
        } elseif ($bestPct >= 86.0 && !empty($candDir)) {
            $destDir = MFLIX_SSD_ROOT . '/' . $candDir;
        } else {
            $safeFolder = trim(preg_replace('/[<>:"\/\\\\|?*]+/', '', $targetFolder));
            if ($safeFolder === '') $safeFolder = 'Unsorted Series';
            $destDir = MFLIX_SSD_ROOT . '/' . $safeFolder;
            if (!is_dir($destDir)) {
                @mkdir($destDir, 0775, true);
            }
        }
    }

    $base = basename($filename);
    $destPath = $destDir . '/' . $base;
    if (file_exists($destPath)) {
        if ($srcSize > 0 && @filesize($destPath) === $srcSize) {
            return $destPath;
        }
        $nameOnly = pathinfo($base, PATHINFO_FILENAME);
        $ext = pathinfo($base, PATHINFO_EXTENSION);
        $i = 1;
        while (file_exists($destDir . '/' . $nameOnly . "_{$i}." . $ext)) {
            $i++;
        }
        $destPath = $destDir . '/' . $nameOnly . "_{$i}." . $ext;
    }
    return $destPath;
}

/**
 * Safely relocate a video file to /mnt/ssd_e/mflix using atomic rename on the same
 * filesystem or a hidden .part staged copy across filesystems, checking unlink honestly.
 */
function safeMoveFileToSsd(string $srcPath, string $destPath): array {
    $srcReal = realpath($srcPath);
    if (!$srcReal || !is_file($srcReal)) {
        return ['ok' => false, 'path' => null, 'action' => 'error', 'source_deleted' => false, 'error' => 'Source file missing'];
    }
    if (strpos($srcReal, MFLIX_SSD_ROOT . '/') === 0) {
        return ['ok' => true, 'path' => $srcReal, 'action' => 'already_on_ssd', 'source_deleted' => false];
    }
    $srcSize = @filesize($srcReal);
    if ($srcSize === false || $srcSize <= 0) {
        return ['ok' => false, 'path' => null, 'action' => 'error', 'source_deleted' => false, 'error' => 'Empty or unreadable source'];
    }
    $destDir = dirname($destPath);
    if (!is_dir($destDir)) {
        @mkdir($destDir, 0775, true);
    }

    if (file_exists($destPath) && @filesize($destPath) === $srcSize) {
        $unlinked = @unlink($srcReal);
        return [
            'ok' => true,
            'path' => realpath($destPath) ?: $destPath,
            'action' => $unlinked ? 'moved' : 'reused_existing',
            'source_deleted' => $unlinked,
        ];
    }

    // Same partition (/mnt/ssd_e/... -> /mnt/ssd_e/mflix/...): instant atomic rename
    if (strpos($srcReal, MFLIX_SSD_MOUNT . '/') === 0 && strpos($destPath, MFLIX_SSD_MOUNT . '/') === 0) {
        if (@rename($srcReal, $destPath)) {
            @chmod($destPath, 0664);
            return [
                'ok' => true,
                'path' => realpath($destPath) ?: $destPath,
                'action' => 'moved',
                'source_deleted' => true,
            ];
        }
    }

    // Cross-partition: copy to hidden .part first so ssd_crawler never ingests partial writes
    $tmpPart = $destDir . '/.' . basename($destPath) . '.part.' . getmypid();
    if (!@copy($srcReal, $tmpPart)) {
        @unlink($tmpPart);
        return ['ok' => false, 'path' => null, 'action' => 'error', 'source_deleted' => false, 'error' => 'Copy to Second SSD failed'];
    }
    clearstatcache(true, $tmpPart);
    if (@filesize($tmpPart) !== $srcSize) {
        @unlink($tmpPart);
        return ['ok' => false, 'path' => null, 'action' => 'error', 'source_deleted' => false, 'error' => 'Size verification failed'];
    }
    @chmod($tmpPart, 0664);
    if (!@rename($tmpPart, $destPath)) {
        @unlink($tmpPart);
        return ['ok' => false, 'path' => null, 'action' => 'error', 'source_deleted' => false, 'error' => 'Atomic finalize rename failed'];
    }

    $unlinked = @unlink($srcReal);
    return [
        'ok' => true,
        'path' => realpath($destPath) ?: $destPath,
        'action' => $unlinked ? 'moved' : 'copied',
        'source_deleted' => $unlinked,
    ];
}

/**
 * Pure-PHP literal filename recursive search (immune to fnmatch/glob issues with '[' or ']').
 */
function findMatchingFileRecursive(string $rootDir, string $basename, int $expectedSize = 0, int $maxDepth = 7): ?string {
    if ($basename === '' || !is_dir($rootDir) || !is_readable($rootDir)) {
        return null;
    }
    $skipDirs = [
        'mspot', '$recycle.bin', 'system volume information', '.git', 'node_modules',
        '.cache', '.local', '.gemini', '.config', '.cargo', '.npm', '.android', 'android', '.vscode'
    ];
    $ciFallback = null;
    try {
        $dirIt = new \RecursiveDirectoryIterator(
            $rootDir,
            \FilesystemIterator::SKIP_DOTS | \FilesystemIterator::CURRENT_AS_FILEINFO
        );
        $filterIt = new \RecursiveCallbackFilterIterator($dirIt, function ($current) use ($skipDirs) {
            if ($current->isDir()) {
                $name = $current->getFilename();
                if ($name === '' || $name[0] === '.' || in_array(strtolower($name), $skipDirs, true)) {
                    return false;
                }
                return $current->isReadable();
            }
            return true;
        });
        $it = new \RecursiveIteratorIterator($filterIt, \RecursiveIteratorIterator::SELF_FIRST);
        $it->setMaxDepth($maxDepth);
        foreach ($it as $file) {
            if (!$file->isFile()) {
                continue;
            }
            $name = $file->getFilename();
            if ($name === $basename) {
                if ($expectedSize <= 0 || $file->getSize() === $expectedSize) {
                    return $file->getRealPath() ?: $file->getPathname();
                }
                if ($ciFallback === null) {
                    $ciFallback = $file->getRealPath() ?: $file->getPathname();
                }
            } elseif ($ciFallback === null && strcasecmp($name, $basename) === 0) {
                if ($expectedSize <= 0 || $file->getSize() === $expectedSize) {
                    $ciFallback = $file->getRealPath() ?: $file->getPathname();
                }
            }
        }
    } catch (\Throwable $e) {
        // Ignore unreadable subtrees
    }
    return $ciFallback;
}

/**
 * Resolve a physical video file from explicit path, relative path, base_dir, Second SSD, or common user folders.
 */
function findPhysicalMediaFile(string $filename, string $relativePath = '', string $baseDir = '', int $expectedSize = 0): ?string {
    if ($relativePath !== '' && strpos($relativePath, '/') === 0) {
        $directAllowed = isAllowedMflixSourcePath($relativePath);
        if ($directAllowed && is_file($directAllowed)) {
            return $directAllowed;
        }
    }

    $directRoots = [];
    if ($baseDir !== '' && is_dir($baseDir)) {
        $directRoots[] = $baseDir;
    }
    $commonDirs = [
        MFLIX_SSD_ROOT,
        MFLIX_SSD_MOUNT,
        '/home/mphatic/Downloads',
        '/home/mphatic/Videos',
        '/home/mphatic/Desktop',
        '/home/mphatic',
        '/media',
        '/mnt'
    ];
    foreach ($commonDirs as $cDir) {
        if (is_dir($cDir)) {
            $directRoots[] = $cDir;
        }
    }

    $seenRoots = [];
    $orderedRoots = [];
    foreach ($directRoots as $root) {
        $realRoot = realpath($root) ?: rtrim($root, '/');
        if (isset($seenRoots[$realRoot])) {
            continue;
        }
        $seenRoots[$realRoot] = true;
        $orderedRoots[] = $realRoot;

        if ($relativePath !== '' && strpos($relativePath, '/') !== 0) {
            $relCand = $realRoot . '/' . ltrim($relativePath, '/');
            if (is_file($relCand)) {
                return realpath($relCand) ?: $relCand;
            }
        }
        if ($filename !== '') {
            $directCand = $realRoot . '/' . $filename;
            if (is_file($directCand)) {
                return realpath($directCand) ?: $directCand;
            }
        }
    }

    foreach ($orderedRoots as $root) {
        $depth = ($root === '/home/mphatic') ? 4 : 7;
        $found = findMatchingFileRecursive($root, $filename, $expectedSize, $depth);
        if ($found !== null && is_file($found)) {
            return $found;
        }
    }
    return null;
}

function findFileOnSecondSsd(string $basename): ?string {
    if (!isSecondSsdMounted() || $basename === '') {
        return null;
    }
    return findMatchingFileRecursive(MFLIX_SSD_ROOT, $basename, 0, 5);
}

/**
 * Helper to fetch online metadata for local media during scan
 */
function fetchExternalMetadata($cleanTitle, $year = null) {
    // 100% Offline: No external network calls
    return null;
}


// -------------------------------------------------------------
// ENDPOINTS
// -------------------------------------------------------------

if ($action === 'movies') {
    $search = $_GET['search'] ?? '';
    $sort = $_GET['sort'] ?? 'added';
    $filter = $_GET['filter'] ?? 'all'; // all, unwatched, in_progress, watched
    $device_id = $_GET['device_id'] ?? 'default';
    $group_series = isset($_GET['group_series']) ? (int)$_GET['group_series'] : 1;
    $page = max(1, (int)($_GET['page'] ?? 1));
    $rawLimit = isset($_GET['limit']) ? (int)$_GET['limit'] : 500;
    $limit = ($rawLimit <= 0) ? 1000 : max(1, min(1000, $rawLimit));
    
    $query = "
        SELECT m.*,
               COALESCE(p.position, p_def.position, 0) as position,
               COALESCE(p.duration, p_def.duration, 0) as duration
        FROM movies m
        LEFT JOIN watch_progress p ON m.id = p.movie_id AND p.device_id = ?
        LEFT JOIN watch_progress p_def ON m.id = p_def.movie_id AND p_def.device_id = 'default'
        WHERE 1=1
    ";
    $params = [$device_id];
    
    if ($filter === 'watched') {
        $query .= " AND COALESCE(p.position, p_def.position, 0) > 0 AND (COALESCE(p.position, p_def.position, 0) >= (COALESCE(p.duration, p_def.duration, 0) * 0.9) OR COALESCE(p.position, p_def.position, 0) >= (COALESCE(p.duration, p_def.duration, 0) - 60))";
    } elseif ($filter === 'in_progress') {
        $query .= " AND COALESCE(p.position, p_def.position, 0) > 30 AND COALESCE(p.position, p_def.position, 0) < (COALESCE(p.duration, p_def.duration, 0) * 0.9) AND COALESCE(p.position, p_def.position, 0) < (COALESCE(p.duration, p_def.duration, 0) - 60)";
    } elseif ($filter === 'unwatched') {
        $query .= " AND (COALESCE(p.position, p_def.position, 0) <= 30 OR COALESCE(p.position, p_def.position, 0) IS NULL)";
    }
    
    if ($search) {
        $query .= " AND (m.title LIKE ? OR m.genres LIKE ? OR m.overview LIKE ? OR m.series_name LIKE ?)";
        $params[] = '%' . $search . '%';
        $params[] = '%' . $search . '%';
        $params[] = '%' . $search . '%';
        $params[] = '%' . $search . '%';
    }
    
    if ($sort === 'added') {
        $query .= " ORDER BY m.added_at DESC, m.id DESC";
    } elseif ($sort === 'az') {
        $query .= " ORDER BY m.title ASC";
    } elseif ($sort === 'rating') {
        $query .= " ORDER BY m.rating DESC, m.title ASC";
    } elseif ($sort === 'year') {
        $query .= " ORDER BY m.year DESC, m.title ASC";
    } else {
        $query .= " ORDER BY m.added_at DESC";
    }
    
    $stmt = $db->prepare($query);
    $stmt->execute($params);
    $rawMovies = $stmt->fetchAll();

    $processedMovies = [];
    foreach ($rawMovies as $m) {
        $needDeep = ((int)($m['is_available'] ?? 1) === 0);
        $failReason = evaluateMediaPlayability($m['file_path'] ?? '', $needDeep);
        if ($failReason !== null) {
            archiveEntryToDeleted($db, $m, $failReason);
            continue;
        }
        if ($needDeep) {
            $db->prepare("UPDATE movies SET is_available = 1 WHERE id = ?")->execute([$m['id']]);
        }
        $m['is_available'] = 1;
        
        $pos = (float)($m['position'] ?? 0);
        $dur = (float)($m['duration'] ?? 0);
        
        $isWatched = ($dur > 0 && ($pos >= ($dur * 0.9) || $pos >= ($dur - 60)));
        $inProgress = ($pos > 30 && !$isWatched);
        
        $m['watch_state'] = $isWatched ? 'watched' : ($inProgress ? 'in_progress' : 'unwatched');
        $m['progress_pct'] = ($dur > 0) ? min(100, round(($pos / $dur) * 100)) : 0;
        
        // Dynamically set poster and backdrop via thumb.php with folder-cover-aware cache busting
        if (empty($m['poster_path']) || strpos($m['poster_path'], 'http') !== 0) {
            $rawPoster = (string)($m['poster_path'] ?? '');
            if ($rawPoster !== '' && is_file($rawPoster)) {
                $v = (int)@filemtime($rawPoster);
            } else {
                $p = __DIR__ . '/thumbnails/' . $m['id'] . '_poster.jpg';
                $v = file_exists($p) ? (int)@filemtime($p) : 1;
            }
            $m['poster_path'] = 'thumb.php?id=' . $m['id'] . '&type=poster&v=' . $v;
        }
        if (empty($m['backdrop_path']) || strpos($m['backdrop_path'], 'http') !== 0) {
            $rawBack = (string)($m['backdrop_path'] ?? '');
            if ($rawBack !== '' && is_file($rawBack)) {
                $v = (int)@filemtime($rawBack);
            } else {
                $b = __DIR__ . '/thumbnails/' . $m['id'] . '_backdrop.jpg';
                $v = file_exists($b) ? (int)@filemtime($b) : 1;
            }
            $m['backdrop_path'] = 'thumb.php?id=' . $m['id'] . '&type=backdrop&v=' . $v;
        }

        $processedMovies[] = $m;
    }

    if ($group_series) {
        $groups = [];
        $finalList = [];
        foreach ($processedMovies as $m) {
            $isSeries = ($m['type'] === 'series' || $m['type'] === 'anime' || !empty($m['series_name']));
            if ($isSeries) {
                $seriesTitle = trim($m['series_name'] ?? '');
                if (empty($seriesTitle)) {
                    $seriesTitle = preg_replace('/\s*[\-\_]\s*(?:Ep|Episode|S\d+\s*E\d+).*/i', '', $m['title']);
                    $seriesTitle = preg_replace('/\s*S\d+\s*E\d+.*/i', '', $seriesTitle);
                    $seriesTitle = trim(preg_replace('/(NKIRI|S\d+E\d+|Season \d+|\(.*\))/i', '', $seriesTitle));
                }
                // Folder-first grouping: keep exact series_name (folder title) intact
                $groupKey = strtolower($seriesTitle ?: $m['title']);

                if (!isset($groups[$groupKey])) {
                    $m['is_series_group'] = true;
                    $m['display_title'] = $seriesTitle ?: $m['title'];
                    $m['episode_count'] = 1;
                    $m['watched_count'] = ($m['watch_state'] === 'watched') ? 1 : 0;
                    $m['in_progress_count'] = ($m['watch_state'] === 'in_progress') ? 1 : 0;
                    $m['latest_episode'] = $m['episode'] ?? 1;
                    $m['latest_season'] = $m['season'] ?? 1;
                    $m['latest_episode_str'] = 'S' . sprintf('%02d', $m['latest_season']) . 'E' . sprintf('%02d', $m['latest_episode']);
                    $groups[$groupKey] = $m;
                } else {
                    $groups[$groupKey]['episode_count']++;
                    if ($m['watch_state'] === 'watched') {
                        $groups[$groupKey]['watched_count'] = ($groups[$groupKey]['watched_count'] ?? 0) + 1;
                    } elseif ($m['watch_state'] === 'in_progress') {
                        $groups[$groupKey]['in_progress_count'] = ($groups[$groupKey]['in_progress_count'] ?? 0) + 1;
                    }
                    $currEp = (int)($m['episode'] ?? 0);
                    $currSeas = (int)($m['season'] ?? 1);
                    $prevEp = (int)($groups[$groupKey]['latest_episode'] ?? 0);
                    $prevSeas = (int)($groups[$groupKey]['latest_season'] ?? 1);
                    if ($currSeas > $prevSeas || ($currSeas === $prevSeas && $currEp > $prevEp)) {
                        $groups[$groupKey]['latest_episode'] = $currEp;
                        $groups[$groupKey]['latest_season'] = $currSeas;
                        $groups[$groupKey]['latest_episode_str'] = 'S' . sprintf('%02d', $currSeas) . 'E' . sprintf('%02d', $currEp);
                        $groups[$groupKey]['id'] = $m['id'];
                        $groups[$groupKey]['title'] = $m['title'];
                    }
                }
            } else {
                $m['is_series_group'] = false;
                $m['display_title'] = $m['title'];
                $m['episode_count'] = 1;
                $finalList[] = $m;
            }
        }
        foreach ($groups as $g) {
            $tot = $g['episode_count'] ?? 1;
            $w = $g['watched_count'] ?? 0;
            $ip = $g['in_progress_count'] ?? 0;
            if ($w >= $tot && $tot > 0) {
                $g['watch_state'] = 'watched';
                $g['progress_pct'] = 100;
            } elseif ($w > 0 || $ip > 0) {
                $g['watch_state'] = 'in_progress';
                $g['progress_pct'] = round(($w / $tot) * 100);
            } else {
                $g['watch_state'] = 'unwatched';
                $g['progress_pct'] = 0;
            }
            $finalList[] = $g;
        }
        if ($sort === 'added') {
            usort($finalList, function($a, $b) {
                return strcmp($b['added_at'] ?? '', $a['added_at'] ?? '');
            });
        } elseif ($sort === 'az') {
            usort($finalList, function($a, $b) {
                return strcasecmp($a['display_title'] ?? $a['title'], $b['display_title'] ?? $b['title']);
            });
        } elseif ($sort === 'rating') {
            usort($finalList, function($a, $b) {
                return ($b['rating'] ?? 0) <=> ($a['rating'] ?? 0);
            });
        }
    } else {
        $finalList = [];
        foreach ($processedMovies as $m) {
            $m['is_series_group'] = false;
            $m['display_title'] = $m['title'];
            $m['episode_count'] = 1;
            $finalList[] = $m;
        }
    }

    $counts = [
        'total' => count($finalList),
        'movie' => 0,
        'series' => 0,
        'anime' => 0,
        'unwatched' => 0,
        'watched' => 0,
    ];
    foreach ($finalList as $item) {
        $t = strtolower((string)($item['type'] ?? 'movie'));
        if ($t === 'anime') $counts['anime']++;
        elseif ($t === 'series') $counts['series']++;
        else $counts['movie']++;
        if (($item['watch_state'] ?? '') === 'watched') $counts['watched']++;
        else $counts['unwatched']++;
    }

    $total = count($finalList);
    $totalPages = max(1, ceil($total / $limit));
    $offset = ($page - 1) * $limit;
    $pagedMovies = array_slice($finalList, $offset, $limit);

    echo json_encode([
        'movies' => $pagedMovies,
        'total' => $total,
        'counts' => $counts,
        'page' => $page,
        'limit' => $limit,
        'total_pages' => $totalPages
    ]);
    exit;
}

if ($action === 'series_episodes') {
    $id = (int)($_GET['id'] ?? 0);
    $device_id = $_GET['device_id'] ?? 'default';

    if (!$id) {
        echo json_encode(['episodes' => []]);
        exit;
    }

    $stmt = $db->prepare("SELECT * FROM movies WHERE id = ?");
    $stmt->execute([$id]);
    $current = $stmt->fetch();

    if (!$current) {
        echo json_encode(['episodes' => []]);
        exit;
    }

    $seriesName = trim((string)($current['series_name'] ?? ''));
    if ($seriesName !== '') {
        // Strict folder-first grouping: match exact series_name (folder) so shows never mix or split
        $stmtAll = $db->prepare("
            SELECT m.*,
                   COALESCE(p.position, p_def.position, 0) as position,
                   COALESCE(p.duration, p_def.duration, 0) as duration
            FROM movies m
            LEFT JOIN watch_progress p ON m.id = p.movie_id AND p.device_id = ?
            LEFT JOIN watch_progress p_def ON m.id = p_def.movie_id AND p_def.device_id = 'default'
            WHERE LOWER(TRIM(COALESCE(m.series_name, ''))) = LOWER(TRIM(?))
            ORDER BY COALESCE(m.season, 1) ASC, COALESCE(m.episode, 0) ASC, m.id ASC
        ");
        $stmtAll->execute([$device_id, $seriesName]);
    } else {
        $stmtAll = $db->prepare("
            SELECT m.*,
                   COALESCE(p.position, p_def.position, 0) as position,
                   COALESCE(p.duration, p_def.duration, 0) as duration
            FROM movies m
            LEFT JOIN watch_progress p ON m.id = p.movie_id AND p.device_id = ?
            LEFT JOIN watch_progress p_def ON m.id = p_def.movie_id AND p_def.device_id = 'default'
            WHERE m.id = ?
            ORDER BY m.id ASC
        ");
        $stmtAll->execute([$device_id, $id]);
    }
    $rawEps = $stmtAll->fetchAll();


    $episodes = [];
    foreach ($rawEps as $e) {
        if (!empty($e['file_path']) && !file_exists($e['file_path'])) continue;

        $pos = (float)($e['position'] ?? 0);
        $dur = (float)($e['duration'] ?? 0);
        $isWatched = ($dur > 0 && ($pos >= ($dur * 0.9) || $pos >= ($dur - 60)));
        $e['watch_state'] = $isWatched ? 'watched' : ($pos > 30 ? 'in_progress' : 'unwatched');
        $e['progress_pct'] = ($dur > 0) ? min(100, round(($pos / $dur) * 100)) : 0;
        if (empty($e['poster_path']) || (strpos($e['poster_path'], 'http') !== 0 && strpos($e['poster_path'], 'thumb.php') !== 0)) {
            $e['poster_path'] = 'thumb.php?id=' . $e['id'] . '&type=poster';
        }
        $episodes[] = $e;
    }

    echo json_encode(['show_title' => $seriesName ?: $current['title'], 'episodes' => $episodes]);
    exit;
}

if ($action === 'random_unwatched') {
    $device_id = $_GET['device_id'] ?? 'default';
    
    $stmt = $db->prepare("
        SELECT m.*,
               COALESCE(p.position, p_def.position, 0) as position,
               COALESCE(p.duration, p_def.duration, 0) as duration
        FROM movies m
        LEFT JOIN watch_progress p ON m.id = p.movie_id AND p.device_id = ?
        LEFT JOIN watch_progress p_def ON m.id = p_def.movie_id AND p_def.device_id = 'default'
        WHERE (COALESCE(p.position, p_def.position, 0) <= 30 OR COALESCE(p.position, p_def.position, 0) < (COALESCE(p.duration, p_def.duration, 0) * 0.9))
        ORDER BY m.added_at DESC
        LIMIT 15
    ");
    $stmt->execute([$device_id]);
    $items = $stmt->fetchAll();

    if (empty($items)) {
        $stmtAll = $db->query("SELECT * FROM movies ORDER BY added_at DESC LIMIT 15");
        $items = $stmtAll->fetchAll();
    }

    shuffle($items);
    $selected = array_slice($items, 0, 5);

    foreach ($selected as &$m) {
        if (empty($m['poster_path']) || strpos($m['poster_path'], 'http') !== 0) {
            $p = __DIR__ . '/thumbnails/' . $m['id'] . '_poster.jpg';
            $v = file_exists($p) ? filemtime($p) : time();
            $m['poster_path'] = 'thumb.php?id=' . $m['id'] . '&type=poster&v=' . $v;
        }
        if (empty($m['backdrop_path']) || strpos($m['backdrop_path'], 'http') !== 0) {
            $b = __DIR__ . '/thumbnails/' . $m['id'] . '_backdrop.jpg';
            $v = file_exists($b) ? filemtime($b) : time();
            $m['backdrop_path'] = 'thumb.php?id=' . $m['id'] . '&type=backdrop&v=' . $v;
        }
    }
    
    echo json_encode(['movies' => $selected]);
    exit;
}

/**
 * Health Check: Verifies that indexed movies and queue items physically exist on the drive.
 * Removes missing entries and archives them to deleted_files.
 */
function performDriveHealthCheck($db) {
    $startTime = microtime(true);
    $totalChecked = 0;
    $healthyCount = 0;
    $removedCount = 0;
    $missingFiles = [];

    // 1. Reconcile movies table against physical storage AND playability
    $ssdMountedNow = isSecondSsdMounted();
    $stmtMovies = $db->query("SELECT id, title, series_name, season, episode, episode_title, file_path, file_size, poster_path, backdrop_path, type, is_available FROM movies");
    foreach ($stmtMovies->fetchAll() as $m) {
        $totalChecked++;
        $mPath = $m['file_path'] ?? '';
        // CRITICAL MOUNT GUARD: Never wipe movies/watch_progress while /mnt/ssd_e is temporarily unmounted
        if (!$ssdMountedNow && strpos($mPath, MFLIX_SSD_MOUNT . '/') === 0) {
            $healthyCount++;
            continue;
        }
        $reason = evaluateMediaPlayability($mPath, true);
        if ($reason !== null) {
            archiveEntryToDeleted($db, $m, $reason);
            $removedCount++;
            $missingFiles[] = [
                'id'        => $m['id'],
                'title'     => $m['title'],
                'file_path' => $m['file_path'],
                'reason'    => $reason
            ];
        } else {
            if ((int)($m['is_available'] ?? 1) !== 1) {
                $db->prepare("UPDATE movies SET is_available = 1 WHERE id = ?")->execute([$m['id']]);
            }
            $healthyCount++;
        }
    }

    // 2. Reconcile pending import_queue items against physical storage
    $stmtQueue = $db->query("SELECT * FROM import_queue WHERE status IN ('pending', 'reviewing')");
    $delQueueStmt = $db->prepare("DELETE FROM import_queue WHERE id = ?");
    $ssdMountedNow = isSecondSsdMounted();
    foreach ($stmtQueue->fetchAll() as $q) {
        $qPath = $q['file_path'] ?? '';
        // Preserve Second SSD queue entries while /mnt/ssd_e is temporarily unmounted
        if (!$ssdMountedNow && strpos($qPath, MFLIX_SSD_MOUNT . '/') === 0) {
            continue;
        }
        $qReason = evaluateMediaPlayability($qPath, false);
        if ($qReason !== null) {
            if (strpos($qReason, 'Missing') === false) {
                archiveEntryToDeleted($db, $q, '[Queue] ' . $qReason);
            }
            $delQueueStmt->execute([$q['id']]);
        }
    }

    $durationMs = round((microtime(true) - $startTime) * 1000, 2);

    $logMsg = "[Health Check] Checked {$totalChecked} indexed media files: {$healthyCount} playable on disk, {$removedCount} missing/unplayable archived.";
    $logStmt = $db->prepare("INSERT INTO activity_logs (level, message) VALUES (?, ?)");
    $logStmt->execute([($removedCount > 0 ? 'warning' : 'info'), $logMsg]);

    $totalActive = (int)$db->query("SELECT count(*) FROM movies WHERE is_available = 1")->fetchColumn();
    $totalQueue = (int)$db->query("SELECT count(*) FROM import_queue WHERE status IN ('pending', 'reviewing')")->fetchColumn();
    $totalDeleted = (int)$db->query("SELECT count(*) FROM deleted_files")->fetchColumn();

    return [
        'success'       => true,
        'healthy'       => ($removedCount === 0),
        'total_checked' => $totalChecked,
        'healthy_count' => $healthyCount,
        'missing_count' => $removedCount,
        'missing_files' => $missingFiles,
        'duration_ms'   => $durationMs,
        'total_active'  => $totalActive,
        'total_queue'   => $totalQueue,
        'total_deleted' => $totalDeleted,
        'message'       => $logMsg
    ];
}

if ($action === 'health_check') {
    $result = performDriveHealthCheck($db);
    echo json_encode($result);
    exit;
}

if ($action === 'startup_reconcile') {
    $result = performDriveHealthCheck($db);
    $result['added_to_queue'] = 0;
    $result['moved_to_deleted'] = $result['missing_count'];
    echo json_encode($result);
    exit;
}

if ($action === 'get_deleted') {
    $stmt = $db->query("SELECT * FROM deleted_files ORDER BY detected_at DESC");
    $items = $stmt->fetchAll();
    echo json_encode([
        'success' => true,
        'count' => count($items),
        'items' => $items
    ]);
    exit;
}

if ($action === 'clear_deleted') {
    $id = (int)($_POST['id'] ?? $_GET['id'] ?? 0);
    if ($id > 0) {
        $stmt = $db->prepare("DELETE FROM deleted_files WHERE id = ?");
        $stmt->execute([$id]);
    } else {
        $db->exec("DELETE FROM deleted_files");
    }
    echo json_encode(['success' => true]);
    exit;
}

if ($action === 'recheck_deleted') {
    $id = (int)($_POST['id'] ?? $_GET['id'] ?? 0);
    $stmt = $db->prepare("SELECT * FROM deleted_files WHERE id = ?");
    $stmt->execute([$id]);
    $item = $stmt->fetch();
    if (!$item) {
        echo json_encode(['success' => false, 'restored' => false, 'message' => 'Entry not found.']);
        exit;
    }

    $candidatePath = $item['file_path'] ?? '';
    $reason = evaluateMediaPlayability($candidatePath, true);
    if ($reason !== null && !empty($candidatePath)) {
        $relocated = findFileOnSecondSsd(basename($candidatePath));
        if ($relocated) {
            $candidatePath = $relocated;
            $reason = evaluateMediaPlayability($candidatePath, true);
        }
    }

    if ($reason === null && !empty($candidatePath)) {
        $stmtQ = $db->prepare("
            INSERT OR REPLACE INTO import_queue (file_path, filename, file_size, title, type, series_name, season, episode, poster_path, backdrop_path, status, updated_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending', datetime('now'))
        ");
        $stmtQ->execute([
            $candidatePath, basename($candidatePath), @filesize($candidatePath) ?: $item['file_size'], $item['title'],
            $item['type'], $item['series_name'], $item['season'], $item['episode'],
            $item['poster_path'], $item['backdrop_path']
        ]);
        $delStmt = $db->prepare("DELETE FROM deleted_files WHERE id = ?");
        $delStmt->execute([$id]);
        echo json_encode(['success' => true, 'restored' => true, 'message' => 'Playable file verified! Restored to Staging Queue for manual approval.']);
    } else {
        $upErr = $db->prepare("UPDATE deleted_files SET reason = ? WHERE id = ?");
        $upErr->execute([$reason ?: 'Physical file missing on disk', $id]);
        echo json_encode(['success' => false, 'restored' => false, 'message' => $reason ?: 'Physical file is still missing or unplayable.']);
    }
    exit;
}

if ($action === 'recheck_all_deleted') {
    $rows = $db->query("SELECT * FROM deleted_files")->fetchAll();
    $restored = 0;
    $stillMissing = 0;
    $stmtQ = $db->prepare("
        INSERT OR REPLACE INTO import_queue (file_path, filename, file_size, title, type, series_name, season, episode, poster_path, backdrop_path, status, updated_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending', datetime('now'))
    ");
    $delStmt = $db->prepare("DELETE FROM deleted_files WHERE id = ?");
    $upErr = $db->prepare("UPDATE deleted_files SET reason = ? WHERE id = ?");

    foreach ($rows as $item) {
        $candidatePath = $item['file_path'] ?? '';
        $reason = evaluateMediaPlayability($candidatePath, true);
        if ($reason !== null && !empty($candidatePath)) {
            $relocated = findFileOnSecondSsd(basename($candidatePath));
            if ($relocated) {
                $candidatePath = $relocated;
                $reason = evaluateMediaPlayability($candidatePath, true);
            }
        }
        if ($reason === null && !empty($candidatePath)) {
            $stmtQ->execute([
                $candidatePath, basename($candidatePath), @filesize($candidatePath) ?: $item['file_size'], $item['title'],
                $item['type'], $item['series_name'], $item['season'], $item['episode'],
                $item['poster_path'], $item['backdrop_path']
            ]);
            $delStmt->execute([$item['id']]);
            $restored++;
        } else {
            $upErr->execute([$reason ?: 'Physical file missing on disk', $item['id']]);
            $stillMissing++;
        }
    }
    echo json_encode(['success' => true, 'restored' => $restored, 'still_missing' => $stillMissing]);
    exit;
}

if ($action === 'browse_server_dir') {
    $roots = getAllowedBrowseRoots();
    $requestedPath = trim($_GET['path'] ?? $_POST['path'] ?? '');
    if ($requestedPath === '') {
        $requestedPath = !empty($roots) ? $roots[0]['path'] : '/home/mphatic';
    }
    $resolvedDir = isAllowedMflixSourcePath($requestedPath);
    if (!$resolvedDir || !is_dir($resolvedDir) || !is_readable($resolvedDir)) {
        http_response_code(400);
        echo json_encode([
            'success' => false,
            'error' => 'Directory not accessible or outside allowed storage roots',
            'roots' => $roots
        ]);
        exit;
    }

    $inLib = [];
    foreach ($db->query("SELECT file_path FROM movies")->fetchAll() as $r) {
        if (!empty($r['file_path'])) $inLib[$r['file_path']] = true;
    }
    $inQ = [];
    foreach ($db->query("SELECT file_path FROM import_queue WHERE status IN ('pending', 'reviewing')")->fetchAll() as $r) {
        if (!empty($r['file_path'])) $inQ[$r['file_path']] = true;
    }

    $dirs = [];
    $videos = [];
    $skipDirs = ['mspot', '$recycle.bin', 'system volume information', '.git', 'node_modules'];
    foreach (@scandir($resolvedDir) ?: [] as $entry) {
        if ($entry === '.' || $entry === '..' || $entry[0] === '.') {
            continue;
        }
        $full = $resolvedDir . '/' . $entry;
        if (is_dir($full)) {
            if (in_array(strtolower($entry), $skipDirs, true) || !is_readable($full)) {
                continue;
            }
            $dirs[] = ['name' => $entry, 'path' => realpath($full) ?: $full];
        } elseif (is_file($full)) {
            $ext = strtolower(pathinfo($entry, PATHINFO_EXTENSION));
            if (!in_array($ext, MFLIX_VIDEO_EXTENSIONS, true)) {
                continue;
            }
            $realFile = realpath($full) ?: $full;
            $videos[] = [
                'name' => $entry,
                'full_path' => $realFile,
                'size' => @filesize($realFile) ?: 0,
                'ext' => $ext,
                'in_library' => isset($inLib[$realFile]),
                'in_queue' => isset($inQ[$realFile]),
            ];
        }
    }

    usort($dirs, function ($a, $b) { return strcasecmp($a['name'], $b['name']); });
    usort($videos, function ($a, $b) { return strcasecmp($a['name'], $b['name']); });

    $parentDir = dirname($resolvedDir);
    $allowedParent = ($parentDir !== $resolvedDir) ? isAllowedMflixSourcePath($parentDir) : null;

    echo json_encode([
        'success' => true,
        'ssd_mounted' => isSecondSsdMounted(),
        'current_path' => $resolvedDir,
        'parent_path' => $allowedParent,
        'roots' => $roots,
        'dirs' => $dirs,
        'files' => $videos
    ]);
    exit;
}

if ($action === 'index_files' || $action === 'manual_index') {
    $rawInput = file_get_contents('php://input');
    $input = json_decode($rawInput, true);
    if (!is_array($input)) {
        $input = $_POST;
    }

    $baseDir = trim($input['base_dir'] ?? '');
    if (empty($baseDir) || !is_dir($baseDir)) {
        if (isSecondSsdMounted()) {
            $baseDir = MFLIX_SSD_ROOT;
        } else {
            $stmtSetting = $db->query("SELECT value FROM settings WHERE key = 'movies_dir'");
            $row = $stmtSetting->fetch();
            $baseDir = ($row && !empty($row['value']) && is_dir($row['value'])) ? $row['value'] : '/home/mphatic/Videos';
        }
    }

    if (is_dir($baseDir)) {
        $stmt = $db->prepare("INSERT OR REPLACE INTO settings (key, value) VALUES ('movies_dir', ?)");
        $stmt->execute([$baseDir]);
    }

    $overrideSeries = trim($input['series_name'] ?? '');

    $files = $input['files'] ?? [];
    if (is_string($files)) {
        $files = json_decode($files, true) ?: [];
    }

    if (!is_array($files) || empty($files)) {
        http_response_code(400);
        echo json_encode(['error' => 'No files provided for indexing.']);
        exit;
    }

    $staged = [];
    $movedCount = 0;
    $copiedCount = 0;
    $unplayable = [];
    $alreadyInLibrary = [];
    $alreadyInQueue = [];
    $notFound = [];
    $skippedUnsupported = [];

    $stmtCheckMovie = $db->prepare("SELECT id, title FROM movies WHERE file_path = ?");
    $stmtCheckQueue = $db->prepare("SELECT id, title, status FROM import_queue WHERE file_path = ?");
    $stmtInsertQueue = $db->prepare("
        INSERT OR REPLACE INTO import_queue (
            filename, file_path, title, year, rating, overview, poster_path, backdrop_path, genres, runtime, type, season, episode, series_name, file_size, status, updated_at
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending', datetime('now'))
    ");

    foreach ($files as $f) {
        $filename = is_array($f) ? trim((string)($f['name'] ?? '')) : basename((string)$f);
        $explicitFullPath = is_array($f) ? trim((string)($f['full_path'] ?? '')) : '';
        $relativePath = is_array($f) ? trim((string)($f['relative_path'] ?? ($f['path'] ?? ''))) : '';
        $fileSize = is_array($f) ? (int)($f['size'] ?? 0) : 0;

        if ($filename === '' && $explicitFullPath !== '') {
            $filename = basename($explicitFullPath);
        }
        if ($filename === '') {
            continue;
        }

        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        if (!in_array($ext, MFLIX_VIDEO_EXTENSIONS, true)) {
            $skippedUnsupported[] = [
                'filename' => $filename,
                'error' => "Unsupported extension (.{$ext})"
            ];
            continue;
        }

        // 1. Resolve physical file safely (explicit server path -> relative/base -> recursive literal search)
        $physicalPath = null;
        if ($explicitFullPath !== '') {
            $allowedFull = isAllowedMflixSourcePath($explicitFullPath);
            if ($allowedFull && is_file($allowedFull)) {
                $physicalPath = $allowedFull;
            }
        }
        if (!$physicalPath) {
            $physicalPath = findPhysicalMediaFile($filename, $relativePath, $baseDir, $fileSize);
        }

        // 2. File existence verification
        if (!$physicalPath || !file_exists($physicalPath)) {
            $notFound[] = [
                'filename' => $filename,
                'error' => "File not found on Second SSD (/mnt/ssd_e), Downloads, Videos, or Desktop"
            ];
            continue;
        }

        // 3. Check duplicate status BEFORE relocating so we never duplicate an already-tracked file
        $stmtCheckMovie->execute([$physicalPath]);
        $existingMovie = $stmtCheckMovie->fetch();
        if ($existingMovie) {
            $alreadyInLibrary[] = [
                'id' => $existingMovie['id'],
                'title' => $existingMovie['title'],
                'file_path' => $physicalPath
            ];
            continue;
        }

        $stmtCheckQueue->execute([$physicalPath]);
        $existingQueue = $stmtCheckQueue->fetch();
        if ($existingQueue && in_array($existingQueue['status'], ['pending', 'reviewing'], true)) {
            $alreadyInQueue[] = [
                'id' => $existingQueue['id'],
                'title' => $existingQueue['title'],
                'status' => $existingQueue['status'],
                'file_path' => $physicalPath
            ];
            continue;
        }

        // 4. Clean Title Parsing for Queue
        $parsed = cleanVideoTitle($filename);
        $cleanTitle = $parsed['clean_title'];
        $parsedYear = $parsed['year'];
        $mediaType = $parsed['type'];
        $season = $parsed['season'];
        $episode = $parsed['episode'];
        $finalTitle = $parsed['title'];

        $seriesName = $overrideSeries ?: ($parsed['series_name'] ?? (($mediaType === 'series' || $mediaType === 'anime') ? $cleanTitle : null));
        if (!$seriesName) {
            $folderHint = inferFolderSeriesHint($relativePath, $physicalPath);
            if ($folderHint !== null) {
                $seriesName = $folderHint;
                $mediaType = ($mediaType === 'movie') ? 'series' : $mediaType;
            }
        }

        // 5. Playability check before moving/staging
        $playErr = evaluateMediaPlayability($physicalPath, true);
        if ($playErr !== null) {
            archiveEntryToDeleted($db, [
                'id'          => null,
                'title'       => $finalTitle,
                'series_name' => $seriesName,
                'season'      => $season,
                'episode'     => $episode,
                'file_path'   => $physicalPath,
                'file_size'   => $fileSize > 0 ? $fileSize : (@filesize($physicalPath) ?: 0),
                'type'        => $mediaType
            ], $playErr);
            $unplayable[] = [
                'filename' => $filename,
                'error'    => $playErr
            ];
            continue;
        }

        // 6. Safely relocate file onto Second SSD (/mnt/ssd_e/mflix) if not already there
        $movedToSsd = false;
        $copiedToSsd = false;
        if (isSecondSsdMounted() && strpos($physicalPath, MFLIX_SSD_ROOT . '/') !== 0) {
            $actualSrcSize = @filesize($physicalPath) ?: $fileSize;
            $destPath = resolveSsdMflixDestination($filename, $seriesName, $relativePath, $actualSrcSize);
            if ($destPath !== null) {
                $moveRes = safeMoveFileToSsd($physicalPath, $destPath);
                if (!empty($moveRes['ok']) && !empty($moveRes['path'])) {
                    $newPath = $moveRes['path'];
                    $actLabel = $moveRes['source_deleted'] ? 'Moved' : ($moveRes['action'] === 'reused_existing' ? 'Linked existing' : 'Copied');
                    $movedLog = $db->prepare("INSERT INTO activity_logs (level, message) VALUES ('info', ?)");
                    $movedLog->execute(["[Second SSD Move] {$actLabel} {$filename} ({$physicalPath}) -> {$newPath}"]);
                    $physicalPath = $newPath;
                    if (!empty($moveRes['source_deleted'])) {
                        $movedToSsd = true;
                        $movedCount++;
                    } elseif ($moveRes['action'] === 'copied') {
                        $copiedToSsd = true;
                        $copiedCount++;
                    }
                }
            }
        }

        // 7. Re-check duplicates at resolved Second SSD destination path
        $stmtCheckMovie->execute([$physicalPath]);
        $existingMovie = $stmtCheckMovie->fetch();
        if ($existingMovie) {
            $alreadyInLibrary[] = [
                'id' => $existingMovie['id'],
                'title' => $existingMovie['title'],
                'file_path' => $physicalPath
            ];
            continue;
        }

        $stmtCheckQueue->execute([$physicalPath]);
        $existingQueue = $stmtCheckQueue->fetch();
        if ($existingQueue && in_array($existingQueue['status'], ['pending', 'reviewing'], true)) {
            $alreadyInQueue[] = [
                'id' => $existingQueue['id'],
                'title' => $existingQueue['title'],
                'status' => $existingQueue['status'],
                'file_path' => $physicalPath
            ];
            continue;
        }

        $overview = "Local high-definition media file. Pending manual verification in staging queue.";
        $poster = null;
        $backdrop = null;

        $inherited = findSeriesMetadata($db, $seriesName ?: $cleanTitle);
        if ($inherited) {
            if (!empty($inherited['overview'])) $overview = $inherited['overview'];
            if (!empty($inherited['poster_path'])) $poster = $inherited['poster_path'];
            if (!empty($inherited['backdrop_path'])) $backdrop = $inherited['backdrop_path'];
        }

        // Auto-detect local companion artwork in parent directory
        if (!$poster && !empty($physicalPath)) {
            $fDir = dirname($physicalPath);
            foreach (['poster.jpg', 'cover.jpg', 'folder.jpg', 'fanart.jpg', 'poster.png', 'cover.png'] as $imgName) {
                if (file_exists($fDir . '/' . $imgName) && filesize($fDir . '/' . $imgName) > 1000) {
                    $poster = $fDir . '/' . $imgName;
                    break;
                }
            }
        }

        $genres = ($mediaType === 'anime' ? 'Anime' : ($mediaType === 'series' ? 'TV Series' : 'Movie'));
        $actualSize = @filesize($physicalPath) ?: ($fileSize > 0 ? $fileSize : 0);

        $db->prepare("DELETE FROM deleted_files WHERE file_path = ?")->execute([$physicalPath]);
        $stmtInsertQueue->execute([
            basename($physicalPath), $physicalPath, $finalTitle, $parsedYear, 8.0, $overview, $poster, $backdrop,
            $genres, null, $mediaType, $season, $episode, $seriesName, $actualSize
        ]);
        $queueId = (int)$db->lastInsertId();

        $staged[] = [
            'queue_id' => $queueId,
            'title' => $finalTitle,
            'type' => $mediaType,
            'series_name' => $seriesName,
            'file_path' => $physicalPath,
            'moved_to_ssd' => $movedToSsd,
            'copied_to_ssd' => $copiedToSsd,
            'size' => $actualSize
        ];
    }

    if (count($staged) > 0) {
        $logMsg = "[Staging Queue] Staged " . count($staged) . " video file(s) ({$movedCount} moved, {$copiedCount} copied to Second SSD) for manual verification.";
        $logStmt = $db->prepare("INSERT INTO activity_logs (level, message) VALUES ('info', ?)");
        $logStmt->execute([$logMsg]);
    }

    $totalQueue = (int)$db->query("SELECT count(*) FROM import_queue WHERE status IN ('pending', 'reviewing')")->fetchColumn();

    echo json_encode([
        'success' => true,
        'ssd_mounted' => isSecondSsdMounted(),
        'total_staged' => count($staged),
        'moved_count' => $movedCount,
        'copied_count' => $copiedCount,
        'total_queue' => $totalQueue,
        'staged' => $staged,
        'unplayable' => $unplayable,
        'already_in_library' => $alreadyInLibrary,
        'already_in_queue' => $alreadyInQueue,
        'not_found' => $notFound,
        'skipped_unsupported' => $skippedUnsupported
    ]);
    exit;
}

if ($action === 'scan') {
    $cmd = '/usr/bin/python3 ' . escapeshellarg(__DIR__ . '/ssd_crawler.py') . ' --once 2>/dev/null';
    $out = trim((string)@shell_exec($cmd));
    $decoded = @json_decode($out, true);
    if (is_array($decoded) && !empty($decoded['ok'])) {
        $published = (int)($decoded['crawl']['published'] ?? 0);
        $removed = (int)($decoded['health']['archived'] ?? 0);
        $healthy = (int)($decoded['health']['healthy'] ?? 0);
        echo json_encode([
            'success' => true,
            'ok' => true,
            'added' => $published,
            'published' => $published,
            'removed' => $removed,
            'health_checked' => $healthy,
            'crawl' => $decoded['crawl'] ?? [],
            'health' => $decoded['health'] ?? [],
            'notice' => "Direct scan complete: {$published} new video(s) published live from /mnt/ssd_e/mflix."
        ]);
    } else {
        echo json_encode([
            'success' => false,
            'ok' => false,
            'mounted' => isSecondSsdMounted(),
            'error' => 'Direct SSD scan returned unexpected output'
        ]);
    }
    exit;
}

if ($action === 'rematch') {
    $input = json_decode(file_get_contents('php://input'), true);
    $id = (int)($input['id'] ?? 0);
    $title = trim($input['title'] ?? '');
    
    if (!$id || !$title) {
        http_response_code(400);
        echo json_encode(['error' => 'Movie ID and title required']);
        exit;
    }

    $year = $input['year'] ?? null;
    $rating = $input['rating'] ?? null;
    $overview = $input['overview'] ?? null;
    $poster = $input['poster_path'] ?? null;
    $backdrop = $input['backdrop_path'] ?? null;
    $genres = $input['genres'] ?? null;

    $stmt = $db->prepare("
        UPDATE movies
        SET title = ?, year = ?, rating = ?, overview = ?, poster_path = ?, backdrop_path = ?, genres = ?
        WHERE id = ?
    ");
    $stmt->execute([$title, $year, $rating, $overview, $poster, $backdrop, $genres, $id]);

    echo json_encode(['success' => true]);
    exit;
}

// Wishlist/Torrent feature purged for 100% offline autonomy


if ($action === 'movie') {
    $id = $_GET['id'] ?? 0;
    $stmt = $db->prepare("SELECT * FROM movies WHERE id = ?");
    $stmt->execute([$id]);
    $movie = $stmt->fetch();
    
    if ($movie) {
        echo json_encode($movie);
    } else {
        http_response_code(404);
        echo json_encode(['error' => 'Not found']);
    }
    exit;
}

if ($action === 'media_tracks') {
    $id = $_GET['id'] ?? 0;
    $stmt = $db->prepare("SELECT file_path FROM movies WHERE id = ?");
    $stmt->execute([$id]);
    $movie = $stmt->fetch();
    if (!$movie || !file_exists($movie['file_path'])) {
        http_response_code(404);
        echo json_encode(['error' => 'Not found']);
        exit;
    }
    
    $file = $movie['file_path'];
    $dir = dirname($file);
    $baseName = pathinfo($file, PATHINFO_FILENAME);

    $audioTracks = [];
    $subtitleTracks = [];

    // 1. External Subtitle Files (.srt, .vtt, .ass)
    $sidecars = [];
    if (is_dir($dir)) {
        $dirEntries = @scandir($dir);
        if ($dirEntries) {
            foreach ($dirEntries as $entry) {
                if (strpos($entry, $baseName) === 0 && preg_match('/\.(srt|vtt|ass)$/i', $entry)) {
                    $sidecars[] = $dir . '/' . $entry;
                }
            }
        }
    }
    if ($sidecars) {
        foreach ($sidecars as $sc) {
            $scName = basename($sc);
            $scExt = strtolower(pathinfo($sc, PATHINFO_EXTENSION));
            $label = $scName;
            $lang = 'en';
            if (preg_match('/\.([a-z]{2,3})\.(srt|vtt|ass)$/i', $scName, $m)) {
                $lang = strtolower($m[1]);
                $label = strtoupper($lang) . " (" . strtoupper($scExt) . ")";
            }
            $subtitleTracks[] = [
                'id' => 'ext_' . base64_encode($sc),
                'label' => $label,
                'lang' => $lang,
                'type' => 'external'
            ];
        }
    }


    // 2. ffprobe inspection for embedded audio, subtitles & video decoder profile
    $langNameMap = [
        'eng' => 'English', 'en' => 'English',
        'hin' => 'Hindi', 'hi' => 'Hindi',
        'jpn' => 'Japanese', 'ja' => 'Japanese', 'jp' => 'Japanese',
        'tam' => 'Tamil', 'ta' => 'Tamil',
        'tel' => 'Telugu', 'te' => 'Telugu',
        'mal' => 'Malayalam', 'ml' => 'Malayalam',
        'kan' => 'Kannada', 'kn' => 'Kannada',
        'ben' => 'Bengali', 'bn' => 'Bengali',
        'pan' => 'Punjabi', 'pa' => 'Punjabi',
        'mar' => 'Marathi', 'mr' => 'Marathi',
        'urd' => 'Urdu', 'ur' => 'Urdu',
        'spa' => 'Spanish', 'es' => 'Spanish',
        'fre' => 'French', 'fra' => 'French', 'fr' => 'French',
        'ger' => 'German', 'deu' => 'German', 'de' => 'German',
        'kor' => 'Korean', 'ko' => 'Korean',
        'zho' => 'Chinese', 'chi' => 'Chinese', 'zh' => 'Chinese',
        'rus' => 'Russian', 'ru' => 'Russian',
        'ara' => 'Arabic', 'ar' => 'Arabic',
        'por' => 'Portuguese', 'pt' => 'Portuguese',
        'ita' => 'Italian', 'it' => 'Italian',
        'ind' => 'Indonesian', 'id' => 'Indonesian',
        'tha' => 'Thai', 'th' => 'Thai',
        'vie' => 'Vietnamese', 'vi' => 'Vietnamese',
        'tur' => 'Turkish', 'tr' => 'Turkish',
        'sna' => 'Shona', 'sn' => 'Shona',
        'nde' => 'Ndebele', 'nd' => 'Ndebele',
    ];
    $detectLangName = function (string $code, string $titleTag) use ($langNameMap): string {
        $c = strtolower(trim($code));
        if ($c !== '' && $c !== 'und' && isset($langNameMap[$c])) {
            return $langNameMap[$c];
        }
        $t = strtolower($titleTag);
        foreach (['english', 'hindi', 'japanese', 'tamil', 'telugu', 'korean', 'spanish', 'french', 'german', 'chinese', 'mandarin', 'cantonese', 'arabic', 'russian', 'italian', 'portuguese', 'urdu', 'bengali', 'punjabi', 'malayalam', 'kannada'] as $kw) {
            if (strpos($t, $kw) !== false) {
                return ucfirst($kw);
            }
        }
        if ($c !== '' && $c !== 'und') return strtoupper($c);
        return '';
    };

    $videoInfo = [
        'codec' => 'h264',
        'width' => 0,
        'height' => 0,
        'res_label' => 'HD',
        'pix_fmt' => 'yuv420p',
        'is_hevc' => false,
        'is_10bit' => false,
        'hw_accel' => false,
        'hls_available' => false,
        'use_hls' => false,
        'duration_sec' => 0.0,
    ];
    $ctxHealth = stream_context_create(['http' => ['timeout' => 0.4]]);
    $hwRaw = @file_get_contents('http://127.0.0.1:45457/health', false, $ctxHealth);
    if ($hwRaw) {
        $hwJson = @json_decode($hwRaw, true);
        if (!empty($hwJson['vaapi'])) $videoInfo['hw_accel'] = true;
        if (!empty($hwJson['hls'])) $videoInfo['hls_available'] = true;
    } elseif (is_readable('/dev/dri/renderD128') && is_writable('/dev/dri/renderD128')) {
        $videoInfo['hw_accel'] = true;
    }

    $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
    $escaped = escapeshellarg($file);
    $json = shell_exec("ffprobe -v quiet -print_format json -show_format -show_streams {$escaped}");
    $isBadLevel = false;
    $isHeAacFirst = false;
    $firstAudioCodec = 'aac';
    if ($json) {
        $probe = json_decode($json, true);
        if (!empty($probe['format']['duration'])) {
            $videoInfo['duration_sec'] = round((float)$probe['format']['duration'], 2);
        }
        if (!empty($probe['streams'])) {
            $aIdx = 0;
            $seenVideo = false;
            foreach ($probe['streams'] as $st) {
                $ctype = $st['codec_type'] ?? '';
                if ($ctype === 'video' && !$seenVideo && ($st['disposition']['attached_pic'] ?? 0) == 0) {
                    $seenVideo = true;
                    $vc = strtolower((string)($st['codec_name'] ?? 'h264'));
                    $vw = (int)($st['width'] ?? 0);
                    $vh = (int)($st['height'] ?? 0);
                    $vp = strtolower((string)($st['pix_fmt'] ?? 'yuv420p'));
                    $vl = (int)($st['level'] ?? 40);
                    $resLbl = 'HD';
                    if ($vw >= 3800 || $vh >= 2100) $resLbl = '4K';
                    elseif ($vw >= 1800 || $vh >= 1000) $resLbl = '1080p';
                    elseif ($vw >= 1200 || $vh >= 700) $resLbl = '720p';
                    elseif ($vh > 0) $resLbl = $vh . 'p';
                    $videoInfo['codec'] = $vc;
                    $videoInfo['width'] = $vw;
                    $videoInfo['height'] = $vh;
                    $videoInfo['res_label'] = $resLbl;
                    $videoInfo['pix_fmt'] = $vp;
                    $videoInfo['is_hevc'] = ($vc === 'hevc');
                    $videoInfo['is_10bit'] = (strpos($vp, '10') !== false || strpos(strtolower((string)($st['profile'] ?? '')), '10') !== false);
                    $isBadLevel = ($vc === 'h264' && ($vw > 1280 || $vh > 720) && $vl > 0 && $vl < 40);
                } elseif ($ctype === 'audio') {
                    $lang = strtolower((string)($st['tags']['language'] ?? 'und'));
                    $titleTag = trim((string)($st['tags']['title'] ?? ''));
                    $codec = strtoupper((string)($st['codec_name'] ?? 'AAC'));
                    $aProf = strtolower((string)($st['profile'] ?? ''));
                    if ($aIdx === 0) {
                        $firstAudioCodec = strtolower($codec);
                        if ($firstAudioCodec === 'aac' && strpos($aProf, 'he-aac') !== false) {
                            $isHeAacFirst = true;
                        }
                    }
                    $channels = (int)($st['channels'] ?? 2);
                    $chStr = ($channels >= 8) ? '7.1' : (($channels >= 6) ? '5.1' : (($channels === 1) ? '1.0' : '2.0'));
                    $langName = $detectLangName($lang, $titleTag);
                    $isDefault = !empty($st['disposition']['default']);

                    $shortName = $langName !== '' ? $langName : ($titleTag !== '' ? $titleTag : ("Audio " . ($aIdx + 1)));
                    $fullLabel = $shortName;
                    if ($titleTag !== '' && stripos($titleTag, $shortName) === false && strlen($titleTag) <= 28) {
                        $fullLabel .= " · {$titleTag}";
                    }
                    $fullLabel .= " ({$codec} {$chStr})";

                    $audioTracks[] = [
                        'index' => $aIdx,
                        'codec' => strtolower($codec),
                        'channels' => $channels,
                        'channel_str' => $chStr,
                        'lang' => $lang,
                        'lang_name' => $langName ?: $shortName,
                        'short_label' => $shortName,
                        'label' => $fullLabel,
                        'is_default' => $isDefault,
                    ];
                    $aIdx++;
                } elseif ($ctype === 'subtitle') {
                    $sIdx = $st['index'];
                    $lang = strtolower((string)($st['tags']['language'] ?? 'und'));
                    $title = trim((string)($st['tags']['title'] ?? ($st['codec_name'] ?? 'Subtitle')));
                    $langName = $detectLangName($lang, $title) ?: strtoupper($lang);
                    $subtitleTracks[] = [
                        'id' => 'emb_' . $sIdx,
                        'label' => $langName . ($title && stripos($title, $langName) === false ? " ({$title})" : ""),
                        'lang' => $lang,
                        'type' => 'embedded'
                    ];
                }
            }
        }
    }

    // Recommend On-Demand VAAPI HLS for HEVC/MKV/10-bit/HE-AAC/L3.1 streams so full duration & instant seeking work cleanly
    $canDirectNative = in_array($ext, ['mp4', 'webm'], true)
        && in_array($videoInfo['codec'], ['h264', 'vp9', 'av1'], true)
        && in_array($firstAudioCodec, ['aac', 'mp3', 'opus', 'flac', 'vorbis'], true)
        && !$videoInfo['is_10bit']
        && !$isBadLevel
        && !$isHeAacFirst;
    $videoInfo['use_hls'] = $videoInfo['hls_available'] && !$canDirectNative;

    if (empty($audioTracks)) {
        $audioTracks[] = [
            'index' => 0,
            'codec' => 'auto',
            'channels' => 2,
            'channel_str' => '2.0',
            'lang' => 'und',
            'lang_name' => 'Default Audio',
            'short_label' => 'Default',
            'label' => 'Track 1 · Default Audio',
            'is_default' => true,
        ];
    }

    echo json_encode([
        'audio_tracks' => $audioTracks,
        'subtitle_tracks' => $subtitleTracks,
        'video_info' => $videoInfo,
    ]);
    exit;
}

if ($action === 'progress') {
    $id = (int)($_GET['id'] ?? 0);
    $device_id = $_GET['device_id'] ?? 'default';
    
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $raw = file_get_contents('php://input');
        $data = json_decode($raw, true);
        $position = (float)($data['position'] ?? 0);
        $duration = (float)($data['duration'] ?? 0);
        
        if ($id > 0 && $duration > 0) {
            $stmt = $db->prepare("
                INSERT INTO watch_progress (movie_id, device_id, position, duration, updated_at)
                VALUES (?, ?, ?, ?, datetime('now'))
                ON CONFLICT(movie_id, device_id) DO UPDATE SET
                    position = excluded.position,
                    duration = excluded.duration,
                    updated_at = excluded.updated_at
            ");
            $stmt->execute([$id, $device_id, $position, $duration]);
            if ($device_id !== 'default') {
                $stmt->execute([$id, 'default', $position, $duration]);
            }
        }
        echo json_encode(['ok' => true]);
    } else {
        $stmt = $db->prepare("
            SELECT COALESCE(p.position, p_def.position, 0) as position,
                   COALESCE(p.duration, p_def.duration, 0) as duration
            FROM movies m
            LEFT JOIN watch_progress p ON m.id = p.movie_id AND p.device_id = ?
            LEFT JOIN watch_progress p_def ON m.id = p_def.movie_id AND p_def.device_id = 'default'
            WHERE m.id = ?
        ");
        $stmt->execute([$device_id, $id]);
        $progress = $stmt->fetch();
        echo json_encode($progress ?: ['position' => 0, 'duration' => 0]);
    }
    exit;
}

if ($action === 'set_watch_state') {
    $raw = file_get_contents('php://input');
    $data = json_decode($raw, true) ?: [];
    
    $id = (int)($data['id'] ?? $data['movie_id'] ?? $_POST['id'] ?? $_POST['movie_id'] ?? $_GET['id'] ?? $_GET['movie_id'] ?? 0);
    $state = $data['state'] ?? $_POST['state'] ?? $_GET['state'] ?? 'watched';
    $device_id = $data['device_id'] ?? $_POST['device_id'] ?? $_GET['device_id'] ?? 'default';
    $allEpisodes = !empty($data['all_episodes']) || !empty($_POST['all_episodes']) || !empty($_GET['all_episodes']);
    $seriesName = $data['series_name'] ?? $_POST['series_name'] ?? $_GET['series_name'] ?? null;

    if ($id <= 0 && empty($seriesName)) {
        http_response_code(400);
        echo json_encode(['error' => 'Valid movie id or series name required']);
        exit;
    }

    $targets = [];
    if (!empty($seriesName)) {
        $stmtS = $db->prepare("SELECT id, runtime FROM movies WHERE series_name = ? OR title LIKE ?");
        $stmtS->execute([$seriesName, '%' . $seriesName . '%']);
        $targets = $stmtS->fetchAll();
    } elseif ($allEpisodes && $id > 0) {
        $stmtS = $db->prepare("SELECT series_name FROM movies WHERE id = ?");
        $stmtS->execute([$id]);
        $sName = $stmtS->fetchColumn();
        if (!empty($sName)) {
            $stmtAll = $db->prepare("SELECT id, runtime FROM movies WHERE series_name = ?");
            $stmtAll->execute([$sName]);
            $targets = $stmtAll->fetchAll();
        } else {
            $stmtSingle = $db->prepare("SELECT id, runtime FROM movies WHERE id = ?");
            $stmtSingle->execute([$id]);
            $targets = $stmtSingle->fetchAll();
        }
    } else {
        $stmtSingle = $db->prepare("SELECT id, runtime FROM movies WHERE id = ?");
        $stmtSingle->execute([$id]);
        $targets = $stmtSingle->fetchAll();
    }

    if (empty($targets)) {
        http_response_code(404);
        echo json_encode(['error' => 'No media items found']);
        exit;
    }

    $delStmt = $db->prepare("DELETE FROM watch_progress WHERE movie_id = ?");
    $pStmt = $db->prepare("SELECT duration FROM watch_progress WHERE movie_id = ? AND duration > 0 LIMIT 1");
    $saveStmt = $db->prepare("
        INSERT INTO watch_progress (movie_id, device_id, position, duration, updated_at)
        VALUES (?, ?, ?, ?, datetime('now'))
        ON CONFLICT(movie_id, device_id) DO UPDATE SET
            position = excluded.position,
            duration = excluded.duration,
            updated_at = excluded.updated_at
    ");

    foreach ($targets as $t) {
        $mid = (int)$t['id'];
        if ($state === 'unwatched') {
            $delStmt->execute([$mid]);
        } else {
            // Watched
            $runtimeSec = ((float)($t['runtime'] ?? 0)) * 60;
            $duration = $runtimeSec > 0 ? $runtimeSec : 3600;
            
            $pStmt->execute([$mid]);
            $exist = $pStmt->fetch();
            if ($exist && (float)$exist['duration'] > 0) {
                $duration = (float)$exist['duration'];
            }
            $position = $duration;

            $saveStmt->execute([$mid, $device_id, $position, $duration]);
            if ($device_id !== 'default') {
                $saveStmt->execute([$mid, 'default', $position, $duration]);
            }
        }
    }

    echo json_encode([
        'ok' => true,
        'success' => true,
        'watch_state' => $state,
        'updated_count' => count($targets),
        'position' => $state === 'watched' ? 100 : 0,
        'progress_pct' => $state === 'watched' ? 100 : 0
    ]);
    exit;
}

if ($action === 'continue') {
    $device_id = $_GET['device_id'] ?? 'default';
    $stmt = $db->prepare("
        SELECT m.id, m.title, m.year, m.poster_path, m.runtime, m.overview, m.genres,
               MAX(p.position) as position, MAX(p.duration) as duration, MAX(p.updated_at) as updated_at
        FROM watch_progress p
        JOIN movies m ON m.id = p.movie_id
        WHERE (p.device_id = ? OR p.device_id = 'default')
          AND p.position > 30 AND p.position < (p.duration * 0.9) AND p.position < (p.duration - 60)
        GROUP BY m.id
        ORDER BY updated_at DESC
        LIMIT 20
    ");
    $stmt->execute([$device_id]);
    $movies = $stmt->fetchAll();
    echo json_encode(['movies' => $movies]);
    exit;
}

if ($action === 'capture_snapshot') {
    $id = (int)($_POST['id'] ?? $_GET['id'] ?? 0);
    $isQueue = isset($_GET['queue']) || isset($_POST['queue']);
    $time = $_POST['time'] ?? $_GET['time'] ?? '00:01:30';
    if (is_numeric($time)) {
        $time = gmdate('H:i:s', max(1, (int)$time));
    }
    
    $file = null;
    if ($isQueue) {
        $stmt = $db->prepare("SELECT file_path FROM import_queue WHERE id = ?");
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        $file = $row['file_path'] ?? null;
    } else {
        $stmt = $db->prepare("SELECT file_path FROM movies WHERE id = ?");
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        $file = $row['file_path'] ?? null;
    }

    if (!$file || !file_exists($file)) {
        http_response_code(404);
        echo json_encode(['error' => 'Media file not found']);
        exit;
    }

    $thumbDir = __DIR__ . '/thumbnails';
    if (!is_dir($thumbDir)) @mkdir($thumbDir, 0777, true);
    
    $prefix = $isQueue ? 'q_' . $id : $id;
    $targetPath = $thumbDir . '/' . $prefix . '_poster.jpg';
    @unlink($targetPath);

    $escFile = escapeshellarg($file);
    $escThumb = escapeshellarg($targetPath);
    $escTime = escapeshellarg($time);
    $cmd = "ffmpeg -y -ss {$escTime} -i {$escFile} -vframes 1 -q:v 2 -update 1 {$escThumb} 2>&1";
    @exec($cmd);

    if (file_exists($targetPath) && filesize($targetPath) > 2000) {
        $ver = time();
        $posterUrl = "thumb.php?" . ($isQueue ? "queue_id={$id}" : "id={$id}") . "&type=poster&v={$ver}";
        if ($isQueue) {
            $upStmt = $db->prepare("UPDATE import_queue SET poster_path = ?, backdrop_path = ? WHERE id = ?");
            $upStmt->execute([$posterUrl, $posterUrl, $id]);
        } else {
            $upStmt = $db->prepare("UPDATE movies SET poster_path = ?, backdrop_path = ? WHERE id = ?");
            $upStmt->execute([$posterUrl, $posterUrl, $id]);
        }
        echo json_encode(['success' => true, 'poster_path' => $posterUrl]);
    } else {
        http_response_code(500);
        echo json_encode(['error' => 'Snapshot extraction failed from video at timestamp ' . $time]);
    }
    exit;
}

if ($action === 'gateway_stats') {
    $movieCount = (int)$db->query("SELECT count(*) FROM movies")->fetchColumn();
    $queueCount = (int)$db->query("SELECT count(*) FROM import_queue WHERE status IN ('pending', 'reviewing')")->fetchColumn();
    $latest = $db->query("SELECT id, title, type, poster_path, backdrop_path FROM movies ORDER BY id DESC LIMIT 1")->fetch();
    
    $latestTitle = $latest['title'] ?? null;
    $latestBackdrop = null;
    if ($latest) {
        $latestBackdrop = $latest['backdrop_path'] ?: $latest['poster_path'];
        if (empty($latestBackdrop) || strpos($latestBackdrop, 'thumb.php') !== false) {
            $latestBackdrop = '/mflix/thumb.php?id=' . $latest['id'] . '&type=backdrop';
        }
    }

    echo json_encode([
        'movies_count' => $movieCount,
        'queue_count' => $queueCount,
        'latest_title' => $latestTitle,
        'latest_backdrop' => $latestBackdrop
    ]);
    exit;
}

// 100% Offline: Online scraping removed


if ($action === 'logs') {
    $stmt = $db->query("SELECT id, request_id, level, message, created_at FROM activity_logs ORDER BY id DESC LIMIT 100");
    $logs = $stmt->fetchAll();
    echo json_encode(['logs' => $logs]);
    exit;
}

if ($action === 'clear_logs') {
    $db->exec("DELETE FROM activity_logs");
    $stmt = $db->prepare("INSERT INTO activity_logs (level, message) VALUES ('info', 'Activity logs cleared.')");
    $stmt->execute();
    echo json_encode(['success' => true]);
    exit;
}

if ($action === 'settings') {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $input = json_decode(file_get_contents('php://input'), true);
        $key = $input['key'] ?? '';
        $value = $input['value'] ?? '';
        if ($key) {
            $stmt = $db->prepare("INSERT OR REPLACE INTO settings (key, value) VALUES (?, ?)");
            $stmt->execute([$key, (string)$value]);
        }
        echo json_encode(['success' => true]);
    } else {
        $stmt = $db->query("SELECT key, value FROM settings");
        $rows = $stmt->fetchAll();
        $settings = [];
        foreach ($rows as $r) {
            $settings[$r['key']] = $r['value'];
        }
        echo json_encode(['settings' => $settings]);
    }
    exit;
}

if ($action === 'get_queue') {
    $stmt = $db->query("SELECT * FROM import_queue WHERE status IN ('pending', 'reviewing') ORDER BY id DESC");
    $allItems = $stmt->fetchAll();
    $validItems = [];
    $missingIds = [];
    $ssdMountedNow = isSecondSsdMounted();
    foreach ($allItems as $item) {
        $qPath = $item['file_path'] ?? '';
        if ($qPath !== '' && file_exists($qPath)) {
            $validItems[] = $item;
        } elseif (!$ssdMountedNow && strpos($qPath, MFLIX_SSD_MOUNT . '/') === 0) {
            // Preserve Second SSD queue entries when SSD is temporarily unmounted
            continue;
        } else {
            $missingIds[] = (int)$item['id'];
        }
    }
    if (!empty($missingIds)) {
        $in = implode(',', $missingIds);
        $db->exec("DELETE FROM import_queue WHERE id IN ($in)");
    }
    echo json_encode([
        'success' => true,
        'ssd_mounted' => $ssdMountedNow,
        'count' => count($validItems),
        'items' => $validItems
    ]);
    exit;
}

if ($action === 'get_queue_item') {
    $id = (int)($_GET['id'] ?? 0);
    $stmt = $db->prepare("SELECT * FROM import_queue WHERE id = ?");
    $stmt->execute([$id]);
    $item = $stmt->fetch();
    if (!$item) {
        http_response_code(404);
        echo json_encode(['error' => 'Queue item not found']);
        exit;
    }
    if (!empty($item['file_path']) && !file_exists($item['file_path'])) {
        if (!isSecondSsdMounted() && strpos($item['file_path'], MFLIX_SSD_MOUNT . '/') === 0) {
            http_response_code(503);
            echo json_encode(['error' => 'Second SSD (/mnt/ssd_e) is currently unmounted']);
            exit;
        }
        $del = $db->prepare("DELETE FROM import_queue WHERE id = ?");
        $del->execute([$id]);
        http_response_code(404);
        echo json_encode(['error' => 'Media file was deleted from disk and pruned from queue']);
        exit;
    }
    
    $stmtNext = $db->prepare("SELECT id FROM import_queue WHERE status IN ('pending', 'reviewing') AND id < ? ORDER BY id DESC LIMIT 1");
    $stmtNext->execute([$id]);
    $nextItem = $stmtNext->fetch();

    $stmtPrev = $db->prepare("SELECT id FROM import_queue WHERE status IN ('pending', 'reviewing') AND id > ? ORDER BY id ASC LIMIT 1");
    $stmtPrev->execute([$id]);
    $prevItem = $stmtPrev->fetch();

    $sName = !empty($item['series_name']) ? $item['series_name'] : $item['title'];
    $inheritedMeta = findSeriesMetadata($db, $sName);
    if ($inheritedMeta) {
        if ((empty($item['overview']) || $item['overview'] === "Local high-definition media file." || $item['overview'] === "Verified MFlix media entry.") && !empty($inheritedMeta['overview'])) {
            $item['overview'] = $inheritedMeta['overview'];
        }
        if (empty($item['poster_path']) && !empty($inheritedMeta['poster_path'])) {
            $item['poster_path'] = $inheritedMeta['poster_path'];
        }
        if (empty($item['backdrop_path']) && !empty($inheritedMeta['backdrop_path'])) {
            $item['backdrop_path'] = $inheritedMeta['backdrop_path'];
        }
    }

    $stmtSeries = $db->query("SELECT DISTINCT series_name FROM import_queue WHERE series_name IS NOT NULL AND series_name != '' UNION SELECT DISTINCT title FROM movies WHERE type = 'series'");
    $seriesList = array_values(array_filter(array_column($stmtSeries->fetchAll(), 'series_name')));

    echo json_encode([
        'success' => true,
        'item' => $item,
        'next_id' => $nextItem['id'] ?? null,
        'prev_id' => $prevItem['id'] ?? null,
        'existing_series' => $seriesList
    ]);
    exit;
}

if ($action === 'upload_poster') {
    if (!empty($_FILES['poster']) && $_FILES['poster']['error'] === UPLOAD_ERR_OK) {
        $fileInfo = pathinfo($_FILES['poster']['name']);
        $ext = strtolower($fileInfo['extension'] ?? '');
        if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
            http_response_code(400);
            echo json_encode(['error' => 'Invalid image format (jpg, png, webp only)']);
            exit;
        }
        $mime = @mime_content_type($_FILES['poster']['tmp_name']) ?: '';
        if (strpos($mime, 'image/') !== 0) {
            http_response_code(400);
            echo json_encode(['error' => 'Uploaded file is not a valid image']);
            exit;
        }
        if (!is_dir(__DIR__ . '/thumbnails')) @mkdir(__DIR__ . '/thumbnails', 0775, true);
        $destPath = 'thumbnails/poster_up_' . time() . '_' . rand(1000, 9999) . '.' . $ext;
        if (move_uploaded_file($_FILES['poster']['tmp_name'], __DIR__ . '/' . $destPath)) {
            @chmod(__DIR__ . '/' . $destPath, 0664);
            echo json_encode(['success' => true, 'poster_path' => $destPath]);
            exit;
        }
    }
    http_response_code(400);
    echo json_encode(['error' => 'Poster upload failed']);
    exit;
}

if ($action === 'update_queue_item') {
    $input = json_decode(file_get_contents('php://input'), true);
    $id = (int)($input['id'] ?? 0);
    if (!$id) {
        http_response_code(400);
        echo json_encode(['error' => 'Item ID required']);
        exit;
    }

    $posterPath = $input['poster_path'] ?? null;
    if (!empty($input['poster_base64'])) {
        $imgData = $input['poster_base64'];
        if (preg_match('/^data:image\/(\w+);base64,/', $imgData, $type)) {
            $imgData = substr($imgData, strpos($imgData, ',') + 1);
            $type = strtolower($type[1]);
            if (!in_array($type, ['jpg', 'jpeg', 'png', 'webp'])) {
                $type = 'jpg';
            }
            $decoded = base64_decode($imgData);
            if ($decoded !== false) {
                $destName = 'thumbnails/poster_custom_' . time() . '_' . rand(1000, 9999) . '.' . $type;
                file_put_contents(__DIR__ . '/' . $destName, $decoded);
                $posterPath = $destName;
            }
        }
    }

    $editSeries = trim($input['series_name'] ?? '');
    if ($editSeries) {
        $cleanEditSeries = trim(preg_replace('/\s+(?:\d+(?:st|nd|rd|th)?\s*season|season\s*\d+|s\d+|\d+v\d+|v\d+|adn|cf\-b)\b.*$/i', '', $editSeries));
        if ($cleanEditSeries && strlen($cleanEditSeries) >= 2) {
            $editSeries = $cleanEditSeries;
        }
        $stmtCanonE = $db->prepare("SELECT series_name FROM movies WHERE LOWER(TRIM(series_name)) = LOWER(?) LIMIT 1");
        $stmtCanonE->execute([$editSeries]);
        $canonNameE = $stmtCanonE->fetchColumn();
        if ($canonNameE) $editSeries = $canonNameE;
    } else {
        $editSeries = null;
    }

    $stmt = $db->prepare("
        UPDATE import_queue SET
            title = ?,
            type = ?,
            series_name = ?,
            season = ?,
            episode = ?,
            episode_title = ?,
            year = ?,
            runtime = ?,
            genres = ?,
            overview = ?,
            poster_path = ?,
            backdrop_path = ?,
            rating = ?,
            status = 'reviewing',
            updated_at = datetime('now')
        WHERE id = ?
    ");
    $stmt->execute([
        $input['title'] ?? 'Untitled',
        $input['type'] ?? 'movie',
        $editSeries,
        (int)($input['season'] ?? 1),
        isset($input['episode']) && $input['episode'] !== '' ? (int)$input['episode'] : null,
        $input['episode_title'] ?? null,
        isset($input['year']) && $input['year'] !== '' ? (int)$input['year'] : null,
        isset($input['runtime']) && $input['runtime'] !== '' ? (int)$input['runtime'] : null,
        $input['genres'] ?? null,
        $input['overview'] ?? null,
        $posterPath,
        $input['backdrop_path'] ?? null,
        (float)($input['rating'] ?? 7.5),
        $id
    ]);

    echo json_encode(['success' => true, 'poster_path' => $posterPath]);
    exit;
}

if ($action === 'approve_queue_item') {
    $input = json_decode(file_get_contents('php://input'), true);
    $id = (int)($input['id'] ?? 0);
    if (!$id) {
        http_response_code(400);
        echo json_encode(['error' => 'Item ID required']);
        exit;
    }

    $stmt = $db->prepare("SELECT * FROM import_queue WHERE id = ?");
    $stmt->execute([$id]);
    $item = $stmt->fetch();
    if (!$item) {
        http_response_code(404);
        echo json_encode(['error' => 'Queue item not found']);
        exit;
    }

    // 1. Process custom uploaded or snapped poster (base64)
    $posterPath = !empty($input['poster_path']) ? trim($input['poster_path']) : ($item['poster_path'] ?? null);
    if (!empty($input['poster_base64'])) {
        $b64 = $input['poster_base64'];
        if (preg_match('/^data:image\/(\w+);base64,(.+)$/', $b64, $mB64)) {
            $ext = strtolower($mB64[1]) === 'jpeg' ? 'jpg' : strtolower($mB64[1]);
            if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp'])) $ext = 'jpg';
            $rawImg = base64_decode($mB64[2]);
            if ($rawImg !== false) {
                $targetDir = '/var/www/html/mflix/thumbnails';
                if (!is_dir($targetDir)) @mkdir($targetDir, 0755, true);
                $posterFileName = 'poster_' . time() . '_' . rand(1000, 9999) . '.' . $ext;
                file_put_contents($targetDir . '/' . $posterFileName, $rawImg);
                $posterPath = 'thumbnails/' . $posterFileName;
            }
        }
    }

    // 2. User-provided values OVERRIDE queue item ("What human says is what must be on the library")
    $type = !empty($input['type']) ? trim($input['type']) : ($item['type'] ?? 'anime');
    $season = isset($input['season']) && $input['season'] !== '' ? (int)$input['season'] : $item['season'];
    $episode = isset($input['episode']) && $input['episode'] !== '' ? (int)$input['episode'] : $item['episode'];
    $seriesName = isset($input['series_name']) && trim($input['series_name']) !== '' ? trim($input['series_name']) : null;
    if ($seriesName) {
        // Strip trailing season/version/specs from seriesName
        $cleanSeries = trim(preg_replace('/\s+(?:\d+(?:st|nd|rd|th)?\s*season|season\s*\d+|s\d+|\d+v\d+|v\d+|adn|cf\-b)\b.*$/i', '', $seriesName));
        if ($cleanSeries && strlen($cleanSeries) >= 2) {
            $seriesName = $cleanSeries;
        }

        // Canonicalize against existing series in movies or approved queue (case-insensitive)
        $stmtCanon = $db->prepare("SELECT series_name FROM movies WHERE LOWER(TRIM(series_name)) = LOWER(?) LIMIT 1");
        $stmtCanon->execute([$seriesName]);
        $existingCanon = $stmtCanon->fetchColumn();
        if ($existingCanon) {
            $seriesName = $existingCanon;
        } else {
            $stmtCanonQ = $db->prepare("SELECT series_name FROM import_queue WHERE LOWER(TRIM(series_name)) = LOWER(?) AND status = 'approved' LIMIT 1");
            $stmtCanonQ->execute([$seriesName]);
            $existingCanonQ = $stmtCanonQ->fetchColumn();
            if ($existingCanonQ) {
                $seriesName = $existingCanonQ;
            }
        }
    }
    $overview = isset($input['overview']) && trim($input['overview']) !== '' ? trim($input['overview']) : ($item['overview'] ?? 'Verified MFlix media entry.');

    $userTitle = isset($input['title']) ? trim($input['title']) : '';
    if ($userTitle !== '') {
        $finalTitle = $userTitle;
        if ($seriesName && ($type === 'series' || $type === 'anime') && !empty($input['series_name'])) {
            $finalTitle = preg_replace('/^' . preg_quote($input['series_name'], '/') . '/i', $seriesName, $finalTitle);
        }
    } else {
        $finalTitle = $item['title'];
        if (($type === 'series' || $type === 'anime') && $seriesName) {
            $epStr = "";
            if ($season !== null && $episode !== null) {
                $epStr = " S" . sprintf("%02d", $season) . "E" . sprintf("%02d", $episode);
            } elseif ($episode !== null) {
                $epStr = " - Ep " . sprintf("%02d", $episode);
            }
            $finalTitle = $seriesName . $epStr;
        }
    }

    // 3. Fallback series metadata inheritance if poster or overview are missing
    if ($seriesName && (empty($posterPath) || empty($overview) || strpos($overview, 'Local high-definition') !== false)) {
        $seriesMeta = findSeriesMetadata($db, $seriesName);
        if ($seriesMeta) {
            if (empty($posterPath) && !empty($seriesMeta['poster_path'])) {
                $posterPath = $seriesMeta['poster_path'];
            }
            if ((empty($overview) || strpos($overview, 'Local high-definition') !== false) && !empty($seriesMeta['overview'])) {
                $overview = $seriesMeta['overview'];
            }
        }
    }

    // 4. Determine genres
    $genres = $input['genres'] ?? ($item['genres'] ?? ($type === 'series' ? 'TV Series' : ($type === 'anime' ? 'Anime' : 'Movie')));

    // 5. Update the import_queue record itself so the queue reflects the human-approved details!
    $stmtUpdateQ = $db->prepare("
        UPDATE import_queue 
        SET status = 'approved',
            title = ?,
            series_name = ?,
            type = ?,
            season = ?,
            episode = ?,
            overview = ?,
            poster_path = ?,
            genres = ?,
            updated_at = datetime('now')
        WHERE id = ?
    ");
    $stmtUpdateQ->execute([
        $finalTitle,
        $seriesName,
        $type,
        $season,
        $episode,
        $overview,
        $posterPath,
        $genres,
        $id
    ]);

    // 6. Insert OR Replace into movies
    $stmtInsert = $db->prepare("
        INSERT OR REPLACE INTO movies (
            title, year, rating, overview, poster_path, backdrop_path, genres, runtime, type, season, episode, series_name, episode_title, file_path, file_size
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");
    $stmtInsert->execute([
        $finalTitle,
        $item['year'],
        $input['rating'] ?? $item['rating'] ?? 7.5,
        $overview,
        $posterPath,
        $input['backdrop_path'] ?? $item['backdrop_path'] ?? $posterPath,
        $genres,
        $item['runtime'],
        $type,
        $season,
        $episode,
        $seriesName,
        $input['episode_title'] ?? $item['episode_title'] ?? null,
        $item['file_path'],
        $item['file_size']
    ]);

    // 7. Series Metadata Propagation:
    // If this series now has a valid poster or overview, propagate to other episodes in the same series that lack them
    if ($seriesName && (!empty($posterPath) || (!empty($overview) && strpos($overview, 'Local high-definition') === false))) {
        if (!empty($posterPath)) {
            $stmtPropM = $db->prepare("UPDATE movies SET poster_path = ? WHERE series_name = ? AND (poster_path IS NULL OR poster_path = '')");
            $stmtPropM->execute([$posterPath, $seriesName]);
            $stmtPropQ = $db->prepare("UPDATE import_queue SET poster_path = ? WHERE series_name = ? AND (poster_path IS NULL OR poster_path = '')");
            $stmtPropQ->execute([$posterPath, $seriesName]);
        }
        if (!empty($overview) && strpos($overview, 'Local high-definition') === false) {
            $stmtPropMO = $db->prepare("UPDATE movies SET overview = ? WHERE series_name = ? AND (overview IS NULL OR overview = '' OR overview LIKE 'Local high-definition%')");
            $stmtPropMO->execute([$overview, $seriesName]);
            $stmtPropQO = $db->prepare("UPDATE import_queue SET overview = ? WHERE series_name = ? AND (overview IS NULL OR overview = '' OR overview LIKE 'Local high-definition%')");
            $stmtPropQO->execute([$overview, $seriesName]);
        }
    }

    $stmtNext = $db->prepare("SELECT id FROM import_queue WHERE status IN ('pending', 'reviewing') AND id != ? ORDER BY id ASC LIMIT 1");
    $stmtNext->execute([$id]);
    $nextItem = $stmtNext->fetch();

    echo json_encode([
        'success' => true,
        'published_title' => $finalTitle,
        'next_id' => $nextItem['id'] ?? null
    ]);
    exit;
}

if ($action === 'approve_all_queue') {
    $stmt = $db->query("SELECT * FROM import_queue WHERE status IN ('pending', 'reviewing')");
    $items = $stmt->fetchAll();
    $approvedCount = 0;

    $stmtInsert = $db->prepare("
        INSERT OR REPLACE INTO movies (
            title, year, rating, overview, poster_path, backdrop_path, genres, runtime, type, season, episode, series_name, episode_title, file_path, file_size
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
    ");
    $stmtUpdate = $db->prepare("UPDATE import_queue SET status = 'approved', updated_at = datetime('now') WHERE id = ?");

    foreach ($items as $item) {
        $finalTitle = $item['title'];
        $seriesName = null;
        if ($item['type'] === 'series' || $item['type'] === 'anime') {
            $cleanSeries = trim(preg_replace('/\s*[\-\_]\s*(?:Ep|Episode|S\d+\s*E\d+).*/i', '', $item['title']));
            $seriesName = !empty($item['series_name']) ? $item['series_name'] : (!empty($cleanSeries) ? $cleanSeries : $item['title']);
            $epStr = "";
            if ($item['season'] !== null && $item['episode'] !== null) {
                $epStr = " S" . sprintf("%02d", $item['season']) . "E" . sprintf("%02d", $item['episode']);
            } elseif ($item['episode'] !== null) {
                $epStr = " - Ep " . sprintf("%02d", $item['episode']);
            }
            if (!empty($item['episode_title'])) {
                $epStr .= " - " . $item['episode_title'];
            }
            if (strpos($item['title'], 'Ep ') === false && strpos($item['title'], 'S0') === false) {
                $finalTitle = $seriesName . $epStr;
            }
        }

        $stmtInsert->execute([
            $finalTitle,
            $item['year'],
            $item['rating'] ?? 7.5,
            $item['overview'] ?? "Verified MFlix media entry.",
            $item['poster_path'],
            $item['backdrop_path'],
            $item['genres'] ?? ($item['type'] === 'series' ? 'TV Series' : ($item['type'] === 'anime' ? 'Anime' : 'Movie')),
            $item['runtime'],
            $item['type'],
            $item['season'],
            $item['episode'],
            $seriesName,
            $item['episode_title'] ?? null,
            $item['file_path'],
            $item['file_size']
        ]);
        $stmtUpdate->execute([$item['id']]);
        $approvedCount++;
    }


    echo json_encode(['success' => true, 'approved_count' => $approvedCount]);
    exit;
}

if ($action === 'send_to_queue' || $action === 'return_to_queue') {
    $input = json_decode(file_get_contents('php://input'), true) ?: $_POST;
    $movieId = (int)($input['id'] ?? $_GET['id'] ?? 0);
    $allEpisodes = !empty($input['all_episodes']);

    if (!$movieId) {
        http_response_code(400);
        echo json_encode(['error' => 'Movie ID required']);
        exit;
    }

    $stmt = $db->prepare("SELECT * FROM movies WHERE id = ?");
    $stmt->execute([$movieId]);
    $movie = $stmt->fetch();
    if (!$movie) {
        http_response_code(404);
        echo json_encode(['error' => 'Media not found in catalog']);
        exit;
    }

    $moviesToMove = [$movie];
    if ($allEpisodes && !empty($movie['series_name'])) {
        $stmtSeries = $db->prepare("SELECT * FROM movies WHERE LOWER(series_name) = LOWER(?) AND id != ?");
        $stmtSeries->execute([$movie['series_name'], $movieId]);
        $otherEps = $stmtSeries->fetchAll();
        $moviesToMove = array_merge($moviesToMove, $otherEps);
    }

    $queueIds = [];
    $stmtDeleteOldQ = $db->prepare("DELETE FROM import_queue WHERE file_path = ?");
    $stmtInsertQueue = $db->prepare("
        INSERT INTO import_queue (
            filename, file_path, title, year, rating, overview, poster_path, backdrop_path, genres, runtime, type, season, episode, series_name, episode_title, file_size, status, created_at, updated_at
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'reviewing', datetime('now'), datetime('now'))
    ");
    $stmtDeleteMovie = $db->prepare("DELETE FROM movies WHERE id = ?");
    $stmtDeleteProgress = $db->prepare("DELETE FROM watch_progress WHERE movie_id = ?");

    foreach ($moviesToMove as $m) {
        $filename = basename($m['file_path'] ?: $m['title']);
        $stmtDeleteOldQ->execute([$m['file_path']]);
        $stmtInsertQueue->execute([
            $filename,
            $m['file_path'],
            $m['title'],
            $m['year'],
            $m['rating'],
            $m['overview'],
            $m['poster_path'],
            $m['backdrop_path'],
            $m['genres'],
            $m['runtime'],
            $m['type'],
            $m['season'],
            $m['episode'],
            $m['series_name'],
            $m['episode_title'],
            $m['file_size']
        ]);
        $queueIds[] = (int)$db->lastInsertId();
        $stmtDeleteMovie->execute([$m['id']]);
        $stmtDeleteProgress->execute([$m['id']]);
    }

    $count = count($moviesToMove);
    $logMsg = "[Catalog -> Queue] Sent {$count} media item(s) ('{$movie['title']}') back to Review Queue.";
    $stmtLog = $db->prepare("INSERT INTO activity_logs (level, message) VALUES ('info', ?)");
    $stmtLog->execute([$logMsg]);

    echo json_encode([
        'success' => true,
        'moved_count' => $count,
        'first_queue_id' => $queueIds[0] ?? null
    ]);
    exit;
}

if ($action === 'delete_queue_item') {
    $id = (int)($_POST['id'] ?? $_GET['id'] ?? 0);
    if (!$id) {
        $input = json_decode(file_get_contents('php://input'), true);
        $id = (int)($input['id'] ?? 0);
    }
    if ($id) {
        $stmt = $db->prepare("DELETE FROM import_queue WHERE id = ?");
        $stmt->execute([$id]);
    }
    echo json_encode(['success' => true]);
    exit;
}

if ($action === 'search_metadata') {
    $query = trim($_GET['q'] ?? '');
    if (!$query) {
        echo json_encode(['results' => []]);
        exit;
    }
    
    $results = [];
    try {
        $url = 'https://api.tvmaze.com/search/shows?q=' . urlencode($query);
        $ctx = stream_context_create(['http' => ['timeout' => 4, 'header' => "User-Agent: MFlix/2.0\r\n"]]);
        $res = @file_get_contents($url, false, $ctx);
        if ($res) {
            $data = json_decode($res, true);
            foreach ($data as $entry) {
                $show = $entry['show'] ?? null;
                if ($show) {
                    $results[] = [
                        'title' => $show['name'] ?? '',
                        'year' => !empty($show['premiered']) ? (int)substr($show['premiered'], 0, 4) : null,
                        'type' => ($show['type'] ?? '') === 'Scripted' ? 'series' : 'movie',
                        'genres' => !empty($show['genres']) ? implode(', ', $show['genres']) : 'Drama',
                        'runtime' => $show['runtime'] ?? $show['averageRuntime'] ?? 45,
                        'rating' => $show['rating']['average'] ?? 7.5,
                        'overview' => strip_tags($show['summary'] ?? ''),
                        'poster_path' => $show['image']['medium'] ?? $show['image']['original'] ?? null,
                        'backdrop_path' => $show['image']['original'] ?? null,
                        'tvmaze_id' => $show['id'] ?? null
                    ];
                }
            }
        }
    } catch(Exception $e) {}

    echo json_encode(['results' => $results]);
    exit;
}

if ($action === 'get_series_episodes' || $action === 'get_episodes') {
    $seriesName = trim($_GET['series_name'] ?? '');
    $movieId = (int)($_GET['movie_id'] ?? 0);
    $device_id = $_GET['device_id'] ?? 'default';
    
    if (!$seriesName && $movieId) {
        $stmtM = $db->prepare("SELECT series_name, title FROM movies WHERE id = ?");
        $stmtM->execute([$movieId]);
        $row = $stmtM->fetch();
        if ($row) {
            $seriesName = $row['series_name'] ?: $row['title'];
        }
    }

    if (!$seriesName) {
        echo json_encode(['success' => false, 'episodes' => [], 'seasons' => []]);
        exit;
    }

    $cleanSeries = trim(preg_replace('/(NKIRI|S\d+E\d+|Season \d+|\(.*\))/i', '', $seriesName));

    // Prefer exact folder-first series_name match so unrelated series never mix
    $stmtExact = $db->prepare("
        SELECT m.id, m.title, m.year, m.rating, m.overview, m.poster_path, m.backdrop_path, m.runtime, m.type, m.season, m.episode, m.series_name, m.episode_title, m.file_path, m.file_size, m.added_at,
               COALESCE(p.position, p_def.position, 0) as position,
               COALESCE(p.duration, p_def.duration, 0) as duration
        FROM movies m
        LEFT JOIN watch_progress p ON m.id = p.movie_id AND p.device_id = ?
        LEFT JOIN watch_progress p_def ON m.id = p_def.movie_id AND p_def.device_id = 'default'
        WHERE LOWER(TRIM(COALESCE(m.series_name, ''))) = LOWER(TRIM(?))
        ORDER BY COALESCE(m.season, 1) ASC, COALESCE(m.episode, 0) ASC, m.id ASC
    ");
    $stmtExact->execute([$device_id, $seriesName]);
    $rawEpisodes = $stmtExact->fetchAll();

    if (empty($rawEpisodes)) {
        $stmt = $db->prepare("
            SELECT m.id, m.title, m.year, m.rating, m.overview, m.poster_path, m.backdrop_path, m.runtime, m.type, m.season, m.episode, m.series_name, m.episode_title, m.file_path, m.file_size, m.added_at,
                   COALESCE(p.position, p_def.position, 0) as position,
                   COALESCE(p.duration, p_def.duration, 0) as duration
            FROM movies m
            LEFT JOIN watch_progress p ON m.id = p.movie_id AND p.device_id = ?
            LEFT JOIN watch_progress p_def ON m.id = p_def.movie_id AND p_def.device_id = 'default'
            WHERE (m.type IN ('series', 'anime') AND m.title LIKE ?)
               OR (m.series_name IS NOT NULL AND m.series_name LIKE ?)
            ORDER BY COALESCE(m.season, 1) ASC, COALESCE(m.episode, 0) ASC, m.id ASC
        ");
        $stmt->execute([
            $device_id,
            '%' . $cleanSeries . '%',
            '%' . $cleanSeries . '%',
        ]);
        $rawEpisodes = $stmt->fetchAll();
    }

    // Filter playable files, normalize thumb.php paths, and group by Season
    $episodes = [];
    $seasons = [];
    foreach ($rawEpisodes as $ep) {
        if (!empty($ep['file_path']) && !file_exists($ep['file_path'])) {
            continue;
        }
        $pos = (float)($ep['position'] ?? 0);
        $dur = (float)($ep['duration'] ?? 0);
        $isWatched = ($dur > 0 && ($pos >= ($dur * 0.9) || $pos >= ($dur - 60)));
        $ep['watch_state'] = $isWatched ? 'watched' : ($pos > 30 ? 'in_progress' : 'unwatched');
        $ep['progress_pct'] = ($dur > 0) ? min(100, round(($pos / $dur) * 100)) : 0;

        if (empty($ep['poster_path']) || strpos($ep['poster_path'], 'http') !== 0) {
            $rawPoster = (string)($ep['poster_path'] ?? '');
            if ($rawPoster !== '' && is_file($rawPoster)) {
                $v = (int)@filemtime($rawPoster);
            } else {
                $p = __DIR__ . '/thumbnails/' . $ep['id'] . '_poster.jpg';
                $v = file_exists($p) ? (int)@filemtime($p) : 1;
            }
            $ep['poster_path'] = 'thumb.php?id=' . $ep['id'] . '&type=poster&v=' . $v;
        }
        if (empty($ep['backdrop_path']) || strpos($ep['backdrop_path'], 'http') !== 0) {
            $rawBack = (string)($ep['backdrop_path'] ?? '');
            if ($rawBack !== '' && is_file($rawBack)) {
                $v = (int)@filemtime($rawBack);
            } else {
                $b = __DIR__ . '/thumbnails/' . $ep['id'] . '_backdrop.jpg';
                $v = file_exists($b) ? (int)@filemtime($b) : 1;
            }
            $ep['backdrop_path'] = 'thumb.php?id=' . $ep['id'] . '&type=backdrop&v=' . $v;
        }

        $episodes[] = $ep;
        $s = $ep['season'] ? (int)$ep['season'] : 1;
        if (!isset($seasons[$s])) {
            $seasons[$s] = [];
        }
        $seasons[$s][] = $ep;
    }

    echo json_encode([
        'success' => true,
        'series_name' => $seriesName,
        'clean_series' => $cleanSeries,
        'episodes' => $episodes,
        'seasons' => $seasons,
        'total_episodes' => count($episodes)
    ]);
    exit;
}

if ($action === 'get_series_overview' || $action === 'get_series_metadata') {
    $seriesName = trim($_GET['series_name'] ?? '');
    $meta = findSeriesMetadata($db, $seriesName);
    echo json_encode([
        'success' => (bool)$meta,
        'overview' => $meta['overview'] ?? null,
        'poster_path' => $meta['poster_path'] ?? null,
        'backdrop_path' => $meta['backdrop_path'] ?? null
    ]);
    exit;
}

if ($action === 'get_existing_series' || $action === 'existing_series') {
    // 1. Fetch from movies table
    $stmtM = $db->query("
        SELECT 
            series_name,
            type,
            MAX(COALESCE(episode, 0)) as max_episode,
            COUNT(*) as total_episodes,
            poster_path,
            backdrop_path,
            overview,
            genres,
            year
        FROM movies 
        WHERE series_name IS NOT NULL AND series_name != ''
        GROUP BY series_name
    ");
    $moviesSeries = $stmtM->fetchAll();

    // 2. Fetch from import_queue table for any series staged but not yet in movies
    $stmtQ = $db->query("
        SELECT 
            series_name,
            type,
            MAX(COALESCE(episode, 0)) as max_episode,
            COUNT(*) as total_episodes,
            poster_path,
            backdrop_path,
            overview,
            genres,
            year
        FROM import_queue 
        WHERE series_name IS NOT NULL AND series_name != ''
        GROUP BY series_name
    ");
    $queueSeries = $stmtQ->fetchAll();

    $merged = [];
    $rawSeries = array_merge($moviesSeries, $queueSeries);
    foreach ($rawSeries as $s) {
        $name = trim($s['series_name'] ?? '');
        if (!$name || strlen($name) < 2) continue;
        if (preg_match('/(?:720p|1080p|360p|480p|x264|x265|SubsPlease|Erai\-raws|AnimePahe|\.mkv|\.mp4|\.avi)\b/i', $name)) {
            continue;
        }
        $cleanName = trim(preg_replace('/\s+(?:\d+(?:st|nd|rd|th)?\s*season|season\s*\d+|s\d+|\d+v\d+|v\d+|adn|cf\-b)\b.*$/i', '', $name));
        $key = strtolower($cleanName ?: $name);
        $s['series_name'] = $cleanName ?: $name;

        if (!isset($merged[$key])) {
            $merged[$key] = $s;
        } else {
            // Keep the better-cased series name (e.g. "One Piece" over "one piece")
            if (preg_match('/[A-Z]/', $cleanName) && !preg_match('/[A-Z]/', $merged[$key]['series_name'])) {
                $merged[$key]['series_name'] = $cleanName;
            }
            $merged[$key]['total_episodes'] += (int)$s['total_episodes'];
            $merged[$key]['max_episode'] = max((int)$merged[$key]['max_episode'], (int)$s['max_episode']);
            if ((empty($merged[$key]['overview']) || strpos($merged[$key]['overview'], 'Local high-definition') !== false) && !empty($s['overview']) && strpos($s['overview'], 'Local high-definition') === false) {
                $merged[$key]['overview'] = $s['overview'];
            }
            if (empty($merged[$key]['poster_path']) && !empty($s['poster_path'])) {
                $merged[$key]['poster_path'] = $s['poster_path'];
            }
            if (empty($merged[$key]['backdrop_path']) && !empty($s['backdrop_path'])) {
                $merged[$key]['backdrop_path'] = $s['backdrop_path'];
            }
        }
    }

    $finalSeries = array_values($merged);
    usort($finalSeries, function($a, $b) {
        return strcasecmp($a['series_name'], $b['series_name']);
    });

    echo json_encode([
        'success' => true,
        'series' => $finalSeries
    ]);
    exit;
}

if ($action === 'crawl_second_ssd') {
    $cmd = '/usr/bin/python3 ' . escapeshellarg(__DIR__ . '/ssd_crawler.py') . ' --once 2>/dev/null';
    $out = trim((string)@shell_exec($cmd));
    $decoded = @json_decode($out, true);
    if (is_array($decoded)) {
        echo json_encode($decoded);
    } else {
        echo json_encode([
            'ok' => false,
            'mounted' => isSecondSsdMounted(),
            'error' => 'Guard returned unexpected output'
        ]);
    }
    exit;
}

// ── MFLIX GATE AGENT MAILBOX BRIDGE (flixScout & flixCover via MCR Core :8787) ──
function mflixCallMcrCore(string $method, string $path, ?array $payload = null, int $timeout = 45): array {
    $url = 'http://127.0.0.1:8787' . $path;
    $opts = [
        'http' => [
            'method' => $method,
            'timeout' => $timeout,
            'ignore_errors' => true,
            'header' => "Accept: application/json\r\n",
        ],
    ];
    if ($payload !== null) {
        $opts['http']['header'] .= "Content-Type: application/json\r\n";
        $opts['http']['content'] = json_encode($payload);
    }
    $ctx = stream_context_create($opts);
    $raw = @file_get_contents($url, false, $ctx);
    if ($raw === false) {
        return ['ok' => false, 'error' => 'MCR Core daemon (127.0.0.1:8787) is unreachable.'];
    }
    $decoded = @json_decode($raw, true);
    return is_array($decoded) ? $decoded : ['ok' => false, 'error' => 'Invalid JSON from MCR Core'];
}

if ($action === 'mflix_mailbox') {
    echo json_encode(mflixCallMcrCore('GET', '/api/mflix/ops', null, 15));
    exit;
}

if ($action === 'mflix_run_agent') {
    $body = json_decode(file_get_contents('php://input'), true) ?: $_POST;
    $agentId = strtolower(trim((string)($body['agent_id'] ?? $_GET['agent_id'] ?? 'flixscout')));
    if (!in_array($agentId, ['flixscout', 'flixcover'], true)) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'error' => 'Only flixscout and flixcover can run from MFlix Gate']);
        exit;
    }
    echo json_encode(mflixCallMcrCore('POST', '/api/agents/run', ['agent_id' => $agentId, 'ignore_cap' => true], 90));
    exit;
}

if ($action === 'mflix_sources_save') {
    $body = json_decode(file_get_contents('php://input'), true) ?: $_POST;
    echo json_encode(mflixCallMcrCore('POST', '/api/mflix/sources', $body, 15));
    exit;
}

if ($action === 'mflix_scout_approve') {
    $body = json_decode(file_get_contents('php://input'), true) ?: $_POST;
    echo json_encode(mflixCallMcrCore('POST', '/api/mflix/scout/approve', $body, 120));
    exit;
}

if ($action === 'mflix_scout_reject') {
    $body = json_decode(file_get_contents('php://input'), true) ?: $_POST;
    echo json_encode(mflixCallMcrCore('POST', '/api/mflix/scout/reject', $body, 15));
    exit;
}

if ($action === 'mflix_cover_approve') {
    $body = json_decode(file_get_contents('php://input'), true) ?: $_POST;
    echo json_encode(mflixCallMcrCore('POST', '/api/mflix/cover/approve', $body, 25));
    exit;
}

if ($action === 'mflix_cover_approve_all') {
    $body = json_decode(file_get_contents('php://input'), true) ?: $_POST;
    echo json_encode(mflixCallMcrCore('POST', '/api/mflix/cover/approve_all', $body, 60));
    exit;
}

if ($action === 'mflix_cover_redo') {
    $body = json_decode(file_get_contents('php://input'), true) ?: $_POST;
    echo json_encode(mflixCallMcrCore('POST', '/api/mflix/cover/redo', $body, 30));
    exit;
}

if ($action === 'mflix_cover_reject') {
    $body = json_decode(file_get_contents('php://input'), true) ?: $_POST;
    echo json_encode(mflixCallMcrCore('POST', '/api/mflix/cover/reject', $body, 15));
    exit;
}

echo json_encode(['error' => 'Invalid action']);
?>
