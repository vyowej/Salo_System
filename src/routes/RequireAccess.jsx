import { Navigate, Link, useLocation } from 'react-router-dom';
import { useAuth } from '../hooks/useAuth';
import { useRestaurantAccess } from '../features/restaurant/access/useRestaurantAccess';
import {
  OWNER_NAV_ITEMS,
  canAccessNavigationItem,
  getDefaultRestaurantRoute,
} from '../features/restaurant/access/permissionMap';
import { LoadingSpinner } from '../components/feedback';
import { resolveAccessDecision } from './accessDecision';
import './RequireAccess.css';

export function RequireRole({ children, allowedRoles = [] }) {
  const { isAuthenticated, role, loading } = useAuth();
  const location = useLocation();

  if (loading) return <LoadingSpinner size="lg" label="Checking your session..." />;
  if (!isAuthenticated) return <Navigate to="/login" state={{ from: location }} replace />;
  if (allowedRoles.length && !allowedRoles.includes(role)) return <NoAccessPage />;
  return children;
}

export default function RequireAccess({ children, itemId, anyOf = null, allOf = null }) {
  const { isAuthenticated, loading } = useAuth();
  const access = useRestaurantAccess();
  const location = useLocation();
  const item = itemId ? OWNER_NAV_ITEMS.find((entry) => entry.id === itemId) : null;

  let canAccess = true;
  if (itemId) {
    canAccess = Boolean(item) && canAccessNavigationItem(access, itemId);
  } else if (Array.isArray(allOf) && allOf.length > 0) {
    canAccess = access.canAccess(allOf, 'all');
  } else if (Array.isArray(anyOf) && anyOf.length > 0) {
    canAccess = access.canAccess(anyOf, 'any');
  }

  // Frontend route checks improve UX; backend authorization is the real protection.
  const decision = resolveAccessDecision({
    loading,
    authenticated: isAuthenticated,
    hasRestaurantAccess: access.hasRestaurantAccess,
    canAccess,
  });

  if (decision === 'loading') return <LoadingSpinner size="lg" label="Checking restaurant access..." />;
  if (decision === 'unauthenticated') return <Navigate to="/login" state={{ from: location }} replace />;
  if (decision === 'forbidden') {
    if (access.hasRestaurantAccess && itemId === 'overview') {
      const fallbackRoute = getDefaultRestaurantRoute(access);
      if (fallbackRoute && fallbackRoute !== '/owner') {
        return <Navigate to={fallbackRoute} replace />;
      }
    }
    return <NoAccessPage workspaceFallbackHref={access.hasRestaurantAccess ? getDefaultRestaurantRoute(access) : null} />;
  }
  return <RequireRole>{children}</RequireRole>;
}

export function NoAccessPage({ workspaceFallbackHref = null }) {
  return (
    <main className="owner-access-page">
      <section className="owner-access-card" role="alert">
        <span className="owner-access-icon" aria-hidden="true">!</span>
        <h1>No access</h1>
        <p>Your SALO account is not an active owner or staff member for this restaurant workspace, or you do not have permission for this section.</p>
        <div className="owner-access-actions">
          {workspaceFallbackHref && workspaceFallbackHref !== '/customer' && (
            <Link to={workspaceFallbackHref} className="owner-access-btn owner-access-btn--primary">
              Return to restaurant workspace
            </Link>
          )}
          <Link to="/customer" className="owner-access-btn owner-access-btn--secondary">
            Return to customer side
          </Link>
        </div>
      </section>
    </main>
  );
}
