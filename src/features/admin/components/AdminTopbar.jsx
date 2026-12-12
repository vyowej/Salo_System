import { useEffect, useMemo, useRef, useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import TopBar from '../../../components/navigation/TopBar';
import ProfileMenu from '../../../components/navigation/ProfileMenu';
import SwitchAccountModal from '../../../components/navigation/SwitchAccountModal';
import NotificationCenterPopover from '../../../components/common/NotificationCenterPopover';
import { buildProfileMenuItems, ROLE_META } from '../../../config/navigationConfig';
import { hasAdminPermission } from '../constants';
import { useAdminNotifications } from '../contexts/useAdminNotifications';
import { useAdminSearch } from '../contexts/useAdminSearch';
import { getNotificationRoute } from '../../../utils/notificationUtils';

export default function AdminTopbar({
  title,
  currentAdmin,
  mobileMenuOpen,
  onMenuToggle,
  onLogout,
}) {
  const navigate = useNavigate();
  const { rawQuery, setQuery, clearQuery, config } = useAdminSearch();
  const {
    notifications,
    unreadCount,
    loading,
    error,
    markingAll,
    refresh,
    markAsRead,
    markAllAsRead,
  } = useAdminNotifications();

  const [notifOpen, setNotifOpen] = useState(false);
  const [switchAccountOpen, setSwitchAccountOpen] = useState(false);

  const searchInputRef = useRef(null);
  const notifButtonRef = useRef(null);

  const searchDisabled = !config || Boolean(config.disabled);
  const searchPlaceholder = searchDisabled
    ? 'Search is not available on this page'
    : (config.placeholder || 'Search records');

  const canViewSupport = hasAdminPermission(currentAdmin.role, 'support', 'view');
  const canViewSettings = hasAdminPermission(currentAdmin.role, 'settings', 'view');
  const canViewAdmins = hasAdminPermission(currentAdmin.role, 'administrators', 'view');

  const initials = useMemo(() => (
    (currentAdmin.name || 'A')
      .split(/\s+/)
      .map((part) => part[0])
      .slice(0, 2)
      .join('')
      .toUpperCase()
  ), [currentAdmin.name]);

  useEffect(() => {
    const handleKeyDown = (event) => {
      if (event.key !== '/' || event.ctrlKey || event.metaKey || event.altKey) return;
      const target = event.target;
      const tag = target?.tagName?.toLowerCase();
      if (tag === 'input' || tag === 'textarea' || tag === 'select' || target?.isContentEditable) {
        return;
      }
      if (!searchDisabled && searchInputRef.current) {
        event.preventDefault();
        searchInputRef.current.focus();
      }
    };
    document.addEventListener('keydown', handleKeyDown);
    return () => document.removeEventListener('keydown', handleKeyDown);
  }, [searchDisabled]);

  useEffect(() => {
    if (!notifOpen) return undefined;

    refresh();
  }, [notifOpen, refresh]);

  const profileDestination = canViewAdmins && currentAdmin.id && !String(currentAdmin.id).startsWith('session-')
    ? `/admin/administrators/${currentAdmin.id}`
    : (canViewSettings ? '/admin/settings' : '/admin');

  const profileMenuItems = buildProfileMenuItems({
    profileHref: profileDestination,
    settingsHref: ROLE_META.admin.settingsHref,
    canViewSettings,
    onSwitchAccount: () => setSwitchAccountOpen(true),
    onLogout,
  });

  const searchNode = (
    <div className="admin-topbar__search">
      <div className={`admin-search-box ${searchDisabled ? 'is-disabled' : ''}`}>
        <svg className="admin-search-box__icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" aria-hidden="true">
          <circle cx="11" cy="11" r="8" />
          <path d="M21 21l-4.35-4.35" />
        </svg>
        {!searchDisabled && config?.scopeLabel && (
          <span className="admin-search-box__scope" aria-hidden="true">
            Searching in {config.scopeLabel}
          </span>
        )}
        <input
          ref={searchInputRef}
          type="search"
          className="admin-search-box__input"
          value={rawQuery}
          disabled={searchDisabled}
          placeholder={searchPlaceholder}
          aria-label={searchDisabled ? 'Search unavailable on this page' : `Searching in ${config?.scopeLabel || 'current page'}: ${searchPlaceholder}`}
          onChange={(event) => setQuery(event.target.value)}
        />
        {!searchDisabled && rawQuery && (
          <button
            type="button"
            className="admin-search-box__clear"
            onClick={() => {
              clearQuery();
              searchInputRef.current?.focus();
            }}
            aria-label="Clear search"
          >
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" aria-hidden="true">
              <line x1="18" y1="6" x2="6" y2="18" />
              <line x1="6" y1="6" x2="18" y2="18" />
            </svg>
          </button>
        )}
      </div>
    </div>
  );

  const notificationsSlot = (
    <>
      <button
        ref={notifButtonRef}
        type="button"
        className="topbar-btn"
        aria-label={`Notifications${unreadCount > 0 ? ` (${unreadCount} unread)` : ''}`}
        aria-expanded={notifOpen}
        aria-haspopup="dialog"
        onClick={() => setNotifOpen((prev) => !prev)}
      >
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.75" aria-hidden="true">
          <path d="M18 8A6 6 0 006 8c0 7-3 9-3 9h18s-3-2-3-9" />
          <path d="M13.73 21a2 2 0 01-3.46 0" />
        </svg>
        {unreadCount > 0 && (
          <span className="topbar-notification-dot" aria-hidden="true">
            {unreadCount > 9 ? '9+' : unreadCount}
          </span>
        )}
      </button>

      <NotificationCenterPopover
        open={notifOpen}
        onClose={() => setNotifOpen(false)}
        anchorRef={notifButtonRef}
        label="Admin notifications"
        items={notifications}
        unreadCount={unreadCount}
        loading={loading}
        error={error}
        markingAll={markingAll}
        onRetry={refresh}
        onMarkAllAsRead={markAllAsRead}
        onItemClick={async (item) => {
          setNotifOpen(false);
          if (!item.is_read) {
            try {
              await markAsRead(item.id);
            } catch {
              // Proceed with navigation if marking the notification read fails.
            }
          }
          navigate(getNotificationRoute(item));
        }}
        onViewAll={() => {
          setNotifOpen(false);
          navigate('/admin/notifications');
        }}
        emptyMessage="No notifications right now."
      />
    </>
  );

  const actionsNode = (
    <>
      {canViewSupport && (
        <Link
          to="/admin/support"
          className="topbar-btn"
          aria-label="Help and Support"
          title="Support and Complaints"
        >
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.9" aria-hidden="true">
            <circle cx="12" cy="12" r="10" />
            <path d="M9.09 9a3 3 0 015.83 1c0 2-3 3-3 3" />
            <line x1="12" y1="17" x2="12.01" y2="17" />
          </svg>
        </Link>
      )}
    </>
  );

  return (
    <>
      <TopBar
        title={title}
        mobileMenuOpen={mobileMenuOpen}
        onMenuToggle={onMenuToggle}
        roleLabel={ROLE_META.admin.label}
        roleTone={ROLE_META.admin.tone}
        search={searchNode}
        actions={actionsNode}
        notificationsSlot={notificationsSlot}
        showThemeToggle
        showMobileBrand={false}
        profileButton={(
          <ProfileMenu
            profileName={currentAdmin.name}
            profileEmail={currentAdmin.email}
            profileInitials={initials}
            roleLabel={currentAdmin.role || ROLE_META.admin.label}
            roleTone={ROLE_META.admin.tone}
            menuItems={profileMenuItems}
          />
        )}
      />

      <SwitchAccountModal
        open={switchAccountOpen}
        onClose={() => setSwitchAccountOpen(false)}
        currentRole="admin"
      />
    </>
  );
}
