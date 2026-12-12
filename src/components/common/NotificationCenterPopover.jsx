import { useEffect, useId, useState } from 'react';
import Popover from './Popover';
import NotificationIcon from './NotificationIcon';
import {
  formatNotificationAge,
  getNotificationPeriodManila,
} from '../../utils/notificationUtils';
import './NotificationCenterPopover.css';

const periods = ['Today', 'This Week', 'Earlier'];

export default function NotificationCenterPopover({
  open,
  onClose,
  anchorRef,
  label = 'Notifications',
  items = [],
  unreadCount = 0,
  loading = false,
  error = null,
  markingAll = false,
  onRetry,
  onMarkAllAsRead,
  onItemClick,
  onViewAll,
  emptyMessage = "You're all caught up",
}) {
  const [selectedPeriod, setSelectedPeriod] = useState(null);
  const panelId = useId();
  const latestItems = items.slice(0, 8);
  const defaultPeriod = periods.find((period) =>
    latestItems.some((item) => getNotificationPeriodManila(item.created_at || item.time) === period)
  ) || 'Today';
  const activePeriod = selectedPeriod || defaultPeriod;
  const periodItems = latestItems.filter(
    (item) => getNotificationPeriodManila(item.created_at || item.time) === activePeriod
  );

  useEffect(() => {
    if (open) setSelectedPeriod(null);
  }, [open]);

  return (
    <Popover
      open={open}
      onClose={onClose}
      anchorRef={anchorRef}
      label={label}
      width={420}
      className="notification-center-popover"
      header={(
        <div className="notification-center-header">
          <h2 className="notification-center-title">Notifications</h2>
          <div className="notification-center-header-actions">
            {unreadCount > 0 && (
              <button
                type="button"
                className="notification-center-mark-all"
                disabled={markingAll}
                onClick={onMarkAllAsRead}
              >
                {markingAll ? 'Marking…' : 'Mark all as read'}
              </button>
            )}
            <button type="button" className="notification-center-see-all" onClick={onViewAll}>
              See all
            </button>
          </div>
        </div>
      )}
    >
      <div className="notification-center-tabs" role="tablist" aria-label="Notification timeframe">
        {periods.map((period) => (
          <button
            key={period}
            id={`${panelId}-${period.replace(/\s+/g, '-').toLowerCase()}-tab`}
            type="button"
            role="tab"
            aria-selected={activePeriod === period}
            aria-controls={`${panelId}-panel`}
            className={`notification-center-tab ${activePeriod === period ? 'is-active' : ''}`}
            onClick={() => setSelectedPeriod(period)}
          >
            {period}
          </button>
        ))}
      </div>

      <div
        id={`${panelId}-panel`}
        className="notification-center-results"
        role="tabpanel"
        aria-labelledby={`${panelId}-${activePeriod.replace(/\s+/g, '-').toLowerCase()}-tab`}
      >
        {loading && latestItems.length === 0 ? (
          <p className="notification-center-state">Loading notifications…</p>
        ) : error ? (
          <div className="notification-center-state">
            <p>{error.message || 'Unable to load notifications.'}</p>
            <button type="button" className="notification-center-retry" onClick={onRetry}>
              Retry
            </button>
          </div>
        ) : latestItems.length === 0 ? (
          <p className="notification-center-state">{emptyMessage}</p>
        ) : periodItems.length === 0 ? (
          <p className="notification-center-state">No notifications in this period.</p>
        ) : (
          <div className="notification-center-list">
            {periodItems.map((item) => (
              <button
                key={item.id}
                type="button"
                className={`notification-center-item ${item.is_read ? 'is-read' : ''}`}
                onClick={() => onItemClick(item)}
              >
                <span className="notification-center-icon">
                  <NotificationIcon category={item.category} />
                </span>
                <span className="notification-center-copy">
                  <span className="notification-center-item-heading">
                    {!item.is_read && <span className="notification-center-unread-dot" aria-label="Unread" />}
                    <span className="notification-center-item-title">{item.title || item.text || 'Notification'}</span>
                    <time className="notification-center-time" dateTime={item.created_at || item.time || undefined}>
                      {formatNotificationAge(item.created_at || item.time)}
                    </time>
                  </span>
                  {item.body && <span className="notification-center-description">{item.body}</span>}
                </span>
              </button>
            ))}
          </div>
        )}
      </div>
    </Popover>
  );
}
