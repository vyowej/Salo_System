import { useEffect, useRef, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import NotificationCenterPopover from '../../../components/common/NotificationCenterPopover';
import { useWorkspaceNotifications } from '../../../hooks/useWorkspaceNotifications';
import { useRestaurantAccess } from '../access/useRestaurantAccess';
import { getNotificationRoute, resolveNotificationRestaurantId } from '../../../utils/notificationUtils';

export default function OwnerNotificationsMenu({ onUnreadCountsChange }) {
  const navigate = useNavigate();
  const access = useRestaurantAccess();
  const bellRef = useRef(null);
  const [open, setOpen] = useState(false);

  const {
    items,
    workspaceUnreadCount,
    workspaceDestinationCounts,
    loading,
    error,
    markingAll,
    refresh,
    markAsRead,
    markAllAsRead,
  } = useWorkspaceNotifications({
    workspace: 'restaurant',
    perPage: 8,
    fetchList: open,
    pollIntervalMs: 30000,
  });

  useEffect(() => {
    onUnreadCountsChange?.(workspaceDestinationCounts);
  }, [onUnreadCountsChange, workspaceDestinationCounts]);

  const latestEight = items.slice(0, 8);

  const handleItemClick = async (item) => {
    setOpen(false);
    if (!item.is_read) {
      try {
        await markAsRead(item.id);
      } catch {
        // Proceed with navigation even if mark-read fails transiently.
      }
    }
    const targetRestaurantId = resolveNotificationRestaurantId(item, access.restaurants);
    if (targetRestaurantId && targetRestaurantId !== access.selectedRestaurantId) {
      try {
        access.selectRestaurant(targetRestaurantId);
      } catch {
        // Ignore if branch is not accessible
      }
    }
    navigate(getNotificationRoute(item));
  };

  return (
    <>
      <button
        ref={bellRef}
        type="button"
        className="topbar-btn"
        aria-label={`Notifications${workspaceUnreadCount ? ` (${workspaceUnreadCount} unread)` : ''}`}
        aria-haspopup="dialog"
        aria-expanded={open}
        title="Notifications"
        onClick={() => setOpen((prev) => !prev)}
      >
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.75" aria-hidden="true">
          <path d="M18 8A6 6 0 006 8c0 7-3 9-3 9h18s-3-2-3-9" />
          <path d="M13.73 21a2 2 0 01-3.46 0" />
        </svg>
        {workspaceUnreadCount > 0 && (
          <span className="topbar-notification-dot" aria-hidden="true">
            {workspaceUnreadCount > 9 ? '9+' : workspaceUnreadCount}
          </span>
        )}
      </button>

      <NotificationCenterPopover
        open={open}
        onClose={() => setOpen(false)}
        anchorRef={bellRef}
        label="Restaurant notifications"
        items={latestEight}
        unreadCount={workspaceUnreadCount}
        loading={loading}
        error={error}
        markingAll={markingAll}
        onRetry={refresh}
        onMarkAllAsRead={markAllAsRead}
        onItemClick={handleItemClick}
        onViewAll={() => {
          setOpen(false);
          navigate('/owner/notifications');
        }}
      />
    </>
  );
}
