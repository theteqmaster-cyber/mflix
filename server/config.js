import path from 'path';
import { fileURLToPath } from 'url';

const __dirname = path.dirname(fileURLToPath(import.meta.url));

export const ROOT_DIR    = path.join(__dirname, '..');
export const DB_PATH     = path.join(ROOT_DIR, 'mflix.db');
export const HLS_DIR     = path.join(ROOT_DIR, 'hls_cache');
export const PORT        = process.env.PORT || 3001;
export const HOST        = '0.0.0.0';   // bind to all network interfaces
export const TMDB_BASE   = 'https://api.themoviedb.org/3';
export const TMDB_IMG    = 'https://image.tmdb.org/t/p';

// Supported video extensions
export const VIDEO_EXTS = ['.mkv', '.mp4', '.avi', '.mov', '.m4v', '.webm', '.flv'];
