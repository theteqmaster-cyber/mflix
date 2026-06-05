<?php
require_once 'db.php';
header('Content-Type: application/json');

$action = $_GET['action'] ?? '';
$db = getDb();

if ($action === 'movies') {
    $search = $_GET['search'] ?? '';
    $sort = $_GET['sort'] ?? 'az';
    $filter = $_GET['filter'] ?? 'all';
    $device_id = $_GET['device_id'] ?? 'default';
    
    $query = "
        SELECT m.id, m.title, m.year, m.rating, m.overview, m.poster_path, m.backdrop_path, m.genres, m.runtime, m.added_at,
               COALESCE(p.position, 0) as position,
               COALESCE(p.duration, 0) as duration
        FROM movies m
        LEFT JOIN watch_progress p ON m.id = p.movie_id AND p.device_id = ?
        WHERE 1=1
    ";
    $params = [$device_id];
    
    if ($filter === 'watched') {
        $query .= " AND p.position > 0";
    } elseif ($filter === 'not_watched') {
        $query .= " AND (p.position IS NULL OR p.position = 0)";
    }
    
    if ($search) {
        $query .= " AND m.title LIKE ?";
        $params[] = '%' . $search . '%';
    }
    
    if ($sort === 'added') {
        $query .= " ORDER BY m.added_at DESC, m.title ASC";
    } else {
        $query .= " ORDER BY m.title ASC";
    }
    
    $stmt = $db->prepare($query);
    $stmt->execute($params);
    $movies = $stmt->fetchAll();
    
    echo json_encode(['movies' => $movies, 'total' => count($movies)]);
    exit;
}

if ($action === 'scan') {
    $dir = $_POST['dir'] ?? '/home/mphatic/Videos';
    if (!is_dir($dir)) {
        http_response_code(400);
        echo json_encode(['error' => 'Invalid directory path. Make sure it exists.']);
        exit;
    }
    
    // Save dir to settings
    $stmt = $db->prepare("INSERT OR REPLACE INTO settings (key, value) VALUES ('movies_dir', ?)");
    $stmt->execute([$dir]);
    
    $added = 0;
    $removed = 0;
    try {
        // Clean up missing files first
        $stmtAll = $db->query("SELECT id, file_path FROM movies");
        $stmtDelete = $db->prepare("DELETE FROM movies WHERE id = ?");
        foreach ($stmtAll->fetchAll() as $row) {
            if (!file_exists($row['file_path'])) {
                $stmtDelete->execute([$row['id']]);
                $removed++;
            }
        }
        
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST,
            RecursiveIteratorIterator::CATCH_GET_CHILD
        );
        
        $stmtCheck = $db->prepare("SELECT id FROM movies WHERE file_path = ?");
        $stmtInsert = $db->prepare("INSERT INTO movies (title, year, file_path, file_size) VALUES (?, ?, ?, ?)");
        
        foreach ($iterator as $file) {
            if ($file->isFile()) {
                $ext = strtolower($file->getExtension());
                if (in_array($ext, ['mp4', 'mkv', 'webm', 'avi'])) {
                    $path = $file->getPathname();
                    
                    $stmtCheck->execute([$path]);
                    if (!$stmtCheck->fetch()) {
                        $filename = $file->getFilename();
                        $year = null;
                        if (preg_match('/\b(19|20)\d{2}\b/', $filename, $matches)) {
                            $year = (int)$matches[0];
                            $title = trim(preg_replace('/\b(19|20)\d{2}\b.*/', '', pathinfo($filename, PATHINFO_FILENAME)));
                        } else {
                            $title = pathinfo($filename, PATHINFO_FILENAME);
                        }
                        $title = trim(str_replace(['.', '_', '-'], ' ', $title));
                        
                        $stmtInsert->execute([$title, $year, $path, $file->getSize()]);
                        $added++;
                    }
                }
            }
        }
    } catch (Exception $e) {
        http_response_code(500);
        echo json_encode(['error' => 'Error scanning directory: ' . $e->getMessage()]);
        exit;
    }
    
    echo json_encode(['success' => true, 'added' => $added, 'removed' => $removed]);
    exit;
}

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

if ($action === 'progress') {
    $id = $_GET['id'] ?? 0;
    $device_id = $_GET['device_id'] ?? 'default';
    
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $data = json_decode(file_get_contents('php://input'), true);
        $position = $data['position'] ?? 0;
        $duration = $data['duration'] ?? 0;
        
        $stmt = $db->prepare("
            INSERT INTO watch_progress (movie_id, device_id, position, duration, updated_at)
            VALUES (?, ?, ?, ?, datetime('now'))
            ON CONFLICT(movie_id, device_id) DO UPDATE SET
                position = excluded.position,
                duration = excluded.duration,
                updated_at = excluded.updated_at
        ");
        $stmt->execute([$id, $device_id, $position, $duration]);
        echo json_encode(['ok' => true]);
    } else {
        $stmt = $db->prepare("SELECT position, duration FROM watch_progress WHERE movie_id = ? AND device_id = ?");
        $stmt->execute([$id, $device_id]);
        $progress = $stmt->fetch();
        echo json_encode($progress ?: ['position' => 0, 'duration' => 0]);
    }
    exit;
}

if ($action === 'continue') {
    $device_id = $_GET['device_id'] ?? 'default';
    $stmt = $db->prepare("
        SELECT m.id, m.title, m.year, m.poster_path, m.runtime,
               p.position, p.duration
        FROM watch_progress p
        JOIN movies m ON m.id = p.movie_id
        WHERE p.device_id = ? AND p.position > 30 AND p.position < (p.duration - 60)
        ORDER BY p.updated_at DESC
        LIMIT 20
    ");
    $stmt->execute([$device_id]);
    $movies = $stmt->fetchAll();
    echo json_encode(['movies' => $movies]);
    exit;
}

echo json_encode(['error' => 'Invalid action']);
?>
