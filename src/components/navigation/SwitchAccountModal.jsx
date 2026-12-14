import { useEffect, useRef } from 'react';
import { createPortal } from 'react-dom';
import { useNavigate } from 'react-router-dom';
import { useAuth } from '../../hooks/useAuth';
import { resolveUserWorkspaces } from '../../config/workspaceConfig';
import { SWITCH_ACCOUNT_COPY } from '../../config/navigationConfig';
import './SwitchAccountModal.css';

function getUserInitials(name, email) {
  const trimmed = (name || '').trim();
  if (trimmed) {
    const parts = trimmed.split(/\s+/).filter(Boolean);
    if (parts.length === 1) return parts[0].slice(0, 2).toUpperCase();
    return `${parts[0][0]}${parts[parts.length - 1][0]}`.toUpperCase();
  }
  const emailHead = (email || '').split('@')[0]?.trim();
  return emailHead ? emailHead.slice(0, 2).toUpperCase() : 'SA';
}

function WorkspaceIcon({ workspaceId }) {
  switch (workspaceId) {
    case 'restaurant':
      return (
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.9" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
          <path d="M3 9l2-5h14l2 5" />
          <path d="M3 9a3 3 0 006 0 3 3 0 006 0 3 3 0 006 0" />
          <path d="M5 12v7a2 2 0 002 2h10a2 2 0 002-2v-7" />
          <path d="M9 21v-5a2 2 0 012-2h2a2 2 0 012 2v5" />
        </svg>
      );
    case 'rider':
      return (
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.9" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
          <circle cx="5.5" cy="17.5" r="3.5" />
          <circle cx="18.5" cy="17.5" r="3.5" />
          <path d="M15 6a1 1 0 100-2 1 1 0 000 2zm-3 11.5V14l-3-3 4-3 2 3h2" />
        </svg>
      );
    case 'admin':
      return (
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.9" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
          <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z" />
          <path d="M9 12l2 2 4-4" />
        </svg>
      );
    case 'customer':
    default:
      return (
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.9" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
          <path d="M6 2L3 6v14a2 2 0 002 2h14a2 2 0 002-2V6l-3-4z" />
          <line x1="3" y1="6" x2="21" y2="6" />
          <path d="M16 10a4 4 0 01-8 0" />
        </svg>
      );
  }
}

export default function SwitchAccountModal({
  open,
  onClose,
  currentRole = null,
  onUseDifferentAccount,
}) {
  const navigate = useNavigate();
  const { user, roles, activeWorkspace, setActiveWorkspace, logout } = useAuth();
  const closeBtnRef = useRef(null);

  const workspaces = resolveUserWorkspaces(currentRole || activeWorkspace, roles.length ? roles : user?.roles);
  const displayName =
    user?.name
    || [user?.first_name, user?.last_name].filter(Boolean).join(' ')
    || user?.username
    || 'SALO Account';
  const displayEmail = user?.email || '';
  const avatarSrc = user?.avatar || user?.profile_picture || user?.avatar_url || null;
  const initials = getUserInitials(displayName, displayEmail);

  useEffect(() => {
    if (!open) return undefined;

    closeBtnRef.current?.focus();

    const handleKeyDown = (event) => {
      if (event.key === 'Escape') {
        onClose();
      }
    };

    document.addEventListener('keydown', handleKeyDown);
    return () => document.removeEventListener('keydown', handleKeyDown);
  }, [open, onClose]);

  if (!open) return null;

  const handleSelectWorkspace = (workspace) => {
    if (workspace.isCurrent) return;
    setActiveWorkspace?.(workspace.authRole);
    onClose();
    navigate(workspace.homeHref);
  };

  const handleDifferentAccount = async () => {
    onClose();
    if (onUseDifferentAccount) {
      await onUseDifferentAccount();
      return;
    }
    await logout();
    navigate('/login', { replace: true, state: null });
  };

  return createPortal(
    <div
      className="switch-account-backdrop"
      role="presentation"
      onMouseDown={(event) => {
        if (event.target === event.currentTarget) onClose();
      }}
    >
      <div
        className="switch-account-dialog"
        role="dialog"
        aria-modal="true"
        aria-labelledby="switch-account-title"
      >
        <div className="switch-account-sheet-handle" aria-hidden="true" />

        <div className="switch-account-header">
          <div className="switch-account-header-top">
            <div>
              <h2 id="switch-account-title" className="switch-account-title">
                {SWITCH_ACCOUNT_COPY.title}
              </h2>
              <p className="switch-account-subtitle">{SWITCH_ACCOUNT_COPY.subtitle}</p>
            </div>
            <button
              ref={closeBtnRef}
              type="button"
              className="switch-account-close"
              onClick={onClose}
              aria-label="Close Switch Account dialog"
            >
              <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" aria-hidden="true">
                <line x1="18" y1="6" x2="6" y2="18" />
                <line x1="6" y1="6" x2="18" y2="18" />
              </svg>
            </button>
          </div>

          <div className="switch-account-identity">
            <span className="switch-account-avatar" aria-hidden="true">
              {avatarSrc ? <img src={avatarSrc} alt="" /> : initials}
            </span>
            <div className="switch-account-identity-meta">
              <strong className="switch-account-identity-name">{displayName}</strong>
              <span className="switch-account-identity-sub">
                {displayEmail && <span className="switch-account-identity-email">{displayEmail}</span>}
                <span className="switch-account-signed-in">
                  <span className="switch-account-status-dot" aria-hidden="true" />
                  Signed in
                </span>
              </span>
            </div>
          </div>
        </div>

        <div className="switch-account-body">
          <section className="switch-account-section" aria-label={SWITCH_ACCOUNT_COPY.workspacesHeading}>
            <div className="switch-account-section-head">
              <h3 className="switch-account-section-label">{SWITCH_ACCOUNT_COPY.workspacesHeading}</h3>
              <span className="switch-account-section-count">{workspaces.length}</span>
            </div>
            <div className="switch-account-list">
              {workspaces.map((workspace) => (
                <button
                  key={workspace.id}
                  type="button"
                  className={`switch-account-item ${workspace.isCurrent ? 'is-current' : ''}`}
                  disabled={workspace.isCurrent}
                  onClick={() => handleSelectWorkspace(workspace)}
                >
                  <span className={`switch-account-icon switch-account-icon--${workspace.badgeTone || 'orange'}`}>
                    <WorkspaceIcon workspaceId={workspace.id} />
                  </span>
                  <span className="switch-account-item-main">
                    <span className="switch-account-item-title">{workspace.label}</span>
                    <span className="switch-account-item-desc">{workspace.description}</span>
                  </span>
                  {workspace.isCurrent ? (
                    <span className="switch-account-current-pill">
                      <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2.8" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
                        <polyline points="20 6 9 17 4 12" />
                      </svg>
                      {SWITCH_ACCOUNT_COPY.currentBadge}
                    </span>
                  ) : (
                    <span className="switch-account-arrow" aria-hidden="true">→</span>
                  )}
                </button>
              ))}
            </div>
          </section>

          <section className="switch-account-section" aria-label={SWITCH_ACCOUNT_COPY.otherHeading}>
            <h3 className="switch-account-section-label">{SWITCH_ACCOUNT_COPY.otherHeading}</h3>
            <button
              type="button"
              className="switch-account-item switch-account-item--different"
              onClick={handleDifferentAccount}
            >
              <span className="switch-account-icon switch-account-icon--neutral">
                <svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.9" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
                  <path d="M16 3h5v5" />
                  <path d="M4 20L21 3" />
                  <path d="M21 16v5h-5" />
                  <path d="M15 15l6 6" />
                  <path d="M4 4l5 5" />
                </svg>
              </span>
              <span className="switch-account-item-main">
                <span className="switch-account-item-title">{SWITCH_ACCOUNT_COPY.useDifferentLabel}</span>
                <span className="switch-account-item-desc">{SWITCH_ACCOUNT_COPY.useDifferentHint}</span>
              </span>
              <span className="switch-account-arrow" aria-hidden="true">→</span>
            </button>
          </section>
        </div>
      </div>
    </div>,
    document.body
  );
}
