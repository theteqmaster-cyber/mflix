import { Router } from 'express';
import path from 'path';
import fs from 'fs';
import { getDb } from '../db/index.js';
import { getOrCreateSession, killSession, cleanSession } from '../services/transcoder.js';
import { HLS_DIR } from '../config.js';

const router = Router();

// GET /api/stream/:id/hls — start or resume HLS stream
// Returns the URL to the .m3u8 playlist
router.get('/:id/hls', async (req, res) => {
  const db = getDb();
  const { id } = req.params;
  const startTime = parseFloat(req.query.t || 0);

  const movie = db.prepare('SELECT * FROM movies WHERE id = ?').get(id);
  if (!movie) return res.status(404).json({ error: 'Movie not found' });
  if (!fs.existsSync(movie.file_path)) return res.status(404).json({ error: 'File not found on disk' });

  try {
    await getOrCreateSession(id, movie.file_path, startTime);
    res.json({ playlist: `/hls/${id}/index.m3u8` });
  } catch (err) {
    console.error(err);
    res.status(500).json({ error: 'Failed to start stream: ' + err.message });
  }
});

// GET /hls/:id/:file — serve HLS playlist and segments
// This is mounted on the main app, not under /api
router.get('/:id/:file', (req, res) => {
  const { id, file } = req.params;

  // Only allow .m3u8 and .ts files
  if (!/\.(m3u8|ts)$/.test(file)) {
    return res.status(400).json({ error: 'Invalid file type' });
  }

  const filePath = path.join(HLS_DIR, id, file);

  if (!fs.existsSync(filePath)) {
    return res.status(404).json({ error: 'Segment not found yet' });
  }

  const contentType = file.endsWith('.m3u8')
    ? 'application/vnd.apple.mpegurl'
    : 'video/MP2T';

  res.setHeader('Content-Type', contentType);
  res.setHeader('Cache-Control', 'no-cache');
  fs.createReadStream(filePath).pipe(res);
});

// DELETE /api/stream/:id — stop and clean up a stream
router.delete('/:id', (req, res) => {
  killSession(req.params.id);
  cleanSession(req.params.id);
  res.json({ ok: true });
});

export default router;
