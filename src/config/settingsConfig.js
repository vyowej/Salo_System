/**
 * Role-based Unified Settings section configuration.
 * Common sections (Account, Notifications, Security, Preferences) are shared across all roles;
 * role-specific sections strictly reflect existing specifications.
 */

const ACCOUNT_GROUP = 'Account';

const COMMON_SECTIONS = [
  {
    id: 'account',
    group: ACCOUNT_GROUP,
    scope: 'account',
    label: 'Profile & Email',
    eyebrow: 'Account',
    title: 'Profile & Email',
    description: 'Manage your profile details, email address, and active SALO roles.',
  },
  {
    id: 'notifications',
    group: ACCOUNT_GROUP,
    label: 'Notifications',
    eyebrow: 'Notifications',
    title: 'Notification Preferences',
    description: 'Choose which activity and operational updates you want to receive.',
  },
  {
    id: 'security',
    group: ACCOUNT_GROUP,
    scope: 'account',
    label: 'Password & Security',
    eyebrow: 'Security',
    title: 'Password & Security',
    description: 'Manage your password, sign-in alerts, and active sessions.',
  },
  {
    id: 'preferences',
    group: ACCOUNT_GROUP,
    scope: 'account',
    label: 'Appearance',
    eyebrow: 'Appearance',
    title: 'Appearance',
    description: 'Customize theme and display preferences.',
  },
  {
    id: 'danger',
    group: ACCOUNT_GROUP,
    scope: 'account',
    label: 'Danger Zone',
    eyebrow: 'Danger Zone',
    title: 'Danger Zone',
    description: 'Manage account deactivation, account deletion, and irreversible workspace actions.',
  },
];

const ROLE_SPECIFIC_SECTIONS = {
  customer: [
    {
      id: 'addresses',
      group: 'Customer',
      scope: 'mode',
      label: 'Saved Addresses',
      eyebrow: 'Delivery',
      title: 'Saved Addresses',
      description: 'Manage your saved delivery and billing addresses.',
    },
  ],
  restaurant: [
    {
      id: 'business',
      group: 'Restaurant',
      scope: 'mode',
      label: 'Store Profile & Availability',
      eyebrow: 'Storefront',
      title: 'Store Profile & Availability',
      description: 'Manage your description, photos, open/closed status, and delivery or pickup toggles.',
    },
    {
      id: 'reservations',
      group: 'Restaurant',
      scope: 'mode',
      label: 'Reservations',
      eyebrow: 'Reservations',
      title: 'Table Reservations',
      description: 'Toggle reservation acceptance and set your flat non-refundable reservation fee.',
    },
  ],
  restaurant_staff: [
    {
      ...COMMON_SECTIONS[2],
      description: 'Change the password for your SALO account.',
    },
    {
      id: 'notifications',
      group: 'Restaurant Staff',
      scope: 'account',
      label: 'Work notifications',
      eyebrow: 'Work notifications',
      title: 'Work Notification Preferences',
      description: 'Choose which restaurant activity updates you want to receive.',
    },
  ],
  rider: [
    {
      id: 'verification',
      group: 'Rider',
      scope: 'mode',
      label: 'Vehicle & Profile',
      eyebrow: 'Verification',
      title: 'Vehicle & Profile',
      description: 'View your verified vehicle, plate number, and rider profile details.',
    },
  ],
  admin: [
    {
      id: 'fees',
      group: 'Platform',
      label: 'Delivery & Order Fees',
      eyebrow: 'Pricing',
      title: 'Delivery & Order Fees',
      description: 'Configure base delivery fee, extra per-km rate, max cap, and small order fee.',
    },
  ],
};

const STAFF_ACCOUNT_SECTIONS = [
  COMMON_SECTIONS[0],
  ROLE_SPECIFIC_SECTIONS.restaurant_staff[0],
  COMMON_SECTIONS[3],
  ROLE_SPECIFIC_SECTIONS.restaurant_staff[1],
  COMMON_SECTIONS[4],
];

export function getSettingsSectionsForRole(role) {
  const roleSpecific = ROLE_SPECIFIC_SECTIONS[role] || [];
  if (role === 'restaurant_staff') {
    return STAFF_ACCOUNT_SECTIONS;
  }
  if (role === 'admin') {
    return [
      ...roleSpecific,
      COMMON_SECTIONS[0], // Profile & Email
      COMMON_SECTIONS[2], // Password & Security
      COMMON_SECTIONS[3], // Appearance
    ];
  }
  if (role === 'customer') {
    return [
      COMMON_SECTIONS[0], // Profile & Email
      ...roleSpecific,    // Saved Addresses
      COMMON_SECTIONS[2], // Password & Security
      COMMON_SECTIONS[3], // Appearance
      COMMON_SECTIONS[4], // Danger Zone
    ];
  }
  return [
    ...roleSpecific,
    COMMON_SECTIONS[0], // Profile & Email
    COMMON_SECTIONS[2], // Password & Security
    COMMON_SECTIONS[3], // Appearance
    COMMON_SECTIONS[4], // Danger Zone
  ];
}

export const SETTINGS_LABELS = {
  unsavedTitle: 'Unsaved changes',
  unsavedHint: 'Save your changes or discard them to revert.',
  discardButton: 'Discard',
  saveButton: 'Save changes',
  backToSections: 'All settings',
  switchAccountButton: 'Switch Mode',
  dangerZoneTitle: 'Danger zone',
  dangerZoneEyebrow: 'Irreversible or high-impact actions',
};
