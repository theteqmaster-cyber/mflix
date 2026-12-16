<?php
require_once('/var/www/html/ci_guard.php');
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

    // 3. Extract Season & Episode e.g. S03E01 or - 03 or Ep 03 or Episode 03
    if (preg_match('/S(\d+)\s*E(\d+)/i', $normalized, $mSeEp)) {
        $season = (int)$mSeEp[1];
        $episode = (int)$mSeEp[2];
        $normalized = preg_replace('/S\d+\s*E\d+/i', '', $normalized);
    } elseif (preg_match('/(?:(?:\s*[\-\_]\s*|\b)(?:ep|episode)\s*|\s*[\-\_]\s*)(\d{1,4})\b/i', $normalized, $mEp)) {
        $episode = (int)$mEp[1];
        $season = 1;
        $normalized = preg_replace('/(?:(?:\s*[\-\_]\s*|\b)(?:ep|episode)\s*|\s*[\-\_]\s*)\d{1,4}\b/i', '', $normalized);
    }

    // 4. Strip site watermarks, audio/video specs & release tags
    $watermarks = [
        'THENKIRI', 'DOWNLOADED', 'FROM', 'COM', 'NET', 'ORG', 'kissTVSeries', 'YTS', 'RARBG', '1337x', 'sf26',
        'SubsPlease', 'Erai-raws', 'AnimePahe', 'Judas', 'ASW', 'HorribleSubs', 'Golumpa',
        '1080p', '720p', '480p', '360p', '2160p', '4k', 'x264', 'x265', 'hevc', 'h264', 'h265', 'avc',
        'web-dl', 'webrip', 'hdrip', 'bluray', 'brrip', 'dvdrip', 'aac', 'ac3', '5.1', '7.1', '2.0',
        '720P HD', '1080P HD', '30fps', '60fps', 'uhd', 'hd', 'sd',
        'dv', 'hdr', 'hdr10', 'hdr10plus', '10bit', '8bit', 'hindi', 'english', 'ddp', 'ddp5.1', 'ddp7.1',
        'vialle', 'silence', '4khdhub', 'dual', 'multi', 'sub', 'dub'
    ];
    $pattern = '/\b(' . implode('|', array_map('preg_quote', $watermarks)) . ')\b/i';
    $normalized = preg_replace($pattern, '', $normalized);

    // 5. If episode still not extracted, check standalone numeric token (e.g. 01, 82)
    if ($episode === null && preg_match('/\b(\d{1,4})\b/', $normalized, $mNum)) {
        $candidate = (int)$mNum[1];
        if ($candidate < 1900 || $candidate > 2099) {
            $episode = $candidate;
            $season = 1;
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
    $limit = max(1, min(100, (int)($_GET['limit'] ?? 24)));
    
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
        $hasFile = (!empty($m['file_path']) && file_exists($m['file_path']));
        if (!$hasFile) {
            $db->prepare("UPDATE movies SET is_available = 0 WHERE id = ?")->execute([$m['id']]);
            continue; // Do not display deleted media in active library
        }
        $m['is_available'] = 1;
        
        $pos = (float)($m['position'] ?? 0);
        $dur = (float)($m['duration'] ?? 0);
        
        $isWatched = ($dur > 0 && ($pos >= ($dur * 0.9) || $pos >= ($dur - 60)));
        $inProgress = ($pos > 30 && !$isWatched);
        
        $m['watch_state'] = $isWatched ? 'watched' : ($inProgress ? 'in_progress' : 'unwatched');
        $m['progress_pct'] = ($dur > 0) ? min(100, round(($pos / $dur) * 100)) : 0;
        
        // Dynamically set poster and backdrop via thumb.php with cache-busting timestamp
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

    $total = count($finalList);
    $totalPages = max(1, ceil($total / $limit));
    $offset = ($page - 1) * $limit;
    $pagedMovies = array_slice($finalList, $offset, $limit);

    echo json_encode([
        'movies' => $pagedMovies,
        'total' => $total,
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

    $seriesName = $current['series_name'] ?? '';
    if (empty($seriesName)) {
        $seriesName = preg_replace('/\s*[\-\_]\s*(?:Ep|Episode|S\d+\s*E\d+).*/i', '', $current['title']);
        $seriesName = preg_replace('/\s*S\d+\s*E\d+.*/i', '', $seriesName);
    }
    $cleanSeries = trim(preg_replace('/(NKIRI|S\d+E\d+|Season \d+|\(.*\))/i', '', $seriesName));
    if (!$cleanSeries || strlen($cleanSeries) < 2) {
        $cleanSeries = $seriesName;
    }

    $stmtAll = $db->prepare("
        SELECT m.*,
               COALESCE(p.position, p_def.position, 0) as position,
               COALESCE(p.duration, p_def.duration, 0) as duration
        FROM movies m
        LEFT JOIN watch_progress p ON m.id = p.movie_id AND p.device_id = ?
        LEFT JOIN watch_progress p_def ON m.id = p_def.movie_id AND p_def.device_id = 'default'
        WHERE (? != '' AND m.series_name = ?)
           OR (? != '' AND (m.type IN ('series', 'anime') AND m.series_name IS NOT NULL AND m.series_name LIKE ?))
           OR (? != '' AND (m.type IN ('series', 'anime') AND m.title LIKE ?))
        ORDER BY COALESCE(m.season, 1) ASC, COALESCE(m.episode, 0) ASC, m.id ASC
    ");
    $stmtAll->execute([
        $device_id,
        $seriesName, $seriesName,
        $cleanSeries, '%' . $cleanSeries . '%',
        $cleanSeries, '%' . $cleanSeries . '%'
    ]);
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

    // 1. Reconcile movies table against physical storage
    $stmtMovies = $db->query("SELECT id, title, series_name, season, episode, episode_title, file_path, file_size, poster_path, backdrop_path, type FROM movies");
    $archiveStmt = $db->prepare("
        INSERT INTO deleted_files (original_id, title, series_name, season, episode, episode_title, file_path, file_size, poster_path, backdrop_path, type, reason)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Missing physical file on drive (Health Check)')
    ");
    $delMovieStmt = $db->prepare("DELETE FROM movies WHERE id = ?");
    $delProgressStmt = $db->prepare("DELETE FROM watch_progress WHERE movie_id = ?");

    foreach ($stmtMovies->fetchAll() as $m) {
        $totalChecked++;
        if (empty($m['file_path']) || !file_exists($m['file_path'])) {
            $archiveStmt->execute([
                $m['id'], $m['title'], $m['series_name'] ?? null, $m['season'] ?? null,
                $m['episode'] ?? null, $m['episode_title'] ?? null, $m['file_path'],
                $m['file_size'] ?? 0, $m['poster_path'] ?? null, $m['backdrop_path'] ?? null,
                $m['type'] ?? 'movie'
            ]);
            $delMovieStmt->execute([$m['id']]);
            $delProgressStmt->execute([$m['id']]);
            $removedCount++;
            $missingFiles[] = [
                'id' => $m['id'],
                'title' => $m['title'],
                'file_path' => $m['file_path']
            ];
        } else {
            $healthyCount++;
        }
    }

    // 2. Reconcile import_queue against physical storage
    $stmtQueue = $db->query("SELECT id, file_path FROM import_queue");
    $delQueueStmt = $db->prepare("DELETE FROM import_queue WHERE id = ?");
    foreach ($stmtQueue->fetchAll() as $q) {
        if (!empty($q['file_path']) && !file_exists($q['file_path'])) {
            $delQueueStmt->execute([$q['id']]);
        }
    }

    $durationMs = round((microtime(true) - $startTime) * 1000, 2);

    $logMsg = "[Health Check] Checked {$totalChecked} indexed media files: {$healthyCount} healthy on drive, {$removedCount} missing archived.";
    $logStmt = $db->prepare("INSERT INTO activity_logs (level, message) VALUES (?, ?)");
    $logStmt->execute([($removedCount > 0 ? 'warning' : 'info'), $logMsg]);

    $totalActive = (int)$db->query("SELECT count(*) FROM movies")->fetchColumn();
    $totalQueue = (int)$db->query("SELECT count(*) FROM import_queue WHERE status = 'pending'")->fetchColumn();
    $totalDeleted = (int)$db->query("SELECT count(*) FROM deleted_files")->fetchColumn();

    return [
        'success' => true,
        'healthy' => ($removedCount === 0),
        'total_checked' => $totalChecked,
        'healthy_count' => $healthyCount,
        'missing_count' => $removedCount,
        'missing_files' => $missingFiles,
        'duration_ms' => $durationMs,
        'total_active' => $totalActive,
        'total_queue' => $totalQueue,
        'total_deleted' => $totalDeleted,
        'message' => $logMsg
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
    if ($item && file_exists($item['file_path'])) {
        $stmtQ = $db->prepare("
            INSERT OR REPLACE INTO import_queue (file_path, filename, file_size, title, type, series_name, season, episode, poster_path, backdrop_path, status)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending')
        ");
        $stmtQ->execute([
            $item['file_path'], basename($item['file_path']), $item['file_size'], $item['title'],
            $item['type'], $item['series_name'], $item['season'], $item['episode'],
            $item['poster_path'], $item['backdrop_path']
        ]);
        $delStmt = $db->prepare("DELETE FROM deleted_files WHERE id = ?");
        $delStmt->execute([$id]);
        echo json_encode(['success' => true, 'restored' => true, 'message' => 'Physical file detected! Restored to Import Staging Queue.']);
    } else {
        echo json_encode(['success' => false, 'restored' => false, 'message' => 'Physical file is still missing on disk.']);
    }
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
        $stmtSetting = $db->query("SELECT value FROM settings WHERE key = 'movies_dir'");
        $row = $stmtSetting->fetch();
        $baseDir = ($row && !empty($row['value']) && is_dir($row['value'])) ? $row['value'] : '/home/mphatic/Videos';
    }

    if (is_dir($baseDir)) {
        $stmt = $db->prepare("INSERT OR REPLACE INTO settings (key, value) VALUES ('movies_dir', ?)");
        $stmt->execute([$baseDir]);
    }

    $files = $input['files'] ?? [];
    if (is_string($files)) {
        $files = json_decode($files, true) ?: [];
    }

    if (!is_array($files) || empty($files)) {
        http_response_code(400);
        echo json_encode(['error' => 'No files provided for indexing.']);
        exit;
    }

    $allowedExts = ['mp4', 'mkv', 'webm', 'avi', 'mov', 'ts'];
    $added = [];
    $staged = [];
    $alreadyInLibrary = [];
    $alreadyInQueue = [];
    $notFound = [];

    $stmtCheckMovie = $db->prepare("SELECT id, title FROM movies WHERE file_path = ?");
    $stmtCheckQueue = $db->prepare("SELECT id, title, status FROM import_queue WHERE file_path = ?");
    $stmtInsertQueue = $db->prepare("
        INSERT OR REPLACE INTO import_queue (
            filename, file_path, title, year, rating, overview, poster_path, backdrop_path, genres, runtime, type, season, episode, series_name, file_size, status
        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending')
    ");

    foreach ($files as $f) {
        $filename = is_array($f) ? ($f['name'] ?? '') : (string)$f;
        $relativePath = is_array($f) ? ($f['relative_path'] ?? '') : '';
        $fileSize = is_array($f) ? (int)($f['size'] ?? 0) : 0;

        if (empty($filename)) continue;

        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        if (!in_array($ext, $allowedExts)) {
            continue;
        }

        // 1. Check relative path if provided
        $physicalPath = null;
        if (!empty($relativePath)) {
            $candidate = rtrim($baseDir, '/') . '/' . ltrim($relativePath, '/');
            if (file_exists($candidate) && is_file($candidate)) {
                $physicalPath = realpath($candidate);
            }
        }

        // 2. Check direct path under base directory
        if (!$physicalPath) {
            $candidate = rtrim($baseDir, '/') . '/' . $filename;
            if (file_exists($candidate) && is_file($candidate)) {
                $physicalPath = realpath($candidate);
            }
        }

        // 3. Fast targeted find within base directory
        if (!$physicalPath) {
            $escDir = escapeshellarg($baseDir);
            $escName = escapeshellarg($filename);
            $found = trim(shell_exec("find {$escDir} -name {$escName} -print -quit 2>/dev/null"));
            if (!empty($found) && file_exists($found) && is_file($found)) {
                $physicalPath = realpath($found);
            }
        }

        // 3b. Search common gateway paths (~/Downloads, ~/Videos, /media, /mnt)
        if (!$physicalPath) {
            $commonDirs = ['/home/mphatic/Downloads', '/home/mphatic/Videos', '/home/mphatic', '/media', '/mnt'];
            foreach ($commonDirs as $cDir) {
                if (!is_dir($cDir)) continue;
                $directCand = rtrim($cDir, '/') . '/' . $filename;
                if (file_exists($directCand) && is_file($directCand)) {
                    $physicalPath = realpath($directCand);
                    break;
                }
                if (!empty($relativePath)) {
                    $relCand = rtrim($cDir, '/') . '/' . ltrim($relativePath, '/');
                    if (file_exists($relCand) && is_file($relCand)) {
                        $physicalPath = realpath($relCand);
                        break;
                    }
                }
            }
        }

        // 3c. Fast search under /home/mphatic
        if (!$physicalPath) {
            $escHome = escapeshellarg('/home/mphatic');
            $escName = escapeshellarg($filename);
            $foundHome = trim(shell_exec("find {$escHome} -maxdepth 4 -name {$escName} -print -quit 2>/dev/null"));
            if (!empty($foundHome) && file_exists($foundHome) && is_file($foundHome)) {
                $physicalPath = realpath($foundHome);
            }
        }

        // 4. File existence verification
        if (!$physicalPath || !file_exists($physicalPath)) {
            $notFound[] = [
                'filename' => $filename,
                'error' => "File not found physically on disk under {$baseDir} or Downloads"
            ];
            continue;
        }

        // 5. Check if already approved and present in movies library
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

        // 6. Check if already waiting in import staging queue
        $stmtCheckQueue->execute([$physicalPath]);
        $existingQueue = $stmtCheckQueue->fetch();
        if ($existingQueue && in_array($existingQueue['status'], ['pending', 'reviewing'])) {
            $alreadyInQueue[] = [
                'id' => $existingQueue['id'],
                'title' => $existingQueue['title'],
                'status' => $existingQueue['status'],
                'file_path' => $physicalPath
            ];
            continue;
        }

        // 7. Clean Title Parsing for Queue
        $parsed = cleanVideoTitle($filename);
        $cleanTitle = $parsed['clean_title'];
        $parsedYear = $parsed['year'];
        $mediaType = $parsed['type'];
        $season = $parsed['season'];
        $episode = $parsed['episode'];
        $finalTitle = $parsed['title'];

        $overview = "Local high-definition media file. Pending verification in staging queue.";
        $poster = null;
        $backdrop = null;

        $seriesName = $parsed['series_name'] ?? (($mediaType === 'series' || $mediaType === 'anime') ? $cleanTitle : null);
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
        $actualSize = $fileSize > 0 ? $fileSize : @filesize($physicalPath);

        $stmtInsertQueue->execute([
            $filename, $physicalPath, $finalTitle, $parsedYear, 8.0, $overview, $poster, $backdrop,
            $genres, null, $mediaType, $season, $episode, $seriesName, $actualSize
        ]);
        $queueId = (int)$db->lastInsertId();

        $staged[] = [
            'queue_id' => $queueId,
            'title' => $finalTitle,
            'type' => $mediaType,
            'file_path' => $physicalPath,
            'size' => $actualSize
        ];
    }

    if (count($staged) > 0) {
        $logMsg = "[Staging Queue] Staged " . count($staged) . " video file(s) for manual human verification.";
        $logStmt = $db->prepare("INSERT INTO activity_logs (level, message) VALUES ('info', ?)");
        $logStmt->execute([$logMsg]);
    }

    $totalQueue = (int)$db->query("SELECT count(*) FROM import_queue WHERE status IN ('pending', 'reviewing')")->fetchColumn();

    echo json_encode([
        'success' => true,
        'total_staged' => count($staged),
        'total_queue' => $totalQueue,
        'staged' => $staged,
        'already_in_library' => $alreadyInLibrary,
        'already_in_queue' => $alreadyInQueue,
        'not_found' => $notFound
    ]);
    exit;
}

if ($action === 'scan') {
    // Retained for backward-compatibility: runs fast Health Check
    $health = performDriveHealthCheck($db);
    echo json_encode([
        'success' => true,
        'added' => 0,
        'removed' => $health['missing_count'],
        'health_checked' => $health['total_checked'],
        'wishlist_matched' => 0,
        'notice' => 'Automatic directory crawl has been replaced with manual file selection.'
    ]);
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


    // 2. ffprobe inspection for embedded audio & subtitles
    $escaped = escapeshellarg($file);
    $json = shell_exec("ffprobe -v quiet -print_format json -show_streams {$escaped}");
    if ($json) {
        $probe = json_decode($json, true);
        if (!empty($probe['streams'])) {
            $aIdx = 0;
            foreach ($probe['streams'] as $st) {
                if (($st['codec_type'] ?? '') === 'audio') {
                    $lang = $st['tags']['language'] ?? 'und';
                    $title = $st['tags']['title'] ?? ($st['codec_name'] . ' ' . ($st['channel_layout'] ?? ($st['channels'] ?? 2) . 'ch'));
                    $audioTracks[] = [
                        'index' => $aIdx,
                        'codec' => $st['codec_name'] ?? 'audio',
                        'label' => "Track " . ($aIdx + 1) . ": " . strtoupper($lang) . " (" . $title . ")",
                        'lang' => $lang
                    ];
                    $aIdx++;
                } elseif (($st['codec_type'] ?? '') === 'subtitle') {
                    $sIdx = $st['index'];
                    $lang = $st['tags']['language'] ?? 'und';
                    $title = $st['tags']['title'] ?? ($st['codec_name'] ?? 'Subtitle');
                    $subtitleTracks[] = [
                        'id' => 'emb_' . $sIdx,
                        'label' => "Embedded " . strtoupper($lang) . " (" . $title . ")",
                        'lang' => $lang,
                        'type' => 'embedded'
                    ];
                }
            }
        }
    }

    if (empty($audioTracks)) {
        $audioTracks[] = ['index' => 0, 'codec' => 'auto', 'label' => 'Track 1 (Default Audio)', 'lang' => 'und'];
    }

    echo json_encode([
        'audio_tracks' => $audioTracks,
        'subtitle_tracks' => $subtitleTracks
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
    $id = (int)($_POST['id'] ?? $_GET['id'] ?? 0);
    if (!$id) {
        $data = json_decode(file_get_contents('php://input'), true);
        $id = (int)($data['id'] ?? 0);
        $state = $data['state'] ?? 'watched';
        $device_id = $data['device_id'] ?? 'default';
    } else {
        $state = $_POST['state'] ?? $_GET['state'] ?? 'watched';
        $device_id = $_POST['device_id'] ?? $_GET['device_id'] ?? 'default';
    }

    if ($id <= 0) {
        http_response_code(400);
        echo json_encode(['error' => 'Valid movie id required']);
        exit;
    }

    if ($state === 'unwatched') {
        $del = $db->prepare("DELETE FROM watch_progress WHERE movie_id = ?");
        $del->execute([$id]);
        echo json_encode(['ok' => true, 'watch_state' => 'unwatched', 'position' => 0, 'progress_pct' => 0]);
        exit;
    } else {
        // Watched
        $mStmt = $db->prepare("SELECT runtime FROM movies WHERE id = ?");
        $mStmt->execute([$id]);
        $mRow = $mStmt->fetch();
        $runtimeSec = ((float)($mRow['runtime'] ?? 0)) * 60;
        $duration = $runtimeSec > 0 ? $runtimeSec : 3600;

        $pStmt = $db->prepare("SELECT duration FROM watch_progress WHERE movie_id = ? AND duration > 0 LIMIT 1");
        $pStmt->execute([$id]);
        $exist = $pStmt->fetch();
        if ($exist && (float)$exist['duration'] > 0) {
            $duration = (float)$exist['duration'];
        }

        $position = $duration;

        $saveStmt = $db->prepare("
            INSERT INTO watch_progress (movie_id, device_id, position, duration, updated_at)
            VALUES (?, ?, ?, ?, datetime('now'))
            ON CONFLICT(movie_id, device_id) DO UPDATE SET
                position = excluded.position,
                duration = excluded.duration,
                updated_at = excluded.updated_at
        ");
        $saveStmt->execute([$id, $device_id, $position, $duration]);
        if ($device_id !== 'default') {
            $saveStmt->execute([$id, 'default', $position, $duration]);
        }

        echo json_encode(['ok' => true, 'watch_state' => 'watched', 'position' => $position, 'progress_pct' => 100]);
        exit;
    }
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
    foreach ($allItems as $item) {
        if (!empty($item['file_path']) && file_exists($item['file_path'])) {
            $validItems[] = $item;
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
        $ext = strtolower($fileInfo['extension'] ?? 'jpg');
        if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp'])) $ext = 'jpg';
        $destPath = 'thumbnails/poster_up_' . time() . '_' . rand(1000, 9999) . '.' . $ext;
        if (move_uploaded_file($_FILES['poster']['tmp_name'], __DIR__ . '/' . $destPath)) {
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
        $input['series_name'] ?? null,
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
    $overview = isset($input['overview']) && trim($input['overview']) !== '' ? trim($input['overview']) : ($item['overview'] ?? 'Verified MFlix media entry.');

    $userTitle = isset($input['title']) ? trim($input['title']) : '';
    if ($userTitle !== '') {
        $finalTitle = $userTitle;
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

if ($action === 'upload_poster') {
    if (empty($_FILES['poster'])) {
        http_response_code(400);
        echo json_encode(['error' => 'No image file uploaded']);
        exit;
    }
    $file = $_FILES['poster'];
    $allowed = ['jpg', 'jpeg', 'png', 'webp'];
    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, $allowed)) {
        http_response_code(400);
        echo json_encode(['error' => 'Invalid image format']);
        exit;
    }

    $targetDir = '/var/www/html/mflix/thumbnails';
    if (!is_dir($targetDir)) @mkdir($targetDir, 0755, true);

    $filename = 'poster_' . time() . '_' . rand(1000, 9999) . '.' . $ext;
    $targetPath = $targetDir . '/' . $filename;
    
    if (move_uploaded_file($file['tmp_name'], $targetPath)) {
        echo json_encode([
            'success' => true,
            'poster_path' => 'thumbnails/' . $filename
        ]);
    } else {
        http_response_code(500);
        echo json_encode(['error' => 'Failed to save poster image']);
    }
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

    $stmt = $db->prepare("
        SELECT m.id, m.title, m.year, m.rating, m.overview, m.poster_path, m.backdrop_path, m.type, m.season, m.episode, m.series_name, m.episode_title, m.file_path, m.file_size, m.added_at,
               COALESCE(p.position, p_def.position, 0) as position,
               COALESCE(p.duration, p_def.duration, 0) as duration
        FROM movies m
        LEFT JOIN watch_progress p ON m.id = p.movie_id AND p.device_id = ?
        LEFT JOIN watch_progress p_def ON m.id = p_def.movie_id AND p_def.device_id = 'default'
        WHERE m.series_name = ?
           OR (m.type IN ('series', 'anime') AND m.title LIKE ?)
           OR (m.series_name IS NOT NULL AND m.series_name LIKE ?)
           OR LOWER(m.title) LIKE ?
        ORDER BY CASE WHEN m.season IS NULL THEN 1 ELSE m.season END ASC, CASE WHEN m.episode IS NULL THEN 1 ELSE m.episode END ASC, m.id ASC
    ");
    $stmt->execute([
        $device_id,
        $seriesName,
        '%' . $cleanSeries . '%',
        '%' . $cleanSeries . '%',
        '%' . strtolower($cleanSeries) . '%'
    ]);
    $episodes = $stmt->fetchAll();

    // Group by Season
    $seasons = [];
    foreach ($episodes as &$ep) {
        $pos = (float)($ep['position'] ?? 0);
        $dur = (float)($ep['duration'] ?? 0);
        $isWatched = ($dur > 0 && ($pos >= ($dur * 0.9) || $pos >= ($dur - 60)));
        $ep['watch_state'] = $isWatched ? 'watched' : ($pos > 30 ? 'in_progress' : 'unwatched');
        $ep['progress_pct'] = ($dur > 0) ? min(100, round(($pos / $dur) * 100)) : 0;

        $s = $ep['season'] ? (int)$ep['season'] : 1;
        if (!isset($seasons[$s])) {
            $seasons[$s] = [];
        }
        $seasons[$s][] = $ep;
    }
    unset($ep);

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
        $key = strtolower($name);
        if (!isset($merged[$key])) {
            $merged[$key] = $s;
        } else {
            // Keep the better-cased series name (e.g. "One Piece" over "one piece")
            if (preg_match('/[A-Z]/', $name) && !preg_match('/[A-Z]/', $merged[$key]['series_name'])) {
                $merged[$key]['series_name'] = $name;
            }
            $merged[$key]['total_episodes'] = max((int)$merged[$key]['total_episodes'], (int)$s['total_episodes']);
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

echo json_encode(['error' => 'Invalid action']);
?>
