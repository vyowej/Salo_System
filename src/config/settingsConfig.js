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
];

const ROLE_SPECIFIC_SECTIONS = {
  customer: [
    {
      id: 'addresses',
      group: 'Customer',
      scope: 'mode',
      label: 'Addresses',
      eyebrow: 'Delivery',
      title: 'Saved Addresses',
      description: 'Manage your saved delivery and billing addresses.',
    },
    {
      id: 'contact_numbers',
      group: 'Customer',
      scope: 'mode',
      label: 'Contact Numbers',
      eyebrow: 'Contact',
      title: 'Saved Contact Numbers',
      description: 'Manage your personal, work, and alternate contact numbers.',
    },
    {
      id: 'notifications',
      group: 'Customer',
      scope: 'mode',
      label: 'Notifications',
      eyebrow: 'Notifications',
      title: 'Notification Preferences',
      description: 'Choose which order, promo, and reservation updates you receive.',
    },
    {
      id: 'privacy',
      group: 'Customer',
      scope: 'mode',
      label: 'Privacy',
      eyebrow: 'Privacy',
      title: 'Privacy & Data',
      description: 'Control how your profile and activity preferences are handled.',
    },
  ],
  restaurant: [
    {
      id: 'business',
      group: 'Restaurant',
      scope: 'mode',
      label: 'Business',
      eyebrow: 'Availability',
      title: 'Business Availability',
      description: 'Control delivery, pickup, and dine-in availability for your restaurant.',
    },
    {
      id: 'orders',
      group: 'Restaurant',
      scope: 'mode',
      label: 'Orders',
      eyebrow: 'Orders',
      title: 'Fulfillment & Preparation',
      description: 'Configure order fulfillment modes, preparation estimates, and stock deduction.',
    },
    {
      id: 'reservations',
      group: 'Restaurant',
      scope: 'mode',
      label: 'Reservations',
      eyebrow: 'Reservations',
      title: 'Table Reservations',
      description: 'Set reservation acceptance, time slots, duration, and guest instructions.',
    },
    {
      id: 'payments',
      group: 'Restaurant',
      scope: 'mode',
      label: 'Payments',
      eyebrow: 'Payouts',
      title: 'Payout & Payment Details',
      description: 'Review your connected payout method and protected payment status.',
    },
    {
      id: 'notifications',
      group: 'Restaurant',
      scope: 'mode',
      label: 'Notifications',
      eyebrow: 'Notifications',
      title: 'Notification Preferences',
      description: 'Choose which order, reservation, and settlement alerts you receive.',
    },
    {
      id: 'verification',
      group: 'Restaurant',
      scope: 'mode',
      label: 'Verification & Identity',
      eyebrow: 'Verification',
      title: 'Verified Business Identity',
      description: 'Submit legal name or business type updates for administrator review.',
    },
  ],
  rider: [
    {
      id: 'driver_mode',
      group: 'Rider',
      scope: 'mode',
      label: 'Driver Mode',
      eyebrow: 'Availability',
      title: 'Driver Mode & Availability',
      description: 'Manage your live availability status and readiness checks.',
    },
    {
      id: 'verification',
      group: 'Rider',
      scope: 'mode',
      label: 'Vehicle & Verification',
      eyebrow: 'Verification',
      title: 'Verified Vehicle & Identity',
      description: 'View approved vehicle details and submit verification change requests.',
    },
    {
      id: 'location',
      group: 'Rider',
      scope: 'mode',
      label: 'Location',
      eyebrow: 'Navigation',
      title: 'Location Guidance',
      description: 'Review device location permissions and route guidance.',
    },
    {
      id: 'notifications',
      group: 'Rider',
      scope: 'mode',
      label: 'Notifications',
      eyebrow: 'Notifications',
      title: 'Notification Preferences',
      description: 'Choose which dispatch, earnings, and SMS alerts you receive.',
    },
    {
      id: 'privacy',
      group: 'Rider',
      scope: 'mode',
      label: 'Privacy & Guidelines',
      eyebrow: 'Privacy',
      title: 'Privacy & Rider Guidelines',
      description: 'Customer data handling rules and SALO rider service guidelines.',
    },
  ],
  admin: [
    {
      id: 'branding',
      group: 'Platform',
      label: 'Branding',
      eyebrow: 'Platform Identity',
      title: 'Platform Branding',
      description: 'Manage the public platform name, tagline, and brand identity.',
    },
    {
      id: 'contact',
      group: 'Platform',
      label: 'Contact',
      eyebrow: 'Support Channels',
      title: 'Platform Contact Details',
      description: 'Configure public support hotline, email, address, and support hours.',
    },
    {
      id: 'payments',
      group: 'Platform',
      label: 'Payments',
      eyebrow: 'Checkout',
      title: 'Supported Payment Methods',
      description: 'Select which payment methods are available to customers at checkout.',
    },
    {
      id: 'maintenance',
      group: 'Platform',
      label: 'Maintenance',
      eyebrow: 'Availability',
      title: 'Maintenance Notice',
      description: 'Schedule planned maintenance windows and public service notices.',
    },
    {
      id: 'legal',
      group: 'Platform',
      label: 'Legal',
      eyebrow: 'Compliance',
      title: 'Terms & Privacy Links',
      description: 'Maintain public URLs for Terms & Conditions and Privacy Policy.',
    },
    {
      id: 'operations',
      group: 'Platform',
      label: 'Operations',
      eyebrow: 'Defaults',
      title: 'Default Operating Configuration',
      description: 'Configure supported service locations and default payout schedule display.',
    },
  ],
};

export function getSettingsSectionsForRole(role) {
  const roleSpecific = ROLE_SPECIFIC_SECTIONS[role] || [];
  if (role === 'admin') {
    return [
      COMMON_SECTIONS[0], // Profile & Email
      COMMON_SECTIONS[2], // Password & Security
      COMMON_SECTIONS[3], // Appearance
      COMMON_SECTIONS[1], // Notifications
      ...roleSpecific,
    ];
  }
  return [
    COMMON_SECTIONS[0], // Profile & Email
    COMMON_SECTIONS[2], // Password & Security
    COMMON_SECTIONS[3], // Appearance
    ...roleSpecific,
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
