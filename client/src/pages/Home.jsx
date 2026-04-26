import { useState, useEffect } from 'react';
import { useNavigate } from 'react-router-dom';
import MovieCard from '../components/MovieCard.jsx';

const DEVICE_ID = `device-${Math.random().toString(36).slice(2, 8)}`;

// Persist device ID across reloads
const getDeviceId = () => {
  let id = localStorage.getItem('mflix_device_id');
  if (!id) {
    id = DEVICE_ID;
    localStorage.setItem('mflix_device_id', id);
  }
  return id;
};

export default function Home() {
  const [featuredMovies, setFeatured] = useState([]);
  const [activeIndex, setActiveIndex] = useState(0);
  const [recent, setRecent]         = useState([]);
  const [continueWatching, setContinue] = useState([]);
  const [heroLoaded, setHeroLoaded] = useState(false);
  const navigate = useNavigate();
  const deviceId = getDeviceId();

  useEffect(() => {
    // Fetch all movies and pick featured
    fetch('/api/movies?sort=added')
      .then(r => r.json())
      .then(data => {
        if (data.movies?.length) {
          setFeatured(data.movies.slice(0, 4));
          setRecent(data.movies.slice(0, 20));
        }
      });

    // Fetch continue watching
    fetch(`/api/movies/library/continue?device_id=${deviceId}`)
      .then(r => r.json())
      .then(data => setContinue(data.movies || []));
  }, []);

  // Slideshow timer
  useEffect(() => {
    if (featuredMovies.length <= 1) return;
    const timer = setInterval(() => {
      setHeroLoaded(false);
      setActiveIndex(prev => (prev + 1) % featuredMovies.length);
    }, 8000);
    return () => clearInterval(timer);
  }, [featuredMovies]);

  const featured = featuredMovies[activeIndex];

  useEffect(() => {
    if (featured?.backdrop_path) {
      const img = new Image();
      img.onload = () => setHeroLoaded(true);
      img.src = featured.backdrop_path;
    } else if (featured) {
      setHeroLoaded(true);
    }
  }, [featured]);

  const formatRuntime = (mins) => {
    if (!mins) return null;
    const h = Math.floor(mins / 60);
    const m = mins % 60;
    return h > 0 ? `${h}h ${m}m` : `${m}m`;
  };

  return (
    <div>
      {/* Hero */}
      {featured && (
        <div className={`hero ${heroLoaded ? 'hero--loaded' : ''}`}>
          <div
            className="hero__backdrop"
            style={{
              backgroundImage: featured.backdrop_path
                ? `url(${featured.backdrop_path})`
                : featured.poster_path
                ? `url(${featured.poster_path})`
                : 'linear-gradient(135deg, #1a1a2e 0%, #16213e 100%)',
            }}
          />
          <div className="hero__overlay" />
          <div className="hero__overlay-side" />

          <div className="hero__content fade-in">
            <div className="hero__label">
              <svg width="10" height="10" viewBox="0 0 10 10" fill="currentColor">
                <circle cx="5" cy="5" r="5"/>
              </svg>
              Now Available
            </div>

            <h1 className="hero__title">{featured.title}</h1>

            <div className="hero__meta">
              {featured.rating && (
                <span className="hero__rating">★ {featured.rating.toFixed(1)}</span>
              )}
              {featured.year && <span>{featured.year}</span>}
              {featured.runtime && <span>{formatRuntime(featured.runtime)}</span>}
            </div>

            {featured.overview && (
              <p className="hero__overview">{featured.overview}</p>
            )}

            <div className="hero__actions">
              <button
                id="hero-play-btn"
                className="btn btn--primary"
                onClick={() => navigate(`/watch/${featured.id}`)}
              >
                <svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor">
                  <polygon points="5,3 19,12 5,21"/>
                </svg>
                Play
              </button>
              <button
                className="btn btn--ghost"
                onClick={() => navigate(`/browse`)}
              >
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2">
                  <circle cx="12" cy="12" r="10"/><path d="M12 8v4l3 3"/>
                </svg>
                Browse All
              </button>
            </div>

            {featuredMovies.length > 1 && (
              <div className="hero__indicators">
                {featuredMovies.map((_, idx) => (
                  <button
                    key={idx}
                    className={`hero__dot ${idx === activeIndex ? 'hero__dot--active' : ''}`}
                    onClick={() => { setHeroLoaded(false); setActiveIndex(idx); }}
                  />
                ))}
              </div>
            )}
          </div>
        </div>
      )}

      {/* Empty state */}
      {!featured && (
        <div style={{ height: '50vh', display: 'flex', alignItems: 'center', justifyContent: 'center' }}>
          <div className="empty-state">
            <div className="empty-state__icon">🎬</div>
            <div className="empty-state__title">Your library is empty</div>
            <p className="empty-state__text">
              Go to Settings, set your movies folder, then scan your library to get started.
            </p>
            <button className="btn btn--accent" style={{ marginTop: '1.5rem' }} onClick={() => navigate('/settings')}>
              Open Settings
            </button>
          </div>
        </div>
      )}

      {/* Continue Watching */}
      {continueWatching.length > 0 && (
        <section className="shelf">
          <div className="shelf__header">
            <h2 className="shelf__title">Continue Watching</h2>
          </div>
          <div className="shelf__track stagger">
            {continueWatching.map(m => (
              <MovieCard
                key={m.id}
                movie={m}
                progress={{ position: m.position, duration: m.duration }}
              />
            ))}
          </div>
        </section>
      )}

      {/* Recently Added */}
      {recent.length > 0 && (
        <section className="shelf">
          <div className="shelf__header">
            <h2 className="shelf__title">Recently Added</h2>
            <a href="/browse" className="shelf__see-all">See all →</a>
          </div>
          <div className="shelf__track stagger">
            {recent.map(m => (
              <MovieCard key={m.id} movie={m} />
            ))}
          </div>
        </section>
      )}
    </div>
  );
}
