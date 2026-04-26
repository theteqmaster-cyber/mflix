import Database from 'better-sqlite3';
import { DB_PATH } from '../config.js';

const db = new Database(DB_PATH);

db.exec(`
  CREATE TABLE IF NOT EXISTS movies (
    id          INTEGER PRIMARY KEY AUTOINCREMENT,
    title       TEXT NOT NULL,
    year        INTEGER,
    rating      REAL,
    overview    TEXT,
    poster_path TEXT,
    backdrop_path TEXT,
    genres      TEXT,
    runtime     INTEGER,
    file_path   TEXT UNIQUE NOT NULL,
    file_size   INTEGER,
    added_at    TEXT DEFAULT (datetime('now'))
  );

  CREATE TABLE IF NOT EXISTS watch_progress (
    id          INTEGER PRIMARY KEY AUTOINCREMENT,
    movie_id    INTEGER NOT NULL,
    device_id   TEXT NOT NULL,
    position    REAL DEFAULT 0,
    duration    REAL DEFAULT 0,
    updated_at  TEXT DEFAULT (datetime('now')),
    UNIQUE(movie_id, device_id),
    FOREIGN KEY (movie_id) REFERENCES movies(id) ON DELETE CASCADE
  );

  CREATE TABLE IF NOT EXISTS settings (
    key   TEXT PRIMARY KEY,
    value TEXT
  );
`);

// Seed default settings
const setDefault = db.prepare(`INSERT OR IGNORE INTO settings (key, value) VALUES (?, ?)`);
setDefault.run('movies_dir', process.env.MOVIES_DIR || '/home/mphatic/Videos');
setDefault.run('tmdb_api_key', '');

console.log('✅ Database migrated successfully');
db.close();
