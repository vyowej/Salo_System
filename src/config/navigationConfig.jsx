/**
 * Shared navigation, topbar, and profile dropdown configuration across all four roles.
 */

import { SettingsGearIcon } from './SettingsGearIcon';

const MENU_ICON_PROPS = {
  width: 16,
  height: 16,
  viewBox: '0 0 24 24',
  fill: 'none',
  stroke: 'currentColor',
  strokeWidth: 1.9,
  strokeLinecap: 'round',
  strokeLinejoin: 'round',
  'aria-hidden': 'true',
};

const mkMenuIcon = (path) => (
  <svg {...MENU_ICON_PROPS}>
    <path d={path} />
  </svg>
);

export const ROLE_META = {
  customer: {
    label: 'Customer',
    tone: 'orange',
    homeHref: '/customer',
    profileHref: '/customer/profile',
    settingsHref: '/customer/settings',
  },
  restaurant: {
    label: 'Restaurant',
    tone: 'gold',
    homeHref: '/owner',
    profileHref: '/owner/profile',
    settingsHref: '/owner/settings',
  },
  rider: {
    label: 'Rider',
    tone: 'green',
    homeHref: '/rider',
    profileHref: '/rider/profile',
    settingsHref: '/rider/settings',
  },
  admin: {
    label: 'Admin',
    tone: 'brown',
    homeHref: '/admin',
    profileHref: '/admin/settings',
    settingsHref: '/admin/settings',
  },
};

export const TOPBAR_PAGE_TITLES = {
  '/customer': 'Explore & Feed',
  '/customer/restaurants': 'All Restaurants',
  '/customer/search': 'Search',
  '/customer/search/history': 'Search History',
  '/customer/cart': 'Multi-Cart',
  '/customer/checkout': 'Checkout',
  '/customer/orders': 'My Orders',
  '/customer/favorites': 'Favorites',
  '/customer/notifications': 'Notifications',
  '/customer/reservations': 'Table Bookings',
  '/customer/invitations': 'Invitations',
  '/customer/addresses': 'Saved Addresses',
  '/customer/partner': 'Partner with SALO',
  '/partner': 'Partner with SALO',
  '/become-a-partner': 'Become a Partner',
  '/business-application/status': 'Application Status',
  '/become-a-rider': 'Become a Rider',
  '/rider-application/status': 'Rider Application Status',
  '/customer/profile': 'My Profile',
  '/customer/settings': 'Settings',
  '/owner': 'Overview',
  '/owner/profile': 'Business Profile',
  '/owner/menu': 'Menu Management',
  '/owner/orders': 'Orders',
  '/owner/reservations': 'Reservations',
  '/owner/tables': 'Tables',
  '/owner/inventory': 'Inventory',
  '/owner/promotions': 'Vouchers',
  '/owner/team': 'Team and Staff',
  '/owner/reports': 'Reports and Statistics',
  '/owner/earnings': 'Reports and Statistics',
  '/owner/activity': 'Activity Logs',
  '/owner/notifications': 'Notifications',
  '/owner/preview': 'Storefront Preview',
  '/owner/settings': 'Settings',
  '/rider': 'Dashboard',
  '/rider/deliveries': 'Deliveries',
  '/rider/deliveries/active': 'Active Delivery',
  '/rider/active': 'Active Delivery',
  '/rider/jobs': 'Deliveries',
  '/rider/map': 'Map / Tracking',
  '/rider/schedule': 'Schedule',
  '/rider/earnings': 'Earnings',
  '/rider/history': 'Delivery History',
  '/rider/reviews': 'Ratings & Reviews',
  '/rider/notifications': 'Notifications',
  '/rider/support': 'Support',
  '/rider/profile': 'Rider Profile',
  '/rider/settings': 'Settings',
  '/rider/safety': 'Safety',
  '/rider/application': 'Rider Application',
  '/rider/application/status': 'Rider Application Status',
  '/rider/go-online': 'Go Online',
  '/rider/account': 'Account Status',
  '/rider/activate': 'Activate Account',
  '/rider/account-status': 'Account Status',
  '/admin': 'Dashboard',
  '/admin/applications': 'Applications',
  '/admin/accounts': 'Accounts',
  '/admin/users': 'Accounts',
  '/admin/administrators': 'Administrators',
  '/admin/restaurants': 'Restaurants',
  '/admin/branch-permits': 'Branch Permits',
  '/admin/riders': 'Riders',
  '/admin/orders': 'Orders',
  '/admin/dispatch': 'Dispatch',
  '/admin/reservations': 'Reservations',
  '/admin/service-areas': 'Service Areas',
  '/admin/support': 'Support and Complaints',
  '/admin/finance': 'Finance',
  '/admin/fees': 'Fees and Commissions',
  '/admin/discounts': 'Discounts and Promotions',
  '/admin/reports': 'Reports and Analytics',
  '/admin/activity': 'Activity Logs',
  '/admin/content': 'Content Management',
  '/admin/notifications': 'Notifications',
  '/admin/settings': 'Settings',
  '/admin/settings/security': 'Security and Sessions',
};

export function resolveTopbarTitle(pathname) {
  if (TOPBAR_PAGE_TITLES[pathname]) return TOPBAR_PAGE_TITLES[pathname];
  if (pathname.startsWith('/customer/restaurants/')) return 'Restaurant Details';
  if (pathname.startsWith('/customer/orders/') && pathname.endsWith('/receipt')) return 'Order Receipt';
  if (pathname.startsWith('/customer/orders/')) return 'Order Details';
  if (pathname.startsWith('/owner/orders/') && pathname.endsWith('/receipt')) return 'Order Receipt';
  if (pathname.startsWith('/owner/preview/')) return 'Storefront Preview';
  if (pathname.startsWith('/rider/deliveries/') && pathname.endsWith('/receipt')) return 'Order Receipt';
  if (pathname.startsWith('/rider/history/')) return 'Delivery Details';
  if (pathname.startsWith('/rider/support/')) return 'Support Ticket';
  if (pathname.startsWith('/admin/orders/disputes')) return 'Disputes';
  if (pathname.startsWith('/admin/orders/')) return 'Order Details';
  if (pathname.startsWith('/admin/reservations/')) return 'Reservation Details';
  if (pathname.startsWith('/admin/accounts/')) return 'Account Details';
  if (pathname.startsWith('/admin/administrators/')) return 'Administrator Details';
  if (pathname.startsWith('/admin/restaurants/')) return 'Restaurant Details';
  if (pathname.startsWith('/admin/riders/')) return 'Rider Details';
  return '';
}

/**
 * Builds the unified profile dropdown menu items for any of the four roles.
 * Structure is identical across Customer, Restaurant, Rider, and Admin:
 * My Profile, Settings, Switch Account, Log out.
 */
export function buildProfileMenuItems({
  profileHref,
  profileLabel = 'My Profile',
  settingsHref,
  canViewSettings = true,
  onSwitchAccount,
  onLogout,
}) {
  const items = [
    {
      id: 'profile',
      type: 'link',
      label: profileLabel,
      href: profileHref,
      icon: mkMenuIcon('M20 21v-2a4 4 0 00-4-4H8a4 4 0 00-4 4v2 M12 3a4 4 0 100 8 4 4 0 000-8z'),
    },
  ];

  if (canViewSettings) {
    items.push({
      id: 'settings',
      type: 'link',
      label: 'Settings',
      href: settingsHref,
      icon: <SettingsGearIcon size="menu" />,
    });
  }

  items.push(
    {
      id: 'switch-account',
      label: 'Switch Account',
      icon: mkMenuIcon('M16 3h5v5 M4 20L21 3 M21 16v5h-5 M15 15l6 6 M4 4l5 5'),
      onClick: onSwitchAccount,
    },
    {
      id: 'logout',
      label: 'Log out',
      icon: mkMenuIcon('M9 21H5a2 2 0 01-2-2V5a2 2 0 012-2h4 M16 17l5-5-5-5 M21 12H9'),
      onClick: onLogout,
      danger: true,
    }
  );

  return items;
}

export const PARTNER_PROMO_CARDS = {
  restaurant: {
    id: 'restaurant',
    title: 'Become a Partner of SALO',
    description: 'List your restaurant on SALO to accept online orders and table reservations.',
    ctaLabel: 'Apply as a Restaurant Partner',
    applyHref: '/become-a-partner',
    statusHref: '/business-application/status',
    approvedCtaLabel: 'Open Restaurant Workspace',
    approvedHref: '/owner',
  },
  rider: {
    id: 'rider',
    title: 'Become a Rider',
    description: 'Deliver orders on your schedule and track earnings directly in the Rider workspace.',
    ctaLabel: 'Apply as a Rider',
    applyHref: '/become-a-rider',
    statusHref: '/rider-application/status',
    approvedCtaLabel: 'Open Rider Workspace',
    approvedHref: '/rider',
  },
};

export const SWITCH_ACCOUNT_COPY = {
  title: 'Switch Account',
  subtitle: 'Move between your SALO workspaces or sign in with a different account.',
  workspacesHeading: 'Your workspaces',
  otherHeading: 'Other accounts',
  useDifferentLabel: 'Use a different account',
  useDifferentHint: 'Sign out of this session and return to the login page.',
  currentBadge: 'Current',
};
