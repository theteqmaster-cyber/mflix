import { useNavigate } from 'react-router-dom';

export default function MovieCard({ movie, progress }) {
  const navigate = useNavigate();
  const pct = progress?.duration > 0
    ? Math.min((progress.position / progress.duration) * 100, 100)
    : 0;

  return (
    <div
      className="movie-card fade-in"
      onClick={() => navigate(`/watch/${movie.id}`)}
      title={movie.title}
      role="button"
      aria-label={`Watch ${movie.title}`}
    >
      {movie.poster_path ? (
        <img
          className="movie-card__poster"
          src={movie.poster_path}
          alt={movie.title}
          loading="lazy"
          onError={e => { e.target.style.display = 'none'; e.target.nextSibling.style.display = 'flex'; }}
        />
      ) : null}

      <div
        className="movie-card__placeholder"
        style={{ display: movie.poster_path ? 'none' : 'flex' }}
      >
        <span className="movie-card__placeholder-icon">🎬</span>
        <span>{movie.title}</span>
      </div>

      <div className="movie-card__play-btn" aria-hidden="true">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="white">
          <polygon points="5,3 19,12 5,21"/>
        </svg>
      </div>

      <div className="movie-card__overlay">
        <div className="movie-card__title">{movie.title}</div>
        <div className="movie-card__year">{movie.year || '—'}</div>
        {movie.rating && (
          <div className="movie-card__rating">★ {movie.rating.toFixed(1)}</div>
        )}
      </div>

      {pct > 0 && (
        <div className="movie-card__progress">
          <div className="movie-card__progress-bar" style={{ width: `${pct}%` }} />
        </div>
      )}
    </div>
  );
}
