import fs from 'fs';
import path from 'path';
import fetch from 'node-fetch';
import { getDb } from '../db/index.js';
import { getVideoMetadata, extractThumbnail } from './transcoder.js';
import { VIDEO_EXTS, TMDB_BASE, TMDB_IMG, HLS_DIR } from '../config.js';

const THUMBNAILS_DIR = path.join(HLS_DIR, 'thumbnails');

/**
 * Recursively scans a directory for video files.
 * Returns array of absolute file paths.
 */
function scanDirectory(dir) {
  const results = [];
  if (!fs.existsSync(dir)) return results;
  
  const entries = fs.readdirSync(dir, { withFileTypes: true });
  for (const entry of entries) {
    const fullPath = path.join(dir, entry.name);
    if (entry.isDirectory()) {
      results.push(...scanDirectory(fullPath));
    } else if (VIDEO_EXTS.includes(path.extname(entry.name).toLowerCase())) {
      results.push(fullPath);
    }
  }
  return results;
}

/**
 * Clean a filename to extract a movie title + year.
 * e.g. "Interstellar.2014.1080p.BluRay.mkv" → { title: "Interstellar", year: 2014 }
 */
function parseFilename(filename) {
  const base = path.basename(filename, path.extname(filename));
  const yearMatch = base.match(/\b(19|20)\d{2}\b/);
  const year = yearMatch ? parseInt(yearMatch[0]) : null;
  
  // Everything before the year (or junk tags) is the title
  let title = base
    .replace(/\b(19|20)\d{2}\b.*/, '')
    .replace(/[\._\-]+/g, ' ')
    .trim();

  return { title, year };
}

/**
 * Search TMDB for a movie by title + year.
 */
async function fetchTmdbData(title, year, apiKey) {
  if (!apiKey) return null;
  
  try {
    const query = encodeURIComponent(title);
    const yearParam = year ? `&year=${year}` : '';
    const url = `${TMDB_BASE}/search/movie?api_key=${apiKey}&query=${query}${yearParam}`;
    const res = await fetch(url);
    const data = await res.json();
    const movie = data.results?.[0];
    if (!movie) return null;

    return {
      title: movie.title,
      year: movie.release_date ? parseInt(movie.release_date.split('-')[0]) : year,
      rating: movie.vote_average,
      overview: movie.overview,
      poster_path: movie.poster_path ? `${TMDB_IMG}/w500${movie.poster_path}` : null,
      backdrop_path: movie.backdrop_path ? `${TMDB_IMG}/original${movie.backdrop_path}` : null,
      genres: movie.genre_ids?.join(',') || '',
    };
  } catch (err) {
    console.warn(`⚠️  TMDB lookup failed for "${title}":`, err.message);
    return null;
  }
}

/**
 * Main scanner — scans movies dir, enriches with TMDB, saves to SQLite.
 * Returns { added, skipped, total }
 */
export async function scanMovies(moviesDir, tmdbApiKey = '') {
  const db = getDb();
  fs.mkdirSync(THUMBNAILS_DIR, { recursive: true });

  const files = scanDirectory(moviesDir);
  console.log(`📂 Found ${files.length} video files in ${moviesDir}`);

  const existingStmt = db.prepare('SELECT file_path FROM movies WHERE file_path = ?');
  const insertStmt = db.prepare(`
    INSERT OR IGNORE INTO movies 
      (title, year, rating, overview, poster_path, backdrop_path, genres, runtime, file_path, file_size)
    VALUES 
      (@title, @year, @rating, @overview, @poster_path, @backdrop_path, @genres, @runtime, @file_path, @file_size)
  `);

  let added = 0, skipped = 0;

  for (const filePath of files) {
    // Skip if already in DB
    if (existingStmt.get(filePath)) {
      skipped++;
      continue;
    }

    const { title, year } = parseFilename(filePath);
    const stat = fs.statSync(filePath);

    let tmdb = null;
    if (tmdbApiKey) {
      tmdb = await fetchTmdbData(title, year, tmdbApiKey);
    }

    // Get video metadata for runtime
    let runtime = null;
    let metadata = null;
    try {
      metadata = await getVideoMetadata(filePath);
      runtime = Math.floor((metadata.duration || 0) / 60);
    } catch {}

    // Extract thumbnail if no TMDB poster
    let posterPath = tmdb?.poster_path || null;
    if (!posterPath) {
      const thumbFile = path.join(THUMBNAILS_DIR, `${path.basename(filePath, path.extname(filePath))}.jpg`);
      try {
        await extractThumbnail(filePath, thumbFile);
        posterPath = `/thumbnails/${path.basename(thumbFile)}`;
      } catch {}
    }

    insertStmt.run({
      title: tmdb?.title || title,
      year: tmdb?.year || year,
      rating: tmdb?.rating || null,
      overview: tmdb?.overview || null,
      poster_path: tmdb?.poster_path || posterPath,
      backdrop_path: tmdb?.backdrop_path || null,
      genres: tmdb?.genres || '',
      runtime,
      file_path: filePath,
      file_size: stat.size,
    });

    added++;
    console.log(`✅ Added: ${tmdb?.title || title} (${year || 'unknown year'})`);
  }

  console.log(`\n📊 Scan complete — ${added} added, ${skipped} skipped, ${files.length} total`);
  return { added, skipped, total: files.length };
}
