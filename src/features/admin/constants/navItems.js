import { hasAdminPermission } from './permissions';

export const ADMIN_COLLAPSED_IMPORTANT_IDS = new Set([
  'dashboard',
  'accounts',
  'restaurants',
  'riders',
  'applications',
  'orders',
  'reservations',
  'discounts',
  'activity',
  'settings',
]);

export const ADMIN_NAV_ITEMS = [
  { id: 'dashboard', section: 'OVERVIEW', label: 'Dashboard', href: '/admin', module: 'dashboard', requiredPermission: { module: 'dashboard', action: 'view' } },
  { id: 'applications', section: 'PEOPLE', label: 'Applications', href: '/admin/applications', module: 'applications', requiredPermission: { module: 'applications', action: 'view' } },
  { id: 'restaurants', section: 'PEOPLE', label: 'Restaurants', href: '/admin/restaurants', module: 'restaurants', requiredPermission: { module: 'restaurants', action: 'view' } },
  { id: 'riders', section: 'PEOPLE', label: 'Riders', href: '/admin/riders', module: 'riders', requiredPermission: { module: 'riders', action: 'view' } },
  { id: 'accounts', section: 'PEOPLE', label: 'Accounts', href: '/admin/accounts', module: 'accounts', requiredPermission: { module: 'accounts', action: 'view' } },
  { id: 'orders', section: 'OPERATIONS', label: 'Orders', href: '/admin/orders', module: 'orders', requiredPermission: { module: 'orders', action: 'view' } },
  { id: 'reservations', section: 'OPERATIONS', label: 'Reservations', href: '/admin/reservations', module: 'reservations', requiredPermission: { module: 'reservations', action: 'view' } },
  { id: 'discounts', section: 'FINANCE', label: 'Discounts', href: '/admin/discounts', module: 'discounts', requiredPermission: { module: 'discounts', action: 'view' } },
  { id: 'activity', section: 'SYSTEM', label: 'Activity Logs', href: '/admin/activity', module: 'activity', requiredPermission: { module: 'activity', action: 'view' } },
  { id: 'settings', section: 'SYSTEM', label: 'Settings', href: '/admin/settings', module: 'settings', requiredPermission: { module: 'settings', action: 'view' } },
];

export function getAdminNavItems(role) {
  return ADMIN_NAV_ITEMS.filter((item) => hasAdminPermission(role, item.module, 'view'));
}
