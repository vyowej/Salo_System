import { formatNotificationAge } from '../../utils/notificationUtils';
import NotificationIcon from './NotificationIcon';
import './NotificationHistoryItem.css';

export default function NotificationHistoryItem({ notification, onClick }) {
  return (
    <button
      type="button"
      className={`notification-history-item ${notification.is_read ? 'is-read' : 'is-unread'}`}
      onClick={onClick}
    >
      <span className="notification-history-icon">
        <NotificationIcon category={notification.category} />
      </span>
      <span className="notification-history-copy">
        <span className="notification-history-heading">
          {!notification.is_read && <span className="notification-history-unread-dot" aria-label="Unread" />}
          <span className="notification-history-title">
            {notification.title || notification.text || 'Notification'}
          </span>
          <time
            className="notification-history-time"
            dateTime={notification.created_at || undefined}
          >
            {formatNotificationAge(notification.created_at)}
          </time>
        </span>
        {notification.body && (
          <span className="notification-history-description">{notification.body}</span>
        )}
      </span>
    </button>
  );
}
