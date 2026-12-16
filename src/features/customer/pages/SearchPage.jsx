import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { Link, useLocation, useNavigate } from 'react-router-dom';
import CustomerLayout from '../../../layouts/CustomerLayout';
import { useAuth } from '../../../hooks/useAuth';
import customerService from '../../../services/customerService';
import publicRestaurantService from '../../../services/publicRestaurantService';
import Badge from '../../../components/common/Badge';
import Button from '../../../components/common/Button';
import RestaurantImage from '../components/RestaurantImage';
import './SearchPage.css';

const RECENT_PREVIEW_LIMIT = 5;

function normalizeCategoryLabel(cat) {
  if (!cat) return '';
  if (typeof cat === 'string') return cat.trim();
  return String(cat.name || cat.label || '').trim();
}

export default function SearchPage({ historyMode = false }) {
  const { user } = useAuth();
  const userId = user?.id ?? null;
  const location = useLocation();
  const navigate = useNavigate();
  const inputRef = useRef(null);

  const isHistoryView = historyMode || location.pathname === '/customer/search/history';
  const urlQuery = useMemo(
    () => new URLSearchParams(location.search).get('q') || '',
    [location.search]
  );

  const [queryInput, setQueryInput] = useState(urlQuery);
  const [recentSearches, setRecentSearches] = useState(() =>
    customerService.getRecentSearches(userId)
  );

  // Real DB-backed recommendations (categories, restaurants, popular dishes)
  const [categories, setCategories] = useState([]);
  const [recommendedRestaurants, setRecommendedRestaurants] = useState([]);
  const [popularDishes, setPopularDishes] = useState([]);
  const [recsLoading, setRecsLoading] = useState(true);

  // Live search results
  const [searchResults, setSearchResults] = useState([]);
  const [searchLoading, setSearchLoading] = useState(false);
  const [searchError, setSearchError] = useState(null);

  useEffect(() => {
    setRecentSearches(customerService.getRecentSearches(userId));
  }, [userId]);

  useEffect(() => {
    setQueryInput(urlQuery);
  }, [urlQuery]);

  useEffect(() => {
    if (!isHistoryView) {
      inputRef.current?.focus();
    }
  }, [isHistoryView]);

  // Load real categories, restaurants, and sample menus for dishes & recommendations
  useEffect(() => {
    let active = true;
    setRecsLoading(true);

    Promise.allSettled([
      publicRestaurantService.getCategories(),
      publicRestaurantService.getRestaurants({ per_page: 12 }),
    ])
      .then(async ([catRes, restRes]) => {
        if (!active) return;
        const cats = catRes.status === 'fulfilled' ? catRes.value : [];
        const rests =
          restRes.status === 'fulfilled' ? restRes.value?.restaurants || [] : [];

        setCategories(
          cats
            .map(normalizeCategoryLabel)
            .filter((label) => label && label.toLowerCase() !== 'all')
        );
        setRecommendedRestaurants(rests);

        // Fetch real menus for top restaurants to power dish recommendations & dish search
        const topForMenu = rests.slice(0, 6);
        const menuResults = await Promise.allSettled(
          topForMenu.map((r) => publicRestaurantService.getRestaurantWithMenu(r.id))
        );
        if (!active) return;

        const dishes = [];
        menuResults.forEach((res) => {
          if (res.status !== 'fulfilled' || !res.value) return;
          const rest = res.value;
          const menuItems = Array.isArray(rest.menu) ? rest.menu : [];
          menuItems.forEach((item) => {
            if (!item || item.isAvailable === false) return;
            dishes.push({
              id: `${rest.id}-${item.id}`,
              menuItemId: item.id,
              name: item.name,
              category: item.category || '',
              description: item.description || '',
              price: Number(item.price || 0),
              image: item.image || rest.image || null,
              restaurantId: rest.id,
              restaurantName: rest.displayName || rest.name,
              isBestSeller: Boolean(item.isBestSeller || item.is_best_seller),
            });
          });
        });

        setPopularDishes(dishes);
      })
      .finally(() => {
        if (active) setRecsLoading(false);
      });

    return () => {
      active = false;
    };
  }, []);

  // Execute live restaurant search when urlQuery changes
  useEffect(() => {
    if (isHistoryView) return;
    const trimmed = urlQuery.trim();
    if (!trimmed) {
      setSearchResults([]);
      setSearchError(null);
      setSearchLoading(false);
      return;
    }

    let active = true;
    setSearchLoading(true);
    setSearchError(null);

    publicRestaurantService
      .getRestaurants({ search: trimmed, per_page: 24 })
      .then((res) => {
        if (!active) return;
        setSearchResults(res?.restaurants || []);
      })
      .catch((err) => {
        if (!active) return;
        setSearchError(err?.message || 'Unable to search restaurants right now.');
        setSearchResults([]);
      })
      .finally(() => {
        if (active) setSearchLoading(false);
      });

    return () => {
      active = false;
    };
  }, [urlQuery, isHistoryView]);

  const executeSearch = useCallback(
    (rawTerm) => {
      const trimmed = String(rawTerm || '').trim();
      if (!trimmed) {
        setQueryInput('');
        navigate('/customer/search');
        return;
      }

      const nextHistory = customerService.saveRecentSearch(trimmed, userId);
      setRecentSearches(nextHistory);
      setQueryInput(trimmed);
      navigate(`/customer/search?q=${encodeURIComponent(trimmed)}`);
    },
    [navigate, userId]
  );

  const handleSubmit = (event) => {
    event.preventDefault();
    executeSearch(queryInput);
  };

  const handleRemoveRecent = (term) => {
    setRecentSearches(customerService.removeRecentSearch(term, userId));
  };

  const handleClearAll = () => {
    setRecentSearches(customerService.clearRecentSearches(userId));
  };

  const handleBack = () => {
    if (isHistoryView) {
      navigate('/customer/search');
      return;
    }
    if (window.history.length > 1) {
      navigate(-1);
    } else {
      navigate('/customer');
    }
  };

  // Distinct cuisines/categories derived from real DB data
  const recommendedTags = useMemo(() => {
    const seen = new Set();
    const list = [];
    const pushUnique = (val) => {
      const clean = String(val || '').trim();
      if (!clean) return;
      const lower = clean.toLowerCase();
      if (seen.has(lower)) return;
      seen.add(lower);
      list.push(clean);
    };

    categories.forEach(pushUnique);
    recommendedRestaurants.forEach((r) => {
      String(r.cuisine || '')
        .split('·')
        .map((s) => s.trim())
        .forEach(pushUnique);
    });

    return list.slice(0, 12);
  }, [categories, recommendedRestaurants]);

  const featuredDishes = useMemo(() => {
    const sorted = [...popularDishes].sort(
      (a, b) => Number(b.isBestSeller) - Number(a.isBestSeller)
    );
    return sorted.slice(0, 6);
  }, [popularDishes]);

  const matchingDishes = useMemo(() => {
    const q = urlQuery.trim().toLowerCase();
    if (!q) return [];
    return popularDishes
      .filter(
        (d) =>
          d.name.toLowerCase().includes(q) ||
          d.category.toLowerCase().includes(q) ||
          d.description.toLowerCase().includes(q) ||
          d.restaurantName.toLowerCase().includes(q)
      )
      .slice(0, 10);
  }, [popularDishes, urlQuery]);

  const hasActiveQuery = !isHistoryView && urlQuery.trim().length > 0;
  const visibleRecent = isHistoryView
    ? recentSearches
    : recentSearches.slice(0, RECENT_PREVIEW_LIMIT);

  return (
    <CustomerLayout>
      <div className="salo-search-page">
        {/* Header: Back + Search Input (or History Title) */}
        <div className="salo-search-header">
          <button
            type="button"
            className="salo-search-back-btn"
            onClick={handleBack}
            aria-label={isHistoryView ? 'Back to search' : 'Go back'}
          >
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
              <polyline points="15 18 9 12 15 6" />
            </svg>
          </button>

          {isHistoryView ? (
            <div style={{ flex: 1, minWidth: 0 }}>
              <h1 style={{ margin: 0, fontSize: 'var(--font-size-lg)', fontWeight: 700 }}>
                Search History
              </h1>
              <p style={{ margin: 0, fontSize: 'var(--font-size-xs)', color: 'var(--text-muted)' }}>
                {recentSearches.length} saved {recentSearches.length === 1 ? 'search' : 'searches'}
              </p>
            </div>
          ) : (
            <form className="salo-search-form" onSubmit={handleSubmit} role="search">
              <div className="salo-search-input-wrap">
                <span className="salo-search-input-icon" aria-hidden="true">
                  <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2">
                    <circle cx="11" cy="11" r="7" />
                    <path d="M20 20l-3.5-3.5" />
                  </svg>
                </span>
                <input
                  ref={inputRef}
                  type="search"
                  className="salo-search-input"
                  value={queryInput}
                  onChange={(e) => {
                    const next = e.target.value;
                    setQueryInput(next);
                    if (!next.trim() && urlQuery) {
                      navigate('/customer/search', { replace: true });
                    }
                  }}
                  placeholder="Search restaurants, dishes, cuisines"
                  aria-label="Search restaurants, dishes, cuisines"
                />
                {queryInput && (
                  <button
                    type="button"
                    className="salo-search-clear-input"
                    aria-label="Clear search text"
                    onClick={() => {
                      setQueryInput('');
                      navigate('/customer/search', { replace: true });
                      inputRef.current?.focus();
                    }}
                  >
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" aria-hidden="true">
                      <path d="M18 6L6 18M6 6l12 12" />
                    </svg>
                  </button>
                )}
              </div>
              <Button type="submit" variant="primary" size="md" className="salo-search-submit-btn">
                Search
              </Button>
            </form>
          )}
        </div>

        {/* Full History View */}
        {isHistoryView && (
          <section className="salo-search-section" aria-label="Full search history">
            <div className="salo-search-section-head">
              <h2 className="salo-search-section-title">All Recent Searches</h2>
              {recentSearches.length > 0 && (
                <button
                  type="button"
                  className="salo-search-link-btn danger"
                  onClick={handleClearAll}
                >
                  Clear All
                </button>
              )}
            </div>

            {visibleRecent.length === 0 ? (
              <div className="salo-search-empty">
                No recent searches yet. Your past searches will appear here.
              </div>
            ) : (
              <div className="salo-recent-list">
                {visibleRecent.map((term) => (
                  <div key={term} className="salo-recent-row">
                    <button
                      type="button"
                      className="salo-recent-trigger"
                      onClick={() => executeSearch(term)}
                    >
                      <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" aria-hidden="true" style={{ color: 'var(--text-muted)', flexShrink: 0 }}>
                        <circle cx="12" cy="12" r="9" />
                        <polyline points="12 7 12 12 15 14" />
                      </svg>
                      <span className="salo-recent-text">{term}</span>
                    </button>
                    <button
                      type="button"
                      className="salo-recent-remove"
                      onClick={() => handleRemoveRecent(term)}
                      aria-label={`Remove ${term} from search history`}
                    >
                      <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" aria-hidden="true">
                        <path d="M18 6L6 18M6 6l12 12" />
                      </svg>
                    </button>
                  </div>
                ))}
              </div>
            )}
          </section>
        )}

        {/* Active Search Results */}
        {hasActiveQuery && (
          <>
            <section className="salo-search-section" aria-label="Matching restaurants">
              <div className="salo-search-section-head">
                <h2 className="salo-search-section-title">
                  Restaurants for &ldquo;{urlQuery.trim()}&rdquo;
                </h2>
                {!searchLoading && (
                  <span style={{ fontSize: 'var(--font-size-xs)', color: 'var(--text-muted)' }}>
                    {searchResults.length} {searchResults.length === 1 ? 'result' : 'results'}
                  </span>
                )}
              </div>

              {searchLoading ? (
                <div className="salo-search-empty">Searching restaurants...</div>
              ) : searchError ? (
                <div className="salo-search-empty" role="alert">{searchError}</div>
              ) : searchResults.length === 0 ? (
                <div className="salo-search-empty">
                  No restaurants matched &ldquo;{urlQuery.trim()}&rdquo;.
                </div>
              ) : (
                <div className="salo-search-grid">
                  {searchResults.map((restaurant) => (
                    <Link
                      key={restaurant.id}
                      to={`/customer/restaurants/${restaurant.id}`}
                      className="salo-search-card"
                    >
                      <div className="salo-search-card-media">
                        <RestaurantImage
                          src={restaurant.image}
                          alt={restaurant.displayName || restaurant.name}
                        />
                      </div>
                      <div className="salo-search-card-body">
                        <h3 className="salo-search-card-title">
                          {restaurant.displayName || restaurant.name}
                        </h3>
                        <p className="salo-search-card-meta">
                          {restaurant.cuisine || 'Restaurant'}
                        </p>
                        <div className="salo-search-card-sub">
                          <Badge
                            variant={
                              !restaurant.isOpen
                                ? 'default'
                                : restaurant.availability?.not_accepting_orders
                                  ? 'warning'
                                  : 'success'
                            }
                            size="sm"
                          >
                            {!restaurant.isOpen
                              ? 'Closed'
                              : restaurant.availability?.not_accepting_orders
                                ? 'Orders Paused'
                                : 'Open'}
                          </Badge>
                          {restaurant.rating != null && Number(restaurant.rating) > 0 && (
                            <span>★ {Number(restaurant.rating).toFixed(1)}</span>
                          )}
                        </div>
                      </div>
                    </Link>
                  ))}
                </div>
              )}
            </section>

            {matchingDishes.length > 0 && (
              <section className="salo-search-section" aria-label="Matching dishes">
                <div className="salo-search-section-head">
                  <h2 className="salo-search-section-title">Matching Dishes</h2>
                </div>
                <div className="salo-search-grid">
                  {matchingDishes.map((dish) => (
                    <Link
                      key={dish.id}
                      to={`/customer/restaurants/${dish.restaurantId}`}
                      className="salo-search-card"
                    >
                      <div className="salo-search-card-media">
                        <RestaurantImage src={dish.image} alt={dish.name} />
                      </div>
                      <div className="salo-search-card-body">
                        <h3 className="salo-search-card-title">{dish.name}</h3>
                        <p className="salo-search-card-meta">{dish.restaurantName}</p>
                        <div className="salo-search-card-sub">
                          <strong style={{ color: 'var(--accent)' }}>
                            ₱{dish.price.toLocaleString()}
                          </strong>
                          {dish.category && <span>· {dish.category}</span>}
                        </div>
                      </div>
                    </Link>
                  ))}
                </div>
              </section>
            )}
          </>
        )}

        {/* Default Search Landing: Recent Searches + Real Recommended Searches */}
        {!isHistoryView && !hasActiveQuery && (
          <>
            <section className="salo-search-section" aria-label="Recent searches">
              <div className="salo-search-section-head">
                <h2 className="salo-search-section-title">Recent Searches</h2>
                {recentSearches.length > 0 && (
                  <div className="salo-search-section-actions">
                    <Link to="/customer/search/history" className="salo-search-link-btn">
                      View All
                    </Link>
                    <button
                      type="button"
                      className="salo-search-link-btn danger"
                      onClick={handleClearAll}
                    >
                      Clear All
                    </button>
                  </div>
                )}
              </div>

              {visibleRecent.length === 0 ? (
                <div className="salo-search-empty">
                  No recent searches yet. Try searching for a restaurant, dish, or cuisine.
                </div>
              ) : (
                <div className="salo-recent-list">
                  {visibleRecent.map((term) => (
                    <div key={term} className="salo-recent-row">
                      <button
                        type="button"
                        className="salo-recent-trigger"
                        onClick={() => executeSearch(term)}
                      >
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" aria-hidden="true" style={{ color: 'var(--text-muted)', flexShrink: 0 }}>
                          <circle cx="12" cy="12" r="9" />
                          <polyline points="12 7 12 12 15 14" />
                        </svg>
                        <span className="salo-recent-text">{term}</span>
                      </button>
                      <button
                        type="button"
                        className="salo-recent-remove"
                        onClick={() => handleRemoveRecent(term)}
                        aria-label={`Remove ${term} from search history`}
                      >
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" aria-hidden="true">
                          <path d="M18 6L6 18M6 6l12 12" />
                        </svg>
                      </button>
                    </div>
                  ))}
                </div>
              )}
            </section>

            {/* Recommended Categories / Cuisines (from real API) */}
            {(recsLoading || recommendedTags.length > 0) && (
              <section className="salo-search-section" aria-label="Recommended cuisines and categories">
                <div className="salo-search-section-head">
                  <h2 className="salo-search-section-title">Popular Cuisines & Categories</h2>
                </div>
                {recsLoading && recommendedTags.length === 0 ? (
                  <div className="salo-search-empty">Loading categories...</div>
                ) : (
                  <div className="salo-search-chips">
                    {recommendedTags.map((tag) => (
                      <button
                        key={tag}
                        type="button"
                        className="salo-search-chip"
                        onClick={() => executeSearch(tag)}
                      >
                        {tag}
                      </button>
                    ))}
                  </div>
                )}
              </section>
            )}

            {/* Recommended Popular Dishes (from real restaurant menus) */}
            {featuredDishes.length > 0 && (
              <section className="salo-search-section" aria-label="Popular dishes">
                <div className="salo-search-section-head">
                  <h2 className="salo-search-section-title">Popular Dishes</h2>
                </div>
                <div className="salo-search-chips">
                  {featuredDishes.map((dish) => (
                    <button
                      key={dish.id}
                      type="button"
                      className="salo-search-chip"
                      onClick={() => executeSearch(dish.name)}
                    >
                      <span>{dish.name}</span>
                      <span style={{ color: 'var(--text-muted)', fontSize: 'var(--font-size-xs)' }}>
                        · ₱{dish.price.toLocaleString()}
                      </span>
                    </button>
                  ))}
                </div>
              </section>
            )}

            {/* Recommended Restaurants (from real API) */}
            {recommendedRestaurants.length > 0 && (
              <section className="salo-search-section" aria-label="Recommended restaurants">
                <div className="salo-search-section-head">
                  <h2 className="salo-search-section-title">Recommended Restaurants</h2>
                </div>
                <div className="salo-search-grid">
                  {recommendedRestaurants.slice(0, 6).map((restaurant) => (
                    <Link
                      key={restaurant.id}
                      to={`/customer/restaurants/${restaurant.id}`}
                      className="salo-search-card"
                    >
                      <div className="salo-search-card-media">
                        <RestaurantImage
                          src={restaurant.image}
                          alt={restaurant.displayName || restaurant.name}
                        />
                      </div>
                      <div className="salo-search-card-body">
                        <h3 className="salo-search-card-title">
                          {restaurant.displayName || restaurant.name}
                        </h3>
                        <p className="salo-search-card-meta">
                          {restaurant.cuisine || 'Restaurant'}
                        </p>
                        <div className="salo-search-card-sub">
                          <Badge
                            variant={
                              !restaurant.isOpen
                                ? 'default'
                                : restaurant.availability?.not_accepting_orders
                                  ? 'warning'
                                  : 'success'
                            }
                            size="sm"
                          >
                            {!restaurant.isOpen
                              ? 'Closed'
                              : restaurant.availability?.not_accepting_orders
                                ? 'Orders Paused'
                                : 'Open'}
                          </Badge>
                          {restaurant.rating != null && Number(restaurant.rating) > 0 && (
                            <span>★ {Number(restaurant.rating).toFixed(1)}</span>
                          )}
                        </div>
                      </div>
                    </Link>
                  ))}
                </div>
              </section>
            )}
          </>
        )}
      </div>
    </CustomerLayout>
  );
}
