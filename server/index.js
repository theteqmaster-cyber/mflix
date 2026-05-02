import express from 'express';
import cors from 'cors';
import path from 'path';
import fs from 'fs';
import { fileURLToPath } from 'url';
import { networkInterfaces } from 'os';
import { PORT, HOST, HLS_DIR } from './config.js';
import moviesRouter from './routes/movies.js';
import streamRouter from './routes/stream.js';
import libraryRouter from './routes/library.js';

const __dirname = path.dirname(fileURLToPath(import.meta.url));

// Ensure HLS cache and thumbnails dir exist
fs.mkdirSync(path.join(HLS_DIR, 'thumbnails'), { recursive: true });

const app = express();

// Middleware
app.use(cors());
app.use(express.json());

// Serve HLS segments directly
app.use('/hls', express.static(HLS_DIR, { maxAge: 0 }));

// Serve thumbnails
app.use('/thumbnails', express.static(path.join(HLS_DIR, 'thumbnails')));

// API routes
app.use('/api/movies', moviesRouter);
app.use('/api/stream', streamRouter);
app.use('/api/library', libraryRouter);

// Serve frontend (Vite build output) in production
const clientDist = path.join(__dirname, '..', 'client', 'dist');
if (fs.existsSync(clientDist)) {
  app.use(express.static(clientDist));
  app.get('*', (req, res) => {
    res.sendFile(path.join(clientDist, 'index.html'));
  });
}

// Health check
app.get('/health', (req, res) => res.json({ status: 'ok', time: new Date().toISOString() }));

// Server info (for discovery)
app.get('/api/info', (req, res) => {
  const interfaces = networkInterfaces();
  const allIps = Object.values(interfaces)
    .flat()
    .filter((i) => i.family === 'IPv4' && !i.internal)
    .map((i) => i.address);

  const lanIp = allIps.find(ip => 
    ip.startsWith('10.') || 
    ip.startsWith('192.168.') || 
    ip.startsWith('172.')
  ) || allIps[0] || 'localhost';
  
  res.json({
    port: PORT,
    ip: lanIp,
    url: `http://${lanIp}:${PORT}`
  });
});



app.listen(PORT, HOST, () => {
  const interfaces = networkInterfaces();
  const allIps = Object.values(interfaces)
    .flat()
    .filter((i) => i.family === 'IPv4' && !i.internal)
    .map((i) => i.address);

  // Prioritize 10.x.x.x or 192.168.x.x addresses
  const lanIp = allIps.find(ip => ip.startsWith('10.') || ip.startsWith('192.168.')) || allIps[0] || 'localhost';

  console.log('\n🎬 Mflix Server Running');
  console.log(`   Local:   http://localhost:${PORT}`);
  console.log(`   Network: http://${lanIp}:${PORT}  ← share this with your devices`);
  console.log('\n');
});
