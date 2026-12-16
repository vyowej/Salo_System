import UiIcon from '../components/common/AppIcons';
import { useEffect, useMemo, useState } from 'react';
import { Link, NavLink, useLocation, useNavigate } from 'react-router-dom';
import { useAuth } from '../hooks/useAuth';
import { useCart } from '../hooks/useCart';
import { useLogout } from '../hooks/useLogout';
import useAddresses from '../hooks/useAddresses';
import TopBar from '../components/navigation/TopBar';
import SideBar from '../components/navigation/SideBar';
import ProfileMenu from '../components/navigation/ProfileMenu';
import SwitchAccountModal from '../components/navigation/SwitchAccountModal';
import Modal from '../components/common/Modal';
import ConfirmDialog from '../components/common/ConfirmDialog';
import BackButton from '../components/common/BackButton';
import CustomerGlobalCallListener from '../features/customer/components/CustomerGlobalCallListener';
import CustomerNotificationsMenu from '../features/customer/components/CustomerNotificationsMenu';
import {
  CUSTOMER_NAV_CONFIG,
  CUSTOMER_SIDEBAR_COLLAPSED_KEY,
} from '../components/navigation/customerNavConfig';
import { buildProfileMenuItems, ROLE_META } from '../config/navigationConfig';
import customerService from '../services/customerService';
import '../components/navigation/NavigationShell.css';
import './CustomerLayout.css';



function getInitials(name) {
  const trimmed = (name || '').trim();
  if (!trimmed) return 'C';

  const parts = trimmed.split(/\s+/).filter(Boolean);
  if (parts.length === 1) {
    return parts[0].slice(0, 2).toUpperCase();
  }

  return `${parts[0][0]}${parts[parts.length - 1][0]}`.toUpperCase();
}

function readSidebarCollapsed() {
  try {
    const stored = localStorage.getItem(CUSTOMER_SIDEBAR_COLLAPSED_KEY);
    return stored === null ? true : stored === 'true';
  } catch {
    return true;
  }
}

export default function CustomerLayout({ children, fullScreen = false }) {
  const { user } = useAuth();
  const { totalItemCount } = useCart();
  const { requestLogout, logoutDialogProps } = useLogout();
  const location = useLocation();
  const navigate = useNavigate();

  useEffect(() => {
    if (!fullScreen) return undefined;
    document.body.classList.add('customer-track-route');
    document.documentElement.classList.add('customer-track-route-active');
    return () => {
      document.body.classList.remove('customer-track-route');
      document.documentElement.classList.remove('customer-track-route-active');
    };
  }, [fullScreen]);

  const [collapsed, setCollapsed] = useState(readSidebarCollapsed);
  const [mobileOpen, setMobileOpen] = useState(false);
  const [supportOpen, setSupportOpen] = useState(false);
  const [switchAccountOpen, setSwitchAccountOpen] = useState(false);

  const [hasActiveOrder, setHasActiveOrder] = useState(false);
  const [hasReservationUpdate, setHasReservationUpdate] = useState(false);
  const [unreadNotifCount, setUnreadNotifCount] = useState(0);

  const {
    addresses: addressOptions,
    defaultAddress,
    setDefaultAddress: setDefaultAddressApi,
  } = useAddresses();
  const [searchQuery, setSearchQuery] = useState(() => new URLSearchParams(location.search).get('q') || '');
  const [recentSearches, setRecentSearches] = useState(() => customerService.getRecentSearches(user?.id));
  const [showSearchSuggestions, setShowSearchSuggestions] = useState(false);
  const [addressMenuOpen, setAddressMenuOpen] = useState(false);

  useEffect(() => {
    const nextQuery = new URLSearchParams(location.search).get('q') || '';
    setSearchQuery(nextQuery);
  }, [location.search]);

  useEffect(() => {
    setRecentSearches(customerService.getRecentSearches(user?.id));
  }, [location.pathname, user?.id]);

  useEffect(() => {
    const syncAttentionState = () => {
      const notifications = customerService.getNotifications();
      const unread = notifications.filter((item) => !item.read);
      setUnreadNotifCount(unread.length);

      const orders = customerService.getOrders();
      setHasActiveOrder(
        orders.some(
          (o) => !['Completed', 'Cancelled', 'Rejected', 'Partially Completed'].includes(o.overallStatus)
        )
      );

      const unreadReservationNote = unread.some((n) => n.type === 'reservation' || String(n.type || '').startsWith('reservation_'));
      Promise.resolve(customerService.getReservations({ tab: 'upcoming', perPage: 10 }))
        .then((res) => {
          const list = Array.isArray(res) ? res : (res?.items || []);
          const activeReservation = list.some((r) =>
            ['Pending', 'Approved', 'Confirmed', 'Arrived', 'Seated'].includes(r.status)
          );
          setHasReservationUpdate(unreadReservationNote || activeReservation);
        })
        .catch(() => {
          setHasReservationUpdate(unreadReservationNote);
        });
    };

    syncAttentionState();
    window.addEventListener('salo:notificationsUpdated', syncAttentionState);
    window.addEventListener('salo:reservationsUpdated', syncAttentionState);

    return () => {
      window.removeEventListener('salo:notificationsUpdated', syncAttentionState);
      window.removeEventListener('salo:reservationsUpdated', syncAttentionState);
    };
  }, []);

  useEffect(() => {
    if (!addressMenuOpen) return undefined;

    const handlePointerDown = (event) => {
      if (!event.target.closest('.customer-topbar-address-selector')) {
        setAddressMenuOpen(false);
      }
    };

    const handleKeyDown = (event) => {
      if (event.key === 'Escape') {
        setAddressMenuOpen(false);
      }
    };

    document.addEventListener('mousedown', handlePointerDown);
    document.addEventListener('keydown', handleKeyDown);

    return () => {
      document.removeEventListener('mousedown', handlePointerDown);
      document.removeEventListener('keydown', handleKeyDown);
    };
  }, [addressMenuOpen]);

  const toggleCollapsed = () => {
    setCollapsed((prev) => {
      const next = !prev;
      try {
        localStorage.setItem(CUSTOMER_SIDEBAR_COLLAPSED_KEY, String(next));
      } catch {
        // Ignore storage errors
      }
      return next;
    });
  };

  const navItems = useMemo(
    () =>
      CUSTOMER_NAV_CONFIG.map((item) => {
        if (item.id === 'orders') {
          return { ...item, dot: hasActiveOrder };
        }
        if (item.id === 'reservations') {
          return { ...item, dot: hasReservationUpdate };
        }
        return item;
      }),
    [hasActiveOrder, hasReservationUpdate]
  );

  const profileName = user?.name || user?.username || 'Customer';
  const profileEmail = user?.email || user?.username || '';
  const profileInitials = getInitials(profileName);

  const profileMenuItems = buildProfileMenuItems({
    profileHref: ROLE_META.customer.profileHref,
    settingsHref: ROLE_META.customer.settingsHref,
    onSwitchAccount: () => setSwitchAccountOpen(true),
    onLogout: requestLogout,
  });



  const handleSearchSubmit = (nextValue) => {
    const trimmed = String(nextValue || '').trim();
    setSearchQuery(trimmed);
    setShowSearchSuggestions(false);

    if (trimmed) {
      customerService.saveRecentSearch(trimmed, user?.id);
      setRecentSearches(customerService.getRecentSearches(user?.id));
    }

    const target = `/customer/search${trimmed ? `?q=${encodeURIComponent(trimmed)}` : ''}`;
    if (`${location.pathname}${location.search}` !== target) {
      navigate(target);
    }
  };

  const topbarSearch = (
    <div className="customer-topbar-controls">
      <div className="customer-topbar-location-group">
        <div className="customer-topbar-address-selector">
          <button
            type="button"
            className="customer-topbar-address-button"
            onClick={() => setAddressMenuOpen((value) => !value)}
            aria-expanded={addressMenuOpen}
            aria-label="Select delivery address"
          >
            <span className="customer-topbar-address-icon" aria-hidden="true">
              <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round">
                <path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0118 0z" />
                <circle cx="12" cy="10" r="3" />
              </svg>
            </span>
            <span className="customer-topbar-address-copy">
              <span className="customer-topbar-address-label">Deliver to</span>
              <span className="customer-topbar-address-value">
                {defaultAddress ? `${defaultAddress.label} · ${defaultAddress.city}` : 'Set address'}
              </span>
            </span>
          </button>

          {addressMenuOpen && (
            <div className="customer-topbar-address-menu" role="menu" aria-label="Delivery address menu">
              {addressOptions.map((address) => (
                <button
                  key={address.id}
                  type="button"
                  className={`customer-topbar-address-option ${defaultAddress?.id === address.id ? 'active' : ''}`}
                  onMouseDown={async (event) => {
                    event.preventDefault();
                    await setDefaultAddressApi(address.id);
                    setAddressMenuOpen(false);
                  }}
                >
                  <span className="customer-topbar-address-option-name">{address.label}</span>
                  <span className="customer-topbar-address-option-details">{address.city}</span>
                  {defaultAddress?.id === address.id && <span className="customer-topbar-address-selected">Selected</span>}
                </button>
              ))}

              <button
                type="button"
                className="customer-topbar-address-option"
                style={{ color: 'var(--accent)', fontWeight: 600 }}
                onMouseDown={(event) => {
                  event.preventDefault();
                  setAddressMenuOpen(false);
                  navigate('/customer/addresses');
                }}
              >
                + Add a new address
              </button>

              <button
                type="button"
                className="customer-topbar-address-option manage"
                onMouseDown={(event) => {
                  event.preventDefault();
                  setAddressMenuOpen(false);
                  navigate('/customer/addresses');
                }}
              >
                Manage saved addresses
              </button>
            </div>
          )}
        </div>
      </div>

      <button
        type="button"
        className="customer-mobile-search-trigger"
        onClick={() => navigate('/customer/search')}
        aria-label="Search restaurants, dishes, cuisines"
      >
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" aria-hidden="true">
          <circle cx="11" cy="11" r="7" />
          <path d="M20 20l-3.5-3.5" />
        </svg>
      </button>

      <div className="customer-topbar-search" role="search">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" aria-hidden="true">
          <circle cx="11" cy="11" r="7" />
          <path d="M20 20l-3.5-3.5" />
        </svg>
        <input
          type="text"
          value={searchQuery}
          onChange={(event) => {
            const nextValue = event.target.value;
            setSearchQuery(nextValue);
            setShowSearchSuggestions(Boolean(nextValue.trim()) || recentSearches.length > 0);
          }}
          onFocus={() => setShowSearchSuggestions(true)}
          onBlur={() => {
            window.setTimeout(() => setShowSearchSuggestions(false), 120);
          }}
          onKeyDown={(event) => {
            if (event.key === 'Enter') {
              handleSearchSubmit(searchQuery);
            }
          }}
          placeholder="Search restaurants, dishes, cuisines"
          aria-label="Search restaurants"
        />

        {showSearchSuggestions && recentSearches.length > 0 && (
          <div className="customer-topbar-search-suggestions" role="listbox" aria-label="Recent searches">
            {recentSearches.slice(0, 5).map((item) => (
              <button
                key={item}
                type="button"
                className="customer-topbar-search-suggestion"
                onMouseDown={(event) => {
                  event.preventDefault();
                  handleSearchSubmit(item);
                }}
              >
                <span aria-hidden="true"><UiIcon name="arrow-return" size={14} /></span>
                <span>{item}</span>
              </button>
            ))}
          </div>
        )}
      </div>
    </div>
  );

  const isPartnerRoute = [
    '/customer/partner',
    '/partner',
    '/become-a-partner',
    '/become-a-rider',
    '/business-application/status',
    '/rider-application/status',
  ].some((prefix) => location.pathname.startsWith(prefix));

  const partnerIcon = (
    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
      <path d="M3 9l2-5h14l2 5" />
      <path d="M3 9a3 3 0 006 0 3 3 0 006 0 3 3 0 006 0" />
      <path d="M5 12v7a2 2 0 002 2h10a2 2 0 002-2v-7" />
      <path d="M9 21v-5a2 2 0 012-2h2a2 2 0 012 2v5" />
    </svg>
  );

  return (
    <div className={`customer-shell navigation-shell ${fullScreen ? 'customer-track-shell' : ''}`}>
      {/* ── Sidebar ────────────────────────────────────── */}
      <div className={`customer-sidebar navigation-sidebar ${collapsed ? 'collapsed' : ''} ${mobileOpen ? 'mobile-open' : ''}`}>
        <SideBar
          items={navItems}
          collapsed={collapsed}
          onToggleCollapse={toggleCollapsed}
          mobileOpen={mobileOpen}
          onMobileClose={() => setMobileOpen(false)}
          logoHref="/customer"
          onLogout={requestLogout}
          onItemClick={(item) => {
            if (item.action === 'support') {
              setSupportOpen(true);
            }
          }}
          footer={
            !collapsed || mobileOpen ? (
              <div className="customer-sidebar-partner-links">
                <NavLink
                  to="/customer/partner"
                  className={({ isActive }) =>
                    `customer-partner-cta ${isActive || isPartnerRoute ? 'is-active' : ''}`
                  }
                  onClick={() => setMobileOpen(false)}
                >
                  <span className="customer-partner-cta__icon" aria-hidden="true">
                    {partnerIcon}
                  </span>
                  <span className="customer-partner-cta__copy">
                    <span className="customer-partner-cta__title">Partner with SALO</span>
                    <span className="customer-partner-cta__subtitle">List a restaurant or ride &amp; earn</span>
                  </span>
                  <span className="customer-partner-cta__arrow" aria-hidden="true">→</span>
                </NavLink>
              </div>
            ) : (
              <NavLink
                to="/customer/partner"
                className={({ isActive }) =>
                  `customer-partner-rail-cta ${isActive || isPartnerRoute ? 'is-active' : ''}`
                }
                aria-label="Partner with SALO — List a restaurant or ride and earn"
                title="Partner with SALO — List a restaurant or ride & earn"
              >
                {partnerIcon}
              </NavLink>
            )
          }
        />
      </div>

      {/* ── Main Area ──────────────────────────────────── */}
      <div className={`customer-main navigation-main ${collapsed ? 'sidebar-collapsed' : ''} ${fullScreen ? 'customer-track-main' : ''}`}>
        <TopBar
          mobileMenuOpen={mobileOpen}
          onMenuToggle={() => setMobileOpen((v) => !v)}
          showNotifications={false}
          headingPrefix={location.pathname.startsWith('/customer/restaurants/') ? <BackButton fallbackTo="/customer" /> : null}
          roleLabel={ROLE_META.customer.label}
          roleTone={ROLE_META.customer.tone}
          showMobileBrand={false}
          search={topbarSearch}
          profileButton={(
            <ProfileMenu
              profileName={profileName}
              profileEmail={profileEmail}
              profileInitials={profileInitials}
              profileAvatar={user?.avatar}
              roleLabel={ROLE_META.customer.label}
              roleTone={ROLE_META.customer.tone}
              menuItems={profileMenuItems}
            />
          )}
          actions={
            <>
              <Link
                to="/customer/cart"
                className="topbar-btn topbar-cart-action"
                aria-label={`Shopping cart with ${totalItemCount} items`}
                title="Multi-Cart"
                style={{ textDecoration: 'none' }}
              >
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" aria-hidden="true">
                  <path d="M6 2L3 6v14a2 2 0 002 2h14a2 2 0 002-2V6l-3-4z M3 6h18 M16 10a4 4 0 01-8 0" />
                </svg>
                {totalItemCount > 0 && (
                  <span className="topbar-cart-count">
                    {totalItemCount > 99 ? '99+' : totalItemCount}
                  </span>
                )}
              </Link>

              <span className="customer-topbar-notif-slot">
                <CustomerNotificationsMenu />
              </span>
            </>
          }
        />

        <main className={`customer-content ${fullScreen ? 'customer-content-track' : ''}`}>
          {children}
        </main>

        {!mobileOpen && (
          <nav className="customer-mobile-nav navigation-mobile-bottom-nav" aria-label="Customer mobile navigation">
            <Link
              to="/customer"
              className={`navigation-mobile-nav-item ${location.pathname === '/customer' || location.pathname.startsWith('/customer/restaurants') ? 'active' : ''}`}
              aria-current={location.pathname === '/customer' ? 'page' : undefined}
            >
              <span className="navigation-mobile-nav-icon" aria-hidden="true">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.9" strokeLinecap="round" strokeLinejoin="round">
                  <path d="M3 10.5L12 3l9 7.5V20a1.5 1.5 0 01-1.5 1.5h-15A1.5 1.5 0 013 20v-9.5z" />
                  <path d="M9.5 21.5V14h5v7.5" />
                </svg>
              </span>
              <span>Explore</span>
            </Link>

            <Link
              to="/customer/cart"
              className={`navigation-mobile-nav-item ${location.pathname === '/customer/cart' ? 'active' : ''}`}
              aria-current={location.pathname === '/customer/cart' ? 'page' : undefined}
            >
              <span className="navigation-mobile-nav-icon" aria-hidden="true">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.9" strokeLinecap="round" strokeLinejoin="round">
                  <path d="M6 2L3 6v14a2 2 0 002 2h14a2 2 0 002-2V6l-3-4z" />
                  <path d="M3 6h18" />
                  <path d="M16 10a4 4 0 01-8 0" />
                </svg>
              </span>
              {totalItemCount > 0 && (
                <span className="navigation-mobile-nav-badge" aria-label={`${totalItemCount} items in cart`}>
                  {totalItemCount > 99 ? '99+' : totalItemCount}
                </span>
              )}
              <span>Cart</span>
            </Link>

            <Link
              to="/customer/notifications"
              className={`navigation-mobile-nav-item ${location.pathname === '/customer/notifications' ? 'active' : ''}`}
              aria-current={location.pathname === '/customer/notifications' ? 'page' : undefined}
            >
              <span className="navigation-mobile-nav-icon" aria-hidden="true">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.9" strokeLinecap="round" strokeLinejoin="round">
                  <path d="M18 8A6 6 0 006 8c0 7-3 9-3 9h18s-3-2-3-9" />
                  <path d="M13.73 21a2 2 0 01-3.46 0" />
                </svg>
              </span>
              {unreadNotifCount > 0 && (
                <span className="navigation-mobile-nav-badge" aria-label={`${unreadNotifCount} unread notifications`}>
                  {unreadNotifCount > 99 ? '99+' : unreadNotifCount}
                </span>
              )}
              <span>Notification</span>
            </Link>

            <ProfileMenu
              placement="bottom-nav"
              profileName={profileName}
              profileEmail={profileEmail}
              profileInitials={profileInitials}
              profileAvatar={user?.avatar}
              roleLabel={ROLE_META.customer.label}
              roleTone={ROLE_META.customer.tone}
              menuItems={profileMenuItems}
            />
          </nav>
        )}
      </div>

      <Modal
        open={supportOpen}
        onClose={() => setSupportOpen(false)}
        title="Help & Support"
        size="sm"
      >
        <div className="customer-support-modal">
          <p className="customer-support-intro">
            Need help with an order, table reservation, or your SALO account?
          </p>
          <div className="customer-support-links">
            <Link to="/customer/orders" onClick={() => setSupportOpen(false)} className="customer-support-link">
              <span>Track or manage an order</span>
              <span aria-hidden="true">→</span>
            </Link>
            <Link to="/customer/reservations" onClick={() => setSupportOpen(false)} className="customer-support-link">
              <span>Check table reservations</span>
              <span aria-hidden="true">→</span>
            </Link>
            <Link to="/customer/settings" onClick={() => setSupportOpen(false)} className="customer-support-link">
              <span>Account &amp; security settings</span>
              <span aria-hidden="true">→</span>
            </Link>
          </div>
          <p className="customer-support-contact">
            Support email: <strong>support@salo.local</strong> · Daily 8:00 AM – 10:00 PM
          </p>
        </div>
      </Modal>

      <SwitchAccountModal
        open={switchAccountOpen}
        onClose={() => setSwitchAccountOpen(false)}
        currentRole="customer"
      />

      <ConfirmDialog {...logoutDialogProps} />
      <CustomerGlobalCallListener />
    </div>
  );
}
