<?php
require_once('/var/www/html/ci_guard.php');

$dbPath = __DIR__ . '/mflix.db';
try {
    $db = new PDO('sqlite:' . $dbPath);
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $db->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $db->exec("PRAGMA journal_mode = WAL;");
    $db->exec("PRAGMA busy_timeout = 15000;");
    $db->exec("PRAGMA synchronous = NORMAL;");
} catch (PDOException $e) {
    header('Content-Type: application/json');
    http_response_code(500);
    echo json_encode(['error' => "Database connection failed: " . $e->getMessage()]);
    exit;
}

function initDbSchema($db) {
    $db->exec("
        CREATE TABLE IF NOT EXISTS movies (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            title TEXT NOT NULL,
            year INTEGER,
            rating REAL,
            overview TEXT,
            poster_path TEXT,
            backdrop_path TEXT,
            genres TEXT,
            runtime INTEGER,
            file_path TEXT UNIQUE,
            file_size INTEGER,
            type TEXT DEFAULT 'movie',
            added_at DATETIME DEFAULT CURRENT_TIMESTAMP
        );
        CREATE TABLE IF NOT EXISTS watch_progress (
            movie_id INTEGER,
            device_id TEXT,
            position REAL,
            duration REAL,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (movie_id, device_id)
        );
        CREATE TABLE IF NOT EXISTS wishlist (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            title TEXT NOT NULL,
            type TEXT DEFAULT 'movie',
            year INTEGER,
            rating REAL,
            overview TEXT,
            poster_path TEXT,
            backdrop_path TEXT,
            genres TEXT,
            tvmaze_id INTEGER,
            anilist_id INTEGER,
            season INTEGER DEFAULT 1,
            episode INTEGER,
            status TEXT DEFAULT 'wishlist',
            added_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
        );
        CREATE TABLE IF NOT EXISTS requests (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            title TEXT NOT NULL,
            type TEXT DEFAULT 'movie',
            tmdb_id INTEGER,
            anilist_id INTEGER,
            season INTEGER DEFAULT 1,
            episode INTEGER,
            episode_title TEXT,
            auto_update INTEGER DEFAULT 0,
            poster_path TEXT,
            overview TEXT,
            year INTEGER,
            status TEXT DEFAULT 'pending',
            progress INTEGER DEFAULT 0,
            error_message TEXT,
            requested_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
        );
        CREATE TABLE IF NOT EXISTS activity_logs (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            request_id INTEGER,
            level TEXT DEFAULT 'info',
            message TEXT NOT NULL,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        );
        CREATE TABLE IF NOT EXISTS settings (
            key TEXT PRIMARY KEY,
            value TEXT
        );
        CREATE TABLE IF NOT EXISTS import_queue (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            file_path TEXT UNIQUE NOT NULL,
            filename TEXT NOT NULL,
            file_size INTEGER,
            title TEXT,
            type TEXT DEFAULT 'movie',
            series_name TEXT,
            season INTEGER DEFAULT 1,
            episode INTEGER,
            episode_title TEXT,
            year INTEGER,
            overview TEXT,
            poster_path TEXT,
            backdrop_path TEXT,
            genres TEXT,
            runtime INTEGER,
            rating REAL,
            tmdb_id INTEGER,
            status TEXT DEFAULT 'pending',
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
        );
        CREATE TABLE IF NOT EXISTS deleted_files (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            original_id INTEGER,
            title TEXT NOT NULL,
            series_name TEXT,
            season INTEGER,
            episode INTEGER,
            episode_title TEXT,
            file_path TEXT,
            file_size INTEGER,
            poster_path TEXT,
            backdrop_path TEXT,
            type TEXT DEFAULT 'movie',
            detected_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            reason TEXT DEFAULT 'Physical file removed from disk'
        );
    ");

    // Add missing columns if upgrading existing schema
    try { $db->exec("ALTER TABLE movies ADD COLUMN season INTEGER"); } catch (Exception $e) {}
    try { $db->exec("ALTER TABLE movies ADD COLUMN episode INTEGER"); } catch (Exception $e) {}
    try { $db->exec("ALTER TABLE movies ADD COLUMN series_name TEXT"); } catch (Exception $e) {}
    try { $db->exec("ALTER TABLE movies ADD COLUMN episode_title TEXT"); } catch (Exception $e) {}
    try { $db->exec("ALTER TABLE movies ADD COLUMN is_available INTEGER DEFAULT 1"); } catch (Exception $e) {}
    try { $db->exec("CREATE INDEX IF NOT EXISTS idx_movies_file ON movies(file_path)"); } catch (Exception $e) {}
    try { $db->exec("CREATE INDEX IF NOT EXISTS idx_queue_file ON import_queue(file_path)"); } catch (Exception $e) {}

    // Ensure power_save_mode exists default 'on'
    $stmt = $db->prepare("INSERT OR IGNORE INTO settings (key, value) VALUES ('power_save_mode', 'on')");
    $stmt->execute();

    // 100% Offline Fresh Start Migration:
    // Move all existing movies into import_queue as pending and reset movies table
    $migratedCheck = $db->query("SELECT value FROM settings WHERE key = 'offline_fresh_migrated'")->fetchColumn();
    if (!$migratedCheck) {
        // Move current movies back into import_queue with status 'pending'
        $existingMovies = $db->query("SELECT * FROM movies")->fetchAll();
        $insertQ = $db->prepare("
            INSERT OR REPLACE INTO import_queue (
                file_path, filename, file_size, title, type, series_name, season, episode,
                episode_title, year, overview, poster_path, backdrop_path, genres, runtime, rating, status
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending')
        ");
        foreach ($existingMovies as $m) {
            $fn = basename($m['file_path'] ?? ($m['title'] . '.mp4'));
            $insertQ->execute([
                $m['file_path'], $fn, $m['file_size'] ?? 0, $m['title'], $m['type'] ?? 'movie',
                $m['series_name'] ?? null, $m['season'] ?? null, $m['episode'] ?? null,
                $m['episode_title'] ?? null, $m['year'] ?? null, $m['overview'] ?? null,
                $m['poster_path'] ?? null, $m['backdrop_path'] ?? null, $m['genres'] ?? null,
                $m['runtime'] ?? null, $m['rating'] ?? 7.5
            ]);
        }
        // Empty movies table for clean slate approval
        $db->exec("DELETE FROM movies");
        // Clear stale deleted files
        $db->exec("DELETE FROM deleted_files");
        // Drop obsolete online scraping / torrent tables
        try { $db->exec("DROP TABLE IF EXISTS wishlist"); } catch(Exception $e) {}
        try { $db->exec("DROP TABLE IF EXISTS requests"); } catch(Exception $e) {}

        $db->exec("INSERT OR REPLACE INTO settings (key, value) VALUES ('offline_fresh_migrated', '1')");
    }
}

initDbSchema($db);

function getDb() {
    global $db;
    return $db;
}
