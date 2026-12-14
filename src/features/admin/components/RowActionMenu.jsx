import { useEffect, useRef, useState } from 'react';
import { createPortal } from 'react-dom';
import { Link } from 'react-router-dom';
import './AdminComponents.css';

export default function RowActionMenu({
  primaryAction = null,
  items = [],
  ariaLabel = 'Row actions',
}) {
  const [open, setOpen] = useState(false);
  const [coords, setCoords] = useState({ top: 0, right: 0, openUp: false });
  const triggerRef = useRef(null);
  const menuRef = useRef(null);

  const visibleItems = items.filter(Boolean);

  useEffect(() => {
    if (!open) return undefined;

    const updatePosition = () => {
      const el = triggerRef.current;
      if (!el) return;
      const rect = el.getBoundingClientRect();
      const estimatedHeight = visibleItems.length * 38 + 16;
      const spaceBelow = window.innerHeight - rect.bottom;
      const openUp = spaceBelow < estimatedHeight && rect.top > spaceBelow;
      setCoords({
        top: openUp ? undefined : Math.round(rect.bottom + 4),
        bottom: openUp ? Math.round(window.innerHeight - rect.top + 4) : undefined,
        right: Math.max(8, Math.round(window.innerWidth - rect.right)),
        openUp,
      });
    };

    updatePosition();

    const handlePointerDown = (event) => {
      if (
        triggerRef.current?.contains(event.target)
        || menuRef.current?.contains(event.target)
      ) {
        return;
      }
      setOpen(false);
    };

    const handleKeyDown = (event) => {
      if (event.key === 'Escape') {
        setOpen(false);
        triggerRef.current?.focus();
      }
    };

    const handleViewportChange = () => setOpen(false);

    document.addEventListener('mousedown', handlePointerDown);
    document.addEventListener('keydown', handleKeyDown);
    window.addEventListener('scroll', handleViewportChange, true);
    window.addEventListener('resize', handleViewportChange);

    return () => {
      document.removeEventListener('mousedown', handlePointerDown);
      document.removeEventListener('keydown', handleKeyDown);
      window.removeEventListener('scroll', handleViewportChange, true);
      window.removeEventListener('resize', handleViewportChange);
    };
  }, [open, visibleItems.length]);

  const primaryClass = primaryAction?.tone === 'accent'
    ? 'admin-row-action-btn admin-row-action-btn--accent'
    : primaryAction?.tone === 'danger'
      ? 'admin-row-action-btn admin-row-action-btn--danger'
      : 'admin-row-action-btn';

  return (
    <div className="admin-row-actions">
      {primaryAction && (
        primaryAction.to ? (
          <Link to={primaryAction.to} className={primaryClass}>
            {primaryAction.label}
          </Link>
        ) : (
          <button
            type="button"
            className={primaryClass}
            disabled={primaryAction.disabled}
            onClick={primaryAction.onClick}
          >
            {primaryAction.label}
          </button>
        )
      )}

      {visibleItems.length > 0 && (
        <>
          <button
            ref={triggerRef}
            type="button"
            className={`admin-row-action-kebab${open ? ' is-open' : ''}`}
            aria-label={ariaLabel}
            aria-haspopup="menu"
            aria-expanded={open}
            onClick={() => setOpen((prev) => !prev)}
          >
            <svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
              <circle cx="12" cy="5" r="2" />
              <circle cx="12" cy="12" r="2" />
              <circle cx="12" cy="19" r="2" />
            </svg>
          </button>

          {open && createPortal(
            <div
              ref={menuRef}
              role="menu"
              aria-label={ariaLabel}
              className="admin-row-action-menu"
              style={{
                position: 'fixed',
                top: coords.top,
                bottom: coords.bottom,
                right: coords.right,
              }}
            >
              {visibleItems.map((item, index) => {
                const itemClass = [
                  'admin-row-action-menu__item',
                  item.tone === 'danger' ? 'is-danger' : '',
                  item.tone === 'accent' ? 'is-accent' : '',
                  item.dividerBefore && index > 0 ? 'has-divider' : '',
                ].filter(Boolean).join(' ');

                if (item.to) {
                  return (
                    <Link
                      key={item.key || item.label}
                      to={item.to}
                      role="menuitem"
                      className={itemClass}
                      onClick={() => setOpen(false)}
                    >
                      {item.label}
                    </Link>
                  );
                }

                return (
                  <button
                    key={item.key || item.label}
                    type="button"
                    role="menuitem"
                    className={itemClass}
                    disabled={item.disabled}
                    onClick={() => {
                      setOpen(false);
                      item.onClick?.();
                    }}
                  >
                    {item.label}
                  </button>
                );
              })}
            </div>,
            document.body,
          )}
        </>
      )}
    </div>
  );
}
