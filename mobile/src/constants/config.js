/**
 * DairyMitra Android Mobile App — Centralized API & Theme Configuration
 *
 * IMPORTANT FOR PHYSICAL ANDROID PHONE TESTING:
 * Never use "localhost" on a physical phone — on Android, localhost refers to the phone itself.
 * Find your computer's current LAN IPv4 address using `ipconfig` (Windows) and set it below
 * OR update it at runtime inside the app's Settings screen.
 */

export const API_ENVIRONMENTS = {
  // Android Studio Emulator routes host machine localhost to 10.0.2.2
  emulator: 'http://10.0.2.2/DairyMitra/backend/public/api/v1',

  // Physical Android phone on the same Wi-Fi network as your XAMPP PC:
  // Replace YOUR_PC_LAN_IPV4 with your machine's IPv4 address from `ipconfig` (e.g., 192.168.1.25)
  physical_device: 'http://YOUR_PC_LAN_IPV4/DairyMitra/backend/public/api/v1',

  // Production HTTPS backend URL
  production: 'https://api.dairymitra.example.com/api/v1',
};

// Default active environment ('emulator' | 'physical_device' | 'production')
export const DEFAULT_API_ENV = 'emulator';

export const APP_CONSTANTS = {
  APP_NAME: 'DairyMitra',
  REQUEST_TIMEOUT_MS: 15000,
  DEMO_RESTRICTION_MESSAGE:
    'This is a read-only Demo Farmer account. Create your free DairyMitra account to add and manage your own milk records and expenses.',
};

export const EXPENSE_CATEGORIES = [
  { code: 'cattle_feed', label: 'Cattle Feed' },
  { code: 'veterinary', label: 'Veterinary' },
  { code: 'medicine', label: 'Medicine' },
  { code: 'labour', label: 'Labour' },
  { code: 'transportation', label: 'Transportation' },
  { code: 'equipment', label: 'Equipment' },
  { code: 'other', label: 'Other' },
];

export const PAYMENT_MODES = [
  { code: 'cash', label: 'Cash' },
  { code: 'upi', label: 'UPI' },
  { code: 'bank_transfer', label: 'Bank Transfer' },
  { code: 'other', label: 'Other' },
];

export const THEME = {
  colors: {
    green950: '#052e16',
    green900: '#14532d',
    green800: '#166534',
    green700: '#15803d',
    green600: '#16a34a',
    green100: '#dcfce7',
    green50: '#f0fdf4',
    amber700: '#b45309',
    amber600: '#d97706',
    amber100: '#fef3c7',
    amber50: '#fffbeb',
    red700: '#b91c1c',
    red600: '#dc2626',
    red100: '#fee2e2',
    red50: '#fef2f2',
    blue700: '#1d4ed8',
    blue50: '#eff6ff',
    slate900: '#0f172a',
    slate700: '#334155',
    slate600: '#475569',
    slate500: '#64748b',
    slate300: '#cbd5e1',
    slate200: '#e2e8f0',
    slate100: '#f1f5f9',
    slate50: '#f8fafc',
    white: '#ffffff',
  },
  radius: {
    sm: 8,
    md: 12,
    lg: 16,
  },
};
