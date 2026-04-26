import { useState, useEffect } from 'react';
import { useSearchParams } from 'react-router-dom';
import MovieCard from '../components/MovieCard.jsx';

const SORT_OPTIONS = [
  { value: 'title',  label: 'A–Z' },
  { value: 'year',   label: 'Newest' },
  { value: 'rating', label: 'Top Rated' },
  { value: 'added',  label: 'Recently Added' },
];

export default function Browse() {
  const [movies, setMovies]       = useState([]);
  const [loading, setLoading]     = useState(true);
  const [searchParams, setSearchParams] = useSearchParams();

  const search = searchParams.get('search') || '';
  const sort   = searchParams.get('sort')   || 'title';

  useEffect(() => {
    setLoading(true);
    const params = new URLSearchParams({ sort });
    if (search) params.set('search', search);

    fetch(`/api/movies?${params}`)
      .then(r => r.json())
      .then(data => {
        setMovies(data.movies || []);
        setLoading(false);
      });
  }, [search, sort]);

  const updateParam = (key, val) => {
    const next = new URLSearchParams(searchParams);
    if (val) next.set(key, val);
    else next.delete(key);
    setSearchParams(next);
  };

  return (
    <div>
      <div className="filters">
        <span className="filters__label">Sort:</span>
        {SORT_OPTIONS.map(opt => (
          <button
            key={opt.value}
            id={`sort-${opt.value}`}
            className={`filter-chip ${sort === opt.value ? 'filter-chip--active' : ''}`}
            onClick={() => updateParam('sort', opt.value)}
          >
            {opt.label}
          </button>
        ))}

        {search && (
          <div style={{ marginLeft: 'auto', display: 'flex', alignItems: 'center', gap: '0.5rem', color: 'var(--color-text-secondary)', fontSize: '0.875rem' }}>
            Results for "{search}"
            <button
              className="filter-chip"
              onClick={() => updateParam('search', '')}
              style={{ marginLeft: '0.5rem' }}
            >
              ✕ Clear
            </button>
          </div>
        )}
      </div>

      {loading ? (
        <div className="empty-state">
          <div className="spinner" />
        </div>
      ) : movies.length === 0 ? (
        <div className="empty-state">
          <div className="empty-state__icon">🔍</div>
          <div className="empty-state__title">{search ? 'No results found' : 'Library is empty'}</div>
          <p className="empty-state__text">
            {search
              ? `Nothing matched "${search}". Try a different search.`
              : 'Go to Settings → scan your movies folder to populate your library.'}
          </p>
        </div>
      ) : (
        <div className="movie-grid stagger">
          {movies.map(m => (
            <MovieCard key={m.id} movie={m} />
          ))}
        </div>
      )}
    </div>
  );
}
