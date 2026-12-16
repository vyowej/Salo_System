import { useEffect, useMemo, useRef, useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import TopBar from '../../../components/navigation/TopBar';
import ProfileMenu from '../../../components/navigation/ProfileMenu';
import SwitchAccountModal from '../../../components/navigation/SwitchAccountModal';
import NotificationCenterPopover from '../../../components/common/NotificationCenterPopover';
import { buildProfileMenuItems, ROLE_META } from '../../../config/navigationConfig';
import { hasAdminPermission } from '../constants';
import { useAdminNotifications } from '../contexts/useAdminNotifications';
import { getNotificationRoute } from '../../../utils/notificationUtils';

export default function AdminTopbar({
  title,
  currentAdmin,
  mobileMenuOpen,
  onMenuToggle,
  onLogout,
}) {
  const navigate = useNavigate();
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

  const notifButtonRef = useRef(null);

  const canViewSupport = hasAdminPermission(currentAdmin.role, 'support', 'view');
  const canViewSettings = hasAdminPermission(currentAdmin.role, 'settings', 'view');
  const canViewAdmins = hasAdminPermission(currentAdmin.role, 'administrators', 'view');

  const initials = useMemo(() => (
    (currentAdmin.name || 'A')
      .split(/\s+/)
      .filter(Boolean)
      .map((part) => part[0])
      .slice(0, 2)
      .join('')
      .toUpperCase()
  ), [currentAdmin.name]);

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
        actions={actionsNode}
        notificationsSlot={notificationsSlot}
        showThemeToggle={false}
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
