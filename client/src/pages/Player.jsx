import { useEffect, useRef, useState, useCallback } from 'react';
import { useParams, useNavigate } from 'react-router-dom';
import Hls from 'hls.js';

const DEVICE_ID = localStorage.getItem('mflix_device_id') || 'default';
const PROGRESS_INTERVAL = 10_000; // save progress every 10s

function formatTime(seconds) {
  if (!seconds || isNaN(seconds)) return '0:00';
  const h = Math.floor(seconds / 3600);
  const m = Math.floor((seconds % 3600) / 60);
  const s = Math.floor(seconds % 60);
  if (h > 0) return `${h}:${String(m).padStart(2, '0')}:${String(s).padStart(2, '0')}`;
  return `${m}:${String(s).padStart(2, '0')}`;
}

export default function Player() {
  const { id }    = useParams();
  const navigate  = useNavigate();
  const videoRef  = useRef(null);
  const hlsRef    = useRef(null);
  const progressRef = useRef(null);

  const [movie, setMovie]       = useState(null);
  const [loading, setLoading]   = useState(true);
  const [error, setError]       = useState(null);
  const [playing, setPlaying]   = useState(false);
  const [currentTime, setCurrentTime] = useState(0);
  const [duration, setDuration]       = useState(0);
  const [volume, setVolume]           = useState(1);
  const [muted, setMuted]             = useState(false);
  const [paused, setPaused]           = useState(false);
  const [isControlsVisible, setIsControlsVisible] = useState(true);
  const controlsTimeoutRef = useRef(null);

  const showControls = useCallback(() => {
    setIsControlsVisible(true);
    if (controlsTimeoutRef.current) clearTimeout(controlsTimeoutRef.current);
    
    if (!videoRef.current || videoRef.current.paused) return;

    controlsTimeoutRef.current = setTimeout(() => {
      setIsControlsVisible(false);
    }, 3000);
  }, []);

  useEffect(() => {
    if (paused) {
      setIsControlsVisible(true);
      if (controlsTimeoutRef.current) clearTimeout(controlsTimeoutRef.current);
    } else {
      showControls();
    }
  }, [paused, showControls]);

  useEffect(() => {
    return () => {
      if (controlsTimeoutRef.current) clearTimeout(controlsTimeoutRef.current);
    };
  }, []);

  // Fetch movie info + previous progress, then start stream
  useEffect(() => {
    let destroyed = false;

    async function init() {
      setLoading(true);
      setError(null);

      try {
        const [movieRes, progressRes] = await Promise.all([
          fetch(`/api/movies/${id}`),
          fetch(`/api/movies/${id}/progress?device_id=${DEVICE_ID}`),
        ]);

        const movieData    = await movieRes.json();
        const progressData = await progressRes.json();

        if (!movieRes.ok) throw new Error(movieData.error || 'Movie not found');
        if (destroyed) return;

        setMovie(movieData);

        const startTime = progressData.position > 10 ? progressData.position : 0;

        // Request HLS stream
        const streamRes  = await fetch(`/api/stream/${id}/hls?t=${startTime}`);
        const streamData = await streamRes.json();

        if (!streamRes.ok) throw new Error(streamData.error || 'Failed to start stream');
        if (destroyed) return;

        setLoading(false);
        setupHls(streamData.playlist, startTime);
      } catch (err) {
        if (!destroyed) setError(err.message);
      }
    }

    init();

    return () => {
      destroyed = true;
      cleanup();
    };
  }, [id]);

  function setupHls(playlistUrl, startTime) {
    const video = videoRef.current;
    if (!video) return;

    if (Hls.isSupported()) {
      const hls = new Hls({
        enableWorker: true,
        lowLatencyMode: false,
        backBufferLength: 90,
      });
      hls.loadSource(playlistUrl);
      hls.attachMedia(video);
      hls.on(Hls.Events.MANIFEST_PARSED, () => {
        video.currentTime = startTime;
        video.play().catch(() => {});
        setPlaying(true);
        setPaused(false);
      });
      hls.on(Hls.Events.ERROR, (_, data) => {
        if (data.fatal) {
          setError('Stream error. Please try again.');
        }
      });
      hlsRef.current = hls;
    } else if (video.canPlayType('application/vnd.apple.mpegurl')) {
      // Native HLS (Safari, smart TVs)
      video.src = playlistUrl;
      video.currentTime = startTime;
      video.play().catch(() => {});
      setPlaying(true);
    }
  }

  function cleanup() {
    if (hlsRef.current) {
      hlsRef.current.destroy();
      hlsRef.current = null;
    }
    if (progressRef.current) {
      clearInterval(progressRef.current);
    }
    // Stop the server-side transcode
    fetch(`/api/stream/${id}`, { method: 'DELETE' }).catch(() => {});
  }

  // Save progress periodically
  useEffect(() => {
    if (!playing) return;
    progressRef.current = setInterval(() => {
      const video = videoRef.current;
      if (!video || !video.currentTime) return;
      fetch(`/api/movies/${id}/progress`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
          position: video.currentTime,
          duration: video.duration,
          device_id: DEVICE_ID,
        }),
      });
    }, PROGRESS_INTERVAL);

    return () => clearInterval(progressRef.current);
  }, [playing, id]);

  const togglePlay = useCallback(() => {
    const video = videoRef.current;
    if (!video) return;
    if (video.paused) {
      video.play();
      setPaused(false);
    } else {
      video.pause();
      setPaused(true);
    }
  }, []);

  const handleSeek = useCallback((e) => {
    const video = videoRef.current;
    if (!video) return;
    const rect = e.currentTarget.getBoundingClientRect();
    const pct  = (e.clientX - rect.left) / rect.width;
    video.currentTime = pct * video.duration;
  }, []);

  const handleVolume = useCallback((e) => {
    const v = parseFloat(e.target.value);
    setVolume(v);
    if (videoRef.current) videoRef.current.volume = v;
    setMuted(v === 0);
  }, []);

  const toggleMute = useCallback(() => {
    const video = videoRef.current;
    if (!video) return;
    video.muted = !video.muted;
    setMuted(video.muted);
  }, []);

  const skip = useCallback((seconds) => {
    const video = videoRef.current;
    if (!video) return;
    video.currentTime = Math.max(0, Math.min(video.duration, video.currentTime + seconds));
  }, []);

  // Keyboard shortcuts
  useEffect(() => {
    const handler = (e) => {
      if (e.target.tagName === 'INPUT') return;
      switch (e.key) {
        case ' ': case 'k': e.preventDefault(); togglePlay(); break;
        case 'ArrowRight':  skip(10); break;
        case 'ArrowLeft':   skip(-10); break;
        case 'f': videoRef.current?.requestFullscreen(); break;
        case 'm': toggleMute(); break;
        case 'Escape': navigate(-1); break;
      }
    };
    document.addEventListener('keydown', handler);
    return () => document.removeEventListener('keydown', handler);
  }, [togglePlay, skip, toggleMute, navigate]);

  const containerRef = useRef(null);

  const pct = duration > 0 ? (currentTime / duration) * 100 : 0;
  
  const getBufferedPct = () => {
    const video = videoRef.current;
    if (!video || !duration) return 0;
    if (video.buffered.length === 0) return 0;
    for (let i = 0; i < video.buffered.length; i++) {
      if (video.buffered.start(i) <= currentTime && video.buffered.end(i) >= currentTime) {
        return (video.buffered.end(i) / duration) * 100;
      }
    }
    return 0;
  };

  const bufferedPct = getBufferedPct();

  const toggleFullscreen = useCallback(() => {
    if (!containerRef.current) return;
    if (!document.fullscreenElement) {
      containerRef.current.requestFullscreen().catch(err => {
        console.error(`Error attempting to enable full-screen mode: ${err.message}`);
      });
    } else {
      document.exitFullscreen();
    }
  }, []);

  if (error) {
    return (
      <div className="player-page">
        <div className="player-loading">
          <div style={{ textAlign: 'center' }}>
            <div style={{ fontSize: '3rem', marginBottom: '1rem' }}>⚠️</div>
            <div style={{ fontSize: '1.25rem', marginBottom: '0.5rem' }}>Stream Error</div>
            <div style={{ color: 'var(--color-text-secondary)', marginBottom: '1.5rem' }}>{error}</div>
            <button className="btn btn--accent" onClick={() => navigate(-1)}>← Go Back</button>
          </div>
        </div>
      </div>
    );
  }

  return (
    <div
      ref={containerRef}
      className={`player-page ${paused ? 'player-page--paused' : ''} ${!isControlsVisible && !paused ? 'player-page--hide-controls' : ''}`}
      onClick={togglePlay}
      onMouseMove={showControls}
      onMouseLeave={() => {
        if (!paused) setIsControlsVisible(false);
      }}
    >
      {loading && (
        <div className="player-loading">
          <div style={{ textAlign: 'center' }}>
            <div className="spinner" style={{ margin: '0 auto 1rem' }} />
            <div style={{ color: 'var(--color-text-secondary)', fontSize: '0.9rem' }}>
              Starting stream…
            </div>
          </div>
        </div>
      )}

      <video
        ref={videoRef}
        className="player-video"
        style={{ display: loading ? 'none' : 'block' }}
        onTimeUpdate={e => setCurrentTime(e.target.currentTime)}
        onDurationChange={e => setDuration(e.target.duration)}
        onPlay={() => { setPlaying(true); setPaused(false); }}
        onPause={() => setPaused(true)}
        onEnded={() => navigate(-1)}
        playsInline
      />

      <button
        className="player-back"
        onClick={e => { e.stopPropagation(); navigate(-1); }}
      >
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2">
          <path d="M19 12H5M12 5l-7 7 7 7"/>
        </svg>
        {movie?.title}
      </button>

      {!loading && (
        <div
          className="player-controls"
          onClick={e => e.stopPropagation()}
        >
          <div className="player-controls__top">
            <span className="player-controls__title">{movie?.title}</span>
          </div>

          <div
            className="player-progress"
            onClick={handleSeek}
            role="slider"
            aria-label="Seek"
          >
            <div className="player-progress__buffered" style={{ width: `${bufferedPct}%` }} />
            <div className="player-progress__fill" style={{ width: `${pct}%` }} />
            <div className="player-progress__thumb" style={{ left: `${pct}%` }} />
          </div>

          <div className="player-controls__bottom">
            <button id="player-play-pause" className="btn btn--icon" onClick={togglePlay} aria-label="Play/Pause">
              {paused ? (
                <svg width="18" height="18" viewBox="0 0 24 24" fill="white"><polygon points="5,3 19,12 5,21"/></svg>
              ) : (
                <svg width="18" height="18" viewBox="0 0 24 24" fill="white">
                  <rect x="6" y="4" width="4" height="16"/><rect x="14" y="4" width="4" height="16"/>
                </svg>
              )}
            </button>

            <button className="btn btn--icon" onClick={() => skip(-10)} aria-label="Skip back 10s">
              <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="white" strokeWidth="2">
                <path d="M1 4v6h6"/><path d="M3.51 15a9 9 0 1 0 .49-3.51"/>
                <text x="8" y="14" fontSize="5" fill="white" stroke="none">10</text>
              </svg>
            </button>

            <button className="btn btn--icon" onClick={() => skip(10)} aria-label="Skip forward 10s">
              <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="white" strokeWidth="2">
                <path d="M23 4v6h-6"/><path d="M20.49 15a9 9 0 1 1-.49-3.51"/>
                <text x="7" y="14" fontSize="5" fill="white" stroke="none">10</text>
              </svg>
            </button>

            <span className="player-time">
              {formatTime(currentTime)} / {formatTime(duration)}
            </span>

            <div style={{ marginLeft: 'auto', display: 'flex', alignItems: 'center', gap: '0.75rem' }}>
              <button className="btn btn--icon" onClick={toggleMute} aria-label="Toggle mute">
                {muted ? (
                  <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="white" strokeWidth="2">
                    <polygon points="11,5 6,9 2,9 2,15 6,15 11,19"/><line x1="23" y1="9" x2="17" y2="15"/><line x1="17" y1="9" x2="23" y2="15"/>
                  </svg>
                ) : (
                  <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="white" strokeWidth="2">
                    <polygon points="11,5 6,9 2,9 2,15 6,15 11,19"/>
                    <path d="M15.54 8.46a5 5 0 0 1 0 7.07"/><path d="M19.07 4.93a10 10 0 0 1 0 14.14"/>
                  </svg>
                )}
              </button>
              <input
                type="range" min="0" max="1" step="0.05"
                value={muted ? 0 : volume}
                onChange={handleVolume}
                style={{ width: '80px', accentColor: 'var(--color-accent)' }}
                aria-label="Volume"
              />

              <button
                className="btn btn--icon"
                onClick={toggleFullscreen}
                aria-label="Fullscreen"
              >
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="white" strokeWidth="2">
                  <path d="M8 3H5a2 2 0 0 0-2 2v3m18 0V5a2 2 0 0 0-2-2h-3m0 18h3a2 2 0 0 0 2-2v-3M3 16v3a2 2 0 0 0 2 2h3"/>
                </svg>
              </button>
            </div>
          </div>
        </div>
      )}
    </div>
  );
}
