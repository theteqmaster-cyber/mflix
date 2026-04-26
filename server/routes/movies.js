import { Router } from 'express';
import { getDb } from '../db/index.js';

const router = Router();

// GET /api/movies — list all movies
router.get('/', (req, res) => {
  const db = getDb();
  const { search, genre, sort = 'title' } = req.query;

  const validSorts = { title: 'title', year: 'year DESC', rating: 'rating DESC', added: 'added_at DESC' };
  const orderBy = validSorts[sort] || 'title';

  let query = 'SELECT id, title, year, rating, overview, poster_path, backdrop_path, genres, runtime, file_size, added_at FROM movies WHERE 1=1';
  const params = [];

  if (search) {
    query += ' AND title LIKE ?';
    params.push(`%${search}%`);
  }

  if (genre) {
    query += ' AND genres LIKE ?';
    params.push(`%${genre}%`);
  }

  query += ` ORDER BY ${orderBy}`;

  const movies = db.prepare(query).all(...params);
  res.json({ movies, total: movies.length });
});

// GET /api/movies/:id — single movie detail
router.get('/:id', (req, res) => {
  const db = getDb();
  const movie = db.prepare('SELECT * FROM movies WHERE id = ?').get(req.params.id);
  if (!movie) return res.status(404).json({ error: 'Movie not found' });
  res.json(movie);
});

// GET /api/movies/:id/progress — get watch progress
router.get('/:id/progress', (req, res) => {
  const db = getDb();
  const { device_id = 'default' } = req.query;
  const progress = db.prepare(
    'SELECT position, duration FROM watch_progress WHERE movie_id = ? AND device_id = ?'
  ).get(req.params.id, device_id);
  res.json(progress || { position: 0, duration: 0 });
});

// POST /api/movies/:id/progress — save watch progress
router.post('/:id/progress', (req, res) => {
  const db = getDb();
  const { position, duration, device_id = 'default' } = req.body;
  
  db.prepare(`
    INSERT INTO watch_progress (movie_id, device_id, position, duration, updated_at)
    VALUES (?, ?, ?, ?, datetime('now'))
    ON CONFLICT(movie_id, device_id) DO UPDATE SET
      position = excluded.position,
      duration = excluded.duration,
      updated_at = excluded.updated_at
  `).run(req.params.id, device_id, position, duration);

  res.json({ ok: true });
});

// GET /api/movies/continue — movies with in-progress watches
router.get('/library/continue', (req, res) => {
  const db = getDb();
  const { device_id = 'default' } = req.query;

  const rows = db.prepare(`
    SELECT m.id, m.title, m.year, m.poster_path, m.runtime,
           p.position, p.duration
    FROM watch_progress p
    JOIN movies m ON m.id = p.movie_id
    WHERE p.device_id = ? AND p.position > 30 AND p.position < (p.duration - 60)
    ORDER BY p.updated_at DESC
    LIMIT 20
  `).all(device_id);

  res.json({ movies: rows });
});

export default router;
