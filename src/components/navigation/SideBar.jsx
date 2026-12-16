import { useEffect, useRef, useState } from 'react';
import { createPortal } from 'react-dom';
import { NavLink, useLocation } from 'react-router-dom';
import { acquireBodyScrollLock } from '../../utils/bodyScrollLock';
import './SideBar.css';

/**
 * SALO Sidebar Navigation
 *
 * Single-panel collapsible sidebar:
 * - collapsed (72px): icon rail with floating hover tooltips
 * - expanded (240px): icon + label
 */
export default function SideBar({
  items = [],
  activeId,
  onItemClick,
  collapsed = false,
  onToggleCollapse,
  mobileOpen = false,
  onMobileClose,
  logoHref = '/customer',
  onLogout,
  profile,
  footer,
}) {
  const { pathname } = useLocation();
  const [tooltip, setTooltip] = useState(null);
  const navRef = useRef(null);
  const previousFocusRef = useRef(null);
  const lastPathnameRef = useRef(pathname);
  const onMobileCloseRef = useRef(onMobileClose);
  useEffect(() => {
    onMobileCloseRef.current = onMobileClose;
  }, [onMobileClose]);
  const mainItems = items.filter((item) => !item.pinnedBottom);
  const pinnedItems = items.filter((item) => item.pinnedBottom);
  const hasSections = mainItems.some((item) => Boolean(item.section));
  const sections = hasSections ? groupBySection(mainItems) : [{ section: '', items: mainItems }];

  // Close mobile drawer on route change
  useEffect(() => {
    if (lastPathnameRef.current !== pathname) {
      lastPathnameRef.current = pathname;
      if (mobileOpen) {
        onMobileCloseRef.current?.();
      }
    }
  }, [pathname, mobileOpen]);

  // Lock background scroll, handle Escape/resize, and trap focus when mobile drawer is open
  useEffect(() => {
    if (!mobileOpen) return undefined;

    previousFocusRef.current = document.activeElement;
    const releaseScrollLock = acquireBodyScrollLock();

    const getFocusable = () => {
      if (!navRef.current) return [];
      return Array.from(
        navRef.current.querySelectorAll(
          'a[href], button:not([disabled]), [tabindex]:not([tabindex="-1"])'
        )
      ).filter((el) => el.offsetParent !== null);
    };

    const focusTimer = window.requestAnimationFrame(() => {
      const focusable = getFocusable();
      if (focusable.length > 0) {
        focusable[0].focus();
      } else {
        navRef.current?.focus();
      }
    });

    const handleKeyDown = (event) => {
      if (event.key === 'Escape') {
        event.preventDefault();
        onMobileCloseRef.current?.();
        return;
      }

      if (event.key === 'Tab') {
        const focusable = getFocusable();
        if (focusable.length === 0) return;
        const first = focusable[0];
        const last = focusable[focusable.length - 1];
        if (event.shiftKey) {
          if (document.activeElement === first || !navRef.current?.contains(document.activeElement)) {
            event.preventDefault();
            last.focus();
          }
        } else if (document.activeElement === last || !navRef.current?.contains(document.activeElement)) {
          event.preventDefault();
          first.focus();
        }
      }
    };

    const handleResize = () => {
      if (window.innerWidth >= 768) {
        onMobileCloseRef.current?.();
      }
    };

    document.addEventListener('keydown', handleKeyDown);
    window.addEventListener('resize', handleResize);
    return () => {
      window.cancelAnimationFrame(focusTimer);
      document.removeEventListener('keydown', handleKeyDown);
      window.removeEventListener('resize', handleResize);
      releaseScrollLock();
      if (previousFocusRef.current && typeof previousFocusRef.current.focus === 'function') {
        previousFocusRef.current.focus();
      }
    };
  }, [mobileOpen]);

  const handleItemClick = (item) => {
    setTooltip(null);
    onItemClick?.(item);
    onMobileClose?.();
  };

  const showTooltip = (label, event) => {
    if (!collapsed || mobileOpen || !label) return;
    const rect = event.currentTarget.getBoundingClientRect();
    setTooltip({
      label,
      top: rect.top + rect.height / 2,
      left: rect.right + 10,
    });
  };

  const hideTooltip = () => setTooltip(null);

  return (
    <>
      {mobileOpen && typeof document !== 'undefined' && createPortal(
        <div
          className="sidebar-backdrop"
          onClick={() => onMobileCloseRef.current?.()}
          aria-hidden="true"
        />,
        document.getElementById('root') || document.body
      )}

      <nav
        ref={navRef}
        tabIndex={-1}
        className={`sidebar ${collapsed ? 'collapsed' : ''} ${mobileOpen ? 'mobile-open' : ''}`}
        aria-label="Main navigation"
        aria-modal={mobileOpen ? 'true' : undefined}
      >
        {/* ── Brand logo ──────────────────────────────── */}
        <div className="sidebar-header">
          <NavLink
            to={logoHref}
            end
            className="sidebar-logo-link"
            onClick={() => onMobileClose?.()}
            aria-label="SALO Home"
            onMouseEnter={(e) => showTooltip('SALO', e)}
            onMouseLeave={hideTooltip}
            onFocus={(e) => showTooltip('SALO', e)}
            onBlur={hideTooltip}
          >
            <img
              src="/brand/salo-icon.png"
              alt="SALO"
              className="sidebar-logo-img"
              draggable={false}
            />
            <span className="sidebar-logo-wordmark font-display">SALO</span>
          </NavLink>
          {onToggleCollapse && !mobileOpen && (
            <button
              type="button"
              className="sidebar-collapse-btn sidebar-header-collapse-btn"
              onClick={() => {
                hideTooltip();
                onToggleCollapse();
              }}
              aria-label={collapsed ? 'Expand sidebar' : 'Collapse sidebar'}
              aria-expanded={!collapsed}
              title={collapsed ? 'Expand sidebar' : 'Collapse sidebar'}
              onMouseEnter={(e) => showTooltip(collapsed ? 'Expand sidebar' : 'Collapse sidebar', e)}
              onMouseLeave={hideTooltip}
              onFocus={(e) => showTooltip(collapsed ? 'Expand sidebar' : 'Collapse sidebar', e)}
              onBlur={hideTooltip}
            >
              <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.9" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
                <rect x="3" y="3" width="18" height="18" rx="3" />
                <path d="M9 3v18" />
                <path d={collapsed ? 'M13 10l2 2-2 2' : 'M16 10l-2 2 2 2'} />
              </svg>
            </button>
          )}
          {mobileOpen && onMobileClose && (
            <button
              type="button"
              className="sidebar-mobile-close"
              onClick={onMobileClose}
              aria-label="Close navigation menu"
            >
              <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" aria-hidden="true">
                <path d="M18 6L6 18M6 6l12 12" />
              </svg>
            </button>
          )}
        </div>

        {/* ── Navigation items ────────────────────────── */}
        <div className="sidebar-nav">
          {sections.map(({ section, items: sectionItems }) => (
            <div key={section || '__flat'} className="sidebar-section">
              {section && (
                <span className="sidebar-section-label">{section}</span>
              )}
              {sectionItems.map((item) => (
                <SideBarItem
                  key={item.id}
                  item={item}
                  pathname={pathname}
                  fallbackActive={item.id === activeId}
                  collapsed={collapsed}
                  onShowTooltip={showTooltip}
                  onHideTooltip={hideTooltip}
                  onClick={() => handleItemClick(item)}
                />
              ))}
            </div>
          ))}
        </div>

        {/* ── Bottom utilities (pinned) ───────────────── */}
        <div className="sidebar-bottom">
          {pinnedItems.length > 0 && (
            <div className="sidebar-pinned-nav">
              {pinnedItems.map((item) => (
                <SideBarItem
                  key={item.id}
                  item={item}
                  pathname={pathname}
                  fallbackActive={item.id === activeId}
                  collapsed={collapsed}
                  onShowTooltip={showTooltip}
                  onHideTooltip={hideTooltip}
                  onClick={() => handleItemClick(item)}
                />
              ))}
            </div>
          )}

          {footer && (
            <div className={`sidebar-footer ${collapsed ? 'collapsed' : ''}`}>
              {footer}
            </div>
          )}

          {profile && (
            <div className="sidebar-bottom-profile">
              {profile}
            </div>
          )}

          {onLogout && (
            <button
              type="button"
              className="sidebar-item sidebar-logout-btn"
              onClick={() => {
                hideTooltip();
                onMobileClose?.();
                onLogout();
              }}
              aria-label="Log out"
              onMouseEnter={(e) => showTooltip('Log out', e)}
              onMouseLeave={hideTooltip}
              onFocus={(e) => showTooltip('Log out', e)}
              onBlur={hideTooltip}
            >
              <span className="sidebar-item-icon" aria-hidden="true">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.9" strokeLinecap="round" strokeLinejoin="round">
                  <path d="M9 21H5a2 2 0 01-2-2V5a2 2 0 012-2h4" />
                  <polyline points="16 17 21 12 16 7" />
                  <line x1="21" y1="12" x2="9" y2="12" />
                </svg>
              </span>
              <span className="sidebar-item-label">Log out</span>
            </button>
          )}
        </div>
      </nav>

      {collapsed && !mobileOpen && tooltip && (
        <div
          className="sidebar-floating-tooltip"
          role="tooltip"
          style={{ top: `${tooltip.top}px`, left: `${tooltip.left}px` }}
        >
          {tooltip.label}
        </div>
      )}
    </>
  );
}

function SideBarItem({
  item,
  pathname,
  fallbackActive,
  collapsed,
  onShowTooltip,
  onHideTooltip,
  onClick,
}) {
  const hasCountBadge = typeof item.badge === 'number' && item.badge > 0;
  const hasDot = Boolean(item.dot) && !hasCountBadge;
  const ariaLabel = hasCountBadge && item.badgeLabel
    ? `${item.label}, ${item.badge} ${item.badgeLabel}`
    : item.label;

  const content = (
    <>
      {item.icon && (
        <span className="sidebar-item-icon" aria-hidden="true">
          {item.icon}
          {hasDot && <span className="sidebar-item-dot" />}
          {hasCountBadge && collapsed && (
            <span className="sidebar-item-rail-badge">
              {item.badge > 9 ? '9+' : item.badge}
            </span>
          )}
        </span>
      )}
      <span className="sidebar-item-label">{item.label}</span>
      {hasCountBadge && (
        <span className="sidebar-item-badge">{item.badge > 99 ? '99+' : item.badge}</span>
      )}
    </>
  );

  if (item.href) {
    return (
      <NavLink
        to={item.href}
        end={item.end}
        onClick={onClick}
        onMouseEnter={(e) => onShowTooltip(item.label, e)}
        onMouseLeave={onHideTooltip}
        onFocus={(e) => onShowTooltip(item.label, e)}
        onBlur={onHideTooltip}
        aria-label={ariaLabel}
        className={({ isActive }) => {
          const matchedExtra = Array.isArray(item.matchPaths)
            && item.matchPaths.includes(pathname);
          const active = isActive || matchedExtra || (!item.end && fallbackActive);
          return `sidebar-item ${active ? 'active' : ''}`;
        }}
      >
        {content}
      </NavLink>
    );
  }

  return (
    <button
      type="button"
      onClick={onClick}
      onMouseEnter={(e) => onShowTooltip(item.label, e)}
      onMouseLeave={onHideTooltip}
      onFocus={(e) => onShowTooltip(item.label, e)}
      onBlur={onHideTooltip}
      aria-label={ariaLabel}
      className={`sidebar-item ${fallbackActive ? 'active' : ''}`}
    >
      {content}
    </button>
  );
}

function groupBySection(items) {
  const map = new Map();
  for (const item of items) {
    const key = item.section || '';
    if (!map.has(key)) map.set(key, []);
    map.get(key).push(item);
  }
  return Array.from(map.entries()).map(([section, sectionItems]) => ({
    section,
    items: sectionItems,
  }));
}
