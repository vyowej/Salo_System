import { useState } from 'react';
import { Link, useLocation } from 'react-router-dom';
import { useLogout } from '../hooks/useLogout';
import ConfirmDialog from '../components/common/ConfirmDialog';
import { AdminToastViewport } from '../features/admin/components/Modal';
import AdminSidebar from '../features/admin/components/AdminSidebar';
import AdminTopbar from '../features/admin/components/AdminTopbar';
import SwitchAccountModal from '../components/navigation/SwitchAccountModal';
import { resolveTopbarTitle } from '../config/navigationConfig';
import { getAdminNavItems } from '../features/admin/constants';
import useAdminSession from '../features/admin/contexts/useAdminSession';
import { useAdminNotifications } from '../features/admin/contexts/useAdminNotifications';
import { markAllNotificationsRead } from '../services/notificationService';
import '../components/navigation/NavigationShell.css';
import './AdminLayout.css';

function resolveAdminPageTitle(pathname, navItems) {
  if (pathname === '/admin/settings/security') return 'Security and Sessions';
  if (pathname.startsWith('/admin/orders/disputes')) return 'Disputes';
  if (pathname.startsWith('/admin/orders/')) return 'Order Details';
  if (pathname.startsWith('/admin/reservations/')) return 'Reservation Details';
  if (pathname.startsWith('/admin/accounts/')) return 'Account Details';
  if (pathname.startsWith('/admin/administrators/')) return 'Administrator Details';
  if (pathname.startsWith('/admin/restaurants/')) return 'Restaurant Details';
  if (pathname.startsWith('/admin/riders/')) return 'Rider Details';
  const matched = navItems.find((item) => (
    item.href === '/admin'
      ? pathname === item.href
      : pathname === item.href || pathname.startsWith(`${item.href}/`)
  ));
  return matched?.label || resolveTopbarTitle(pathname) || 'Admin';
}

function AdminMobileIcon({ id }) {
  const props = {
    width: 20,
    height: 20,
    viewBox: '0 0 24 24',
    fill: 'none',
    stroke: 'currentColor',
    strokeWidth: 1.9,
    strokeLinecap: 'round',
    strokeLinejoin: 'round',
    'aria-hidden': 'true',
  };

  switch (id) {
    case 'applications':
      return (
        <svg {...props}>
          <path d="M14 2H6a2 2 0 00-2 2v16a2 2 0 002 2h12a2 2 0 002-2V8z" />
          <polyline points="14 2 14 8 20 8" />
          <line x1="9" y1="13" x2="15" y2="13" />
          <line x1="9" y1="17" x2="13" y2="17" />
        </svg>
      );
    case 'orders':
      return (
        <svg {...props}>
          <path d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2" />
          <rect x="9" y="3" width="6" height="4" rx="1" />
          <path d="M9 12h6M9 16h4" />
        </svg>
      );
    case 'accounts':
      return (
        <svg {...props}>
          <path d="M17 21v-2a4 4 0 00-4-4H5a4 4 0 00-4 4v2" />
          <circle cx="9" cy="7" r="4" />
          <path d="M23 21v-2a4 4 0 00-3-3.87M16 3.13a4 4 0 010 7.75" />
        </svg>
      );
    case 'restaurants':
      return (
        <svg {...props}>
          <path d="M3 9l2-5h14l2 5" />
          <path d="M3 9a3 3 0 006 0 3 3 0 006 0 3 3 0 006 0" />
          <path d="M5 12v7a2 2 0 002 2h10a2 2 0 002-2v-7" />
        </svg>
      );
    case 'riders':
      return (
        <svg {...props}>
          <circle cx="5.5" cy="17.5" r="3.5" />
          <circle cx="18.5" cy="17.5" r="3.5" />
          <path d="M15 6a1 1 0 100-2 1 1 0 000 2zm-3 11.5V14l-3-3 4-3 2 3h2" />
        </svg>
      );
    case 'dashboard':
    default:
      return (
        <svg {...props}>
          <path d="M3 10.5L12 3l9 7.5V20a1.5 1.5 0 01-1.5 1.5h-15A1.5 1.5 0 013 20v-9.5z" />
          <path d="M9.5 21.5V14h5v7.5" />
        </svg>
      );
  }
}

export default function AdminLayout({ children }) {
  const { currentAdmin } = useAdminSession();
  const {
    pendingApplicationsCount,
    workspaceDestinationCounts = {},
  } = useAdminNotifications();
  const { requestLogout, logoutDialogProps } = useLogout();
  const location = useLocation();

  const [collapsed, setCollapsed] = useState(() => {
    try {
      const stored = localStorage.getItem('salo_admin_sidebar_collapsed');
      return stored === null ? false : stored === 'true';
    } catch {
      return false;
    }
  });
  const [mobileOpen, setMobileOpen] = useState(false);
  const [switchAccountOpen, setSwitchAccountOpen] = useState(false);

  const toggleCollapsed = () => {
    setCollapsed((prev) => {
      const next = !prev;
      try {
        localStorage.setItem('salo_admin_sidebar_collapsed', String(next));
      } catch {
        // Ignore storage errors
      }
      return next;
    });
  };

  const navItems = getAdminNavItems(currentAdmin.role);
  const markMenuNotificationsRead = (destination) => {
    markAllNotificationsRead({ workspace: 'admin', destination }).catch((error) => {
      console.error(`Unable to mark admin ${destination} notifications as read.`, error);
    });
  };
  const activeItem = navItems.find((item) => (
    item.href === '/admin'
      ? location.pathname === item.href
      : location.pathname === item.href || location.pathname.startsWith(`${item.href}/`)
  ))?.id || 'dashboard';
  const topBarTitle = resolveAdminPageTitle(location.pathname, navItems);

  return (
    <div className="admin-shell navigation-shell">
      <AdminSidebar
        role={currentAdmin.role}
        activeId={activeItem}
        collapsed={collapsed}
        onToggleCollapse={toggleCollapsed}
        mobileOpen={mobileOpen}
        onMobileClose={() => setMobileOpen(false)}
        onLogout={requestLogout}
        onItemClick={(item) => {
          if (['applications', 'orders', 'reservations'].includes(item.id)) {
            markMenuNotificationsRead(item.id);
          }
        }}
      />

      <div className={`admin-main navigation-main ${collapsed ? 'sidebar-collapsed' : ''}`}>
        <AdminTopbar
          title={topBarTitle}
          currentAdmin={currentAdmin}
          mobileMenuOpen={mobileOpen}
          onMenuToggle={() => setMobileOpen((value) => !value)}
          onLogout={requestLogout}
        />
        <main className="admin-content">{children}</main>

        {!mobileOpen && (() => {
          const preferredIds = ['dashboard', 'applications', 'orders', 'accounts'];
          const primaryMobileItems = preferredIds
            .map((id) => navItems.find((item) => item.id === id))
            .filter(Boolean)
            .map((item) => ({
              ...item,
              badge: item.id === 'applications'
                ? (pendingApplicationsCount || workspaceDestinationCounts.applications || 0)
                : (workspaceDestinationCounts[item.id] || 0),
              badgeLabel: item.id === 'applications' && pendingApplicationsCount > 0
                ? 'pending applications'
                : 'unread notifications',
            }));
          const primaryIds = new Set(primaryMobileItems.map((item) => item.id));
          const isSecondaryActive = Boolean(activeItem && !primaryIds.has(activeItem));

          return (
            <nav className="admin-mobile-nav navigation-mobile-bottom-nav" aria-label="Admin mobile navigation">
              {primaryMobileItems.map((item) => {
                const isActive = activeItem === item.id;
                return (
                  <Link
                    key={item.id}
                    to={item.href}
                    className={`navigation-mobile-nav-item ${isActive ? 'active' : ''}`}
                    aria-current={isActive ? 'page' : undefined}
                    onClick={() => {
                      if (['applications', 'orders'].includes(item.id)) {
                        markMenuNotificationsRead(item.id);
                      }
                    }}
                  >
                    <span className="navigation-mobile-nav-icon" aria-hidden="true">
                      <AdminMobileIcon id={item.id} />
                    </span>
                    {item.badge > 0 && (
                      <span className="navigation-mobile-nav-badge" aria-label={`${item.badge} ${item.badgeLabel}`}>
                        {item.badge > 99 ? '99+' : item.badge}
                      </span>
                    )}
                    <span>{item.label}</span>
                  </Link>
                );
              })}

              <button
                type="button"
                className={`navigation-mobile-nav-item ${isSecondaryActive ? 'active' : ''}`}
                aria-label="Open full admin navigation"
                onClick={() => setMobileOpen(true)}
              >
                <span className="navigation-mobile-nav-icon" aria-hidden="true">
                  <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round">
                    <circle cx="5" cy="12" r="1.5" fill="currentColor" stroke="none" />
                    <circle cx="12" cy="12" r="1.5" fill="currentColor" stroke="none" />
                    <circle cx="19" cy="12" r="1.5" fill="currentColor" stroke="none" />
                  </svg>
                </span>
                <span>More</span>
              </button>
            </nav>
          );
        })()}
      </div>
      <ConfirmDialog {...logoutDialogProps} />
      <SwitchAccountModal
        open={switchAccountOpen}
        onClose={() => setSwitchAccountOpen(false)}
        currentRole="admin"
      />
      <AdminToastViewport />
    </div>
  );
}
