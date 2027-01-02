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

define('MFLIX_DB_SCHEMA_VERSION', 4);

function initDbSchema($db) {
    // Fast-path: skip expensive DDL & ALTER TABLE write locks once schema is current
    try {
        $curVer = (int)$db->query("PRAGMA user_version")->fetchColumn();
        if ($curVer >= MFLIX_DB_SCHEMA_VERSION) {
            return;
        }
    } catch (Exception $e) {}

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
        CREATE TABLE IF NOT EXISTS mflix_scout_suggestions (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            kind TEXT NOT NULL DEFAULT 'new_intake',
            source_root TEXT NOT NULL DEFAULT 'ssd',
            source_path TEXT NOT NULL,
            movie_id INTEGER,
            current_filename TEXT NOT NULL,
            proposed_filename TEXT NOT NULL,
            proposed_dest_path TEXT NOT NULL,
            proposed_title TEXT NOT NULL,
            proposed_type TEXT NOT NULL DEFAULT 'movie',
            proposed_series_name TEXT,
            proposed_season INTEGER,
            proposed_episode INTEGER,
            proposed_episode_title TEXT,
            proposed_year INTEGER,
            runtime INTEGER,
            file_size INTEGER DEFAULT 0,
            codec_summary TEXT,
            duplicate_of_id INTEGER,
            duplicate_note TEXT,
            reason TEXT,
            confidence REAL DEFAULT 0.9,
            status TEXT NOT NULL DEFAULT 'pending',
            rollback_json TEXT,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
        );
        CREATE TABLE IF NOT EXISTS mflix_cover_suggestions (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            target_kind TEXT NOT NULL DEFAULT 'movie',
            target_key TEXT NOT NULL,
            movie_ids_json TEXT NOT NULL,
            display_title TEXT NOT NULL,
            media_type TEXT NOT NULL DEFAULT 'movie',
            current_poster TEXT,
            proposed_poster_local TEXT,
            proposed_backdrop_local TEXT,
            source_name TEXT,
            source_url TEXT,
            proposed_canonical_title TEXT,
            proposed_year INTEGER,
            proposed_genres TEXT,
            proposed_overview TEXT,
            confidence REAL DEFAULT 0.85,
            hint_used TEXT,
            status TEXT NOT NULL DEFAULT 'pending',
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
        );
        CREATE TABLE IF NOT EXISTS mflix_ignored_paths (
            file_path TEXT PRIMARY KEY,
            reason TEXT DEFAULT 'Rejected in MFlix Gate Mailbox',
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        );
    ");

    // Add missing columns if upgrading existing schema
    try { $db->exec("ALTER TABLE movies ADD COLUMN season INTEGER"); } catch (Exception $e) {}
    try { $db->exec("ALTER TABLE movies ADD COLUMN episode INTEGER"); } catch (Exception $e) {}
    try { $db->exec("ALTER TABLE movies ADD COLUMN series_name TEXT"); } catch (Exception $e) {}
    try { $db->exec("ALTER TABLE movies ADD COLUMN episode_title TEXT"); } catch (Exception $e) {}
    try { $db->exec("ALTER TABLE movies ADD COLUMN is_available INTEGER DEFAULT 1"); } catch (Exception $e) {}
    try { $db->exec("ALTER TABLE movies ADD COLUMN metadata_locked INTEGER DEFAULT 0"); } catch (Exception $e) {}
    try { $db->exec("CREATE INDEX IF NOT EXISTS idx_movies_file ON movies(file_path)"); } catch (Exception $e) {}
    try { $db->exec("CREATE INDEX IF NOT EXISTS idx_queue_file ON import_queue(file_path)"); } catch (Exception $e) {}
    try { $db->exec("CREATE INDEX IF NOT EXISTS idx_scout_status ON mflix_scout_suggestions(status, source_path)"); } catch (Exception $e) {}
    try { $db->exec("CREATE INDEX IF NOT EXISTS idx_cover_status ON mflix_cover_suggestions(status, target_key)"); } catch (Exception $e) {}

    // Ensure power_save_mode exists default 'on'
    $stmt = $db->prepare("INSERT OR IGNORE INTO settings (key, value) VALUES ('power_save_mode', 'on')");
    $stmt->execute();

    // Ensure offline_fresh_migrated exists so existing libraries are never wiped
    $stmt2 = $db->prepare("INSERT OR IGNORE INTO settings (key, value) VALUES ('offline_fresh_migrated', '1')");
    $stmt2->execute();

    // Lock schema version so subsequent requests skip DDL entirely
    $db->exec("PRAGMA user_version = " . MFLIX_DB_SCHEMA_VERSION . ";");
}

initDbSchema($db);

function getDb() {
    global $db;
    return $db;
}
