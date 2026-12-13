import { Link } from 'react-router-dom';
import ThemeToggle from './ThemeToggle';
import './SidebarProfileCard.css';

export default function SidebarProfileCard({
  name,
  email,
  initials,
  avatar,
  profileHref,
  onNavigate,
  onSwitchAccount,
}) {
  return (
    <div className="sidebar-profile-card">
      <Link
        to={profileHref}
        className="sidebar-profile-link"
        onClick={onNavigate}
        title="View profile"
      >
        <span className="sidebar-profile-avatar" aria-hidden="true">
          {avatar ? <img src={avatar} alt="" /> : initials}
        </span>
        <div className="sidebar-profile-meta">
          <strong className="sidebar-profile-name">{name}</strong>
          {email && <span className="sidebar-profile-email">{email}</span>}
        </div>
      </Link>
      <div className="sidebar-profile-utils">
        {onSwitchAccount && (
          <button
            type="button"
            className="sidebar-profile-icon-btn"
            onClick={() => {
              onNavigate?.();
              onSwitchAccount();
            }}
            aria-label="Switch account"
            title="Switch account"
          >
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.9" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
              <path d="M16 3l4 4-4 4" />
              <path d="M20 7H4" />
              <path d="M8 21l-4-4 4-4" />
              <path d="M4 17h16" />
            </svg>
          </button>
        )}
        <ThemeToggle />
      </div>
    </div>
  );
}
