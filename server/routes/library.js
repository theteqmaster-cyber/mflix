import { Router } from 'express';
import { getDb } from '../db/index.js';
import { scanMovies } from '../services/scanner.js';

const router = Router();

// POST /api/library/scan — trigger a library scan
router.post('/scan', async (req, res) => {
  const db = getDb();
  const moviesDir = db.prepare("SELECT value FROM settings WHERE key = 'movies_dir'").get()?.value;
  const tmdbKey  = db.prepare("SELECT value FROM settings WHERE key = 'tmdb_api_key'").get()?.value;

  if (!moviesDir) return res.status(400).json({ error: 'movies_dir not configured' });

  try {
    const result = await scanMovies(moviesDir, tmdbKey);
    res.json(result);
  } catch (err) {
    res.status(500).json({ error: err.message });
  }
});

// POST /api/library/cleanup — clear library and rescan
router.post('/cleanup', async (req, res) => {
  const db = getDb();
  const moviesDir = db.prepare("SELECT value FROM settings WHERE key = 'movies_dir'").get()?.value;
  const tmdbKey  = db.prepare("SELECT value FROM settings WHERE key = 'tmdb_api_key'").get()?.value;

  if (!moviesDir) return res.status(400).json({ error: 'movies_dir not configured' });

  try {
    // Clear the movies table (but keep progress which is in a different table or linked by file path)
    db.prepare('DELETE FROM movies').run();
    const result = await scanMovies(moviesDir, tmdbKey);
    res.json({ ...result, cleaned: true });
  } catch (err) {
    res.status(500).json({ error: err.message });
  }
});

// GET /api/library/settings — get settings
router.get('/settings', (req, res) => {
  const db = getDb();
  const rows = db.prepare('SELECT key, value FROM settings').all();
  const settings = Object.fromEntries(rows.map((r) => [r.key, r.value]));
  res.json(settings);
});

// PUT /api/library/settings — update settings
router.put('/settings', (req, res) => {
  const db = getDb();
  const update = db.prepare("INSERT OR REPLACE INTO settings (key, value) VALUES (?, ?)");
  
  for (const [key, value] of Object.entries(req.body)) {
    update.run(key, String(value));
  }
  res.json({ ok: true });
});

export default router;
