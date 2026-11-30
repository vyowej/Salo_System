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
      <div className="sidebar-profile-head">
        <span className="sidebar-profile-avatar" aria-hidden="true">
          {avatar ? <img src={avatar} alt="" /> : initials}
        </span>
        <div className="sidebar-profile-meta">
          <strong className="sidebar-profile-name">{name}</strong>
          {email && <span className="sidebar-profile-email">{email}</span>}
        </div>
        <ThemeToggle />
      </div>
      <div className="sidebar-profile-actions">
        <Link
          to={profileHref}
          className="sidebar-profile-btn"
          onClick={onNavigate}
        >
          Profile
        </Link>
        <button
          type="button"
          className="sidebar-profile-btn"
          onClick={() => {
            onNavigate?.();
            onSwitchAccount?.();
          }}
        >
          Switch Account
        </button>
      </div>
    </div>
  );
}
