import ffmpeg from 'fluent-ffmpeg';
import path from 'path';
import fs from 'fs';
import { HLS_DIR } from '../config.js';

// Active transcode sessions — prevents duplicate FFmpeg processes
const activeSessions = new Map();

/**
 * Get or create an HLS session for a movie.
 * Returns the path to the .m3u8 playlist.
 */
export async function getOrCreateSession(movieId, filePath, startTime = 0) {
  const sessionKey = `${movieId}-${Math.floor(startTime / 30)}`; // group by 30s windows
  const sessionDir = path.join(HLS_DIR, String(movieId));

  // If already transcoding and playlist exists, return immediately
  if (activeSessions.has(sessionKey)) {
    return path.join(sessionDir, 'index.m3u8');
  }

  // Create session dir
  fs.mkdirSync(sessionDir, { recursive: true });

  const playlistPath = path.join(sessionDir, 'index.m3u8');

  // Start FFmpeg transcode
  const process = ffmpeg(filePath)
    .inputOptions([
      `-ss ${startTime}`,          // seek to start position
      '-hwaccel auto',             // use hardware acceleration if available (Intel QSV, VAAPI, etc.)
    ])
    .outputOptions([
      '-c:v libx264',              // H.264 video — universally supported
      '-preset veryfast',          // fast encode, good quality
      '-crf 23',                   // quality factor
      '-c:a aac',                  // AAC audio
      '-b:a 128k',
      '-ac 2',                     // stereo
      '-hls_time 4',               // 4-second segments
      '-hls_list_size 0',          // keep all segments in playlist
      '-hls_segment_filename', path.join(sessionDir, 'seg%04d.ts'),
      '-f hls',
    ])
    .output(playlistPath)
    .on('start', (cmd) => {
      console.log(`🎬 [${movieId}] FFmpeg started`);
    })
    .on('error', (err) => {
      console.error(`❌ [${movieId}] FFmpeg error:`, err.message);
      activeSessions.delete(sessionKey);
    })
    .on('end', () => {
      console.log(`✅ [${movieId}] Transcode complete`);
      activeSessions.delete(sessionKey);
    });

  process.run();
  activeSessions.set(sessionKey, process);

  // Wait for first segment to be ready before returning
  await waitForPlaylist(playlistPath);

  return playlistPath;
}

/**
 * Kill a transcode session for a movie.
 */
export function killSession(movieId) {
  for (const [key, proc] of activeSessions.entries()) {
    if (key.startsWith(`${movieId}-`)) {
      proc.kill('SIGKILL');
      activeSessions.delete(key);
      console.log(`🛑 [${movieId}] Session killed`);
    }
  }
}

/**
 * Clean up old HLS segments for a movie.
 */
export function cleanSession(movieId) {
  const sessionDir = path.join(HLS_DIR, String(movieId));
  if (fs.existsSync(sessionDir)) {
    fs.rmSync(sessionDir, { recursive: true, force: true });
  }
}

/**
 * Extract a thumbnail from a video file at a given timestamp.
 */
export function extractThumbnail(filePath, outputPath, timestamp = '00:01:30') {
  return new Promise((resolve, reject) => {
    ffmpeg(filePath)
      .screenshots({
        timestamps: [timestamp],
        filename: path.basename(outputPath),
        folder: path.dirname(outputPath),
        size: '1280x720',
      })
      .on('end', resolve)
      .on('error', reject);
  });
}

/**
 * Get video metadata (duration, codec, resolution, etc.)
 */
export function getVideoMetadata(filePath) {
  return new Promise((resolve, reject) => {
    ffmpeg.ffprobe(filePath, (err, metadata) => {
      if (err) return reject(err);
      const video = metadata.streams.find((s) => s.codec_type === 'video');
      const audio = metadata.streams.find((s) => s.codec_type === 'audio');
      resolve({
        duration: Math.floor(metadata.format.duration || 0),
        size: metadata.format.size,
        bitrate: metadata.format.bit_rate,
        video: video ? {
          codec: video.codec_name,
          width: video.width,
          height: video.height,
          fps: eval(video.r_frame_rate),
        } : null,
        audio: audio ? {
          codec: audio.codec_name,
          channels: audio.channels,
          language: audio.tags?.language,
        } : null,
      });
    });
  });
}

// Waits for the m3u8 playlist file to appear (up to 15s)
function waitForPlaylist(playlistPath, timeout = 15000) {
  return new Promise((resolve, reject) => {
    const start = Date.now();
    const interval = setInterval(() => {
      if (fs.existsSync(playlistPath)) {
        clearInterval(interval);
        resolve();
      } else if (Date.now() - start > timeout) {
        clearInterval(interval);
        reject(new Error('Playlist generation timed out'));
      }
    }, 300);
  });
}
