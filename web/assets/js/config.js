/* ==========================================================================
   DairyMitra — Frontend Configuration & Indian Formatting Helpers
   ========================================================================== */
(function (global) {
  'use strict';

  function resolveApiBaseUrl() {
    if (global.location && /^https?:$/i.test(global.location.protocol)) {
      const origin = global.location.origin;
      const pathname = global.location.pathname || '/DairyMitra/web/';
      const webIdx = pathname.toLowerCase().indexOf('/web/');
      const mountPrefix = webIdx !== -1 ? pathname.slice(0, webIdx) : '/DairyMitra';
      return `${origin}${mountPrefix}/backend/public/api/v1`;
    }
    return 'http://localhost/DairyMitra/backend/public/api/v1';
  }

  const DM_CONFIG = {
    APP_NAME: 'DairyMitra',
    API_BASE_URL: resolveApiBaseUrl(),
    DEMO_RESTRICTION_MESSAGE:
      'This is a read-only Demo Farmer account. Create your free DairyMitra account to add and manage your own milk records and expenses.',
    DEMO_SUBSCRIPTION_MESSAGE:
      'This is a read-only Demo Farmer account. Create a free DairyMitra account or sign in with your farmer account to upgrade to Premium.',
  };

  function escapeHtml(str) {
    if (str === null || str === undefined) return '';
    return String(str)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#39;');
  }

  function formatINR(amount) {
    const num = Number(amount || 0);
    try {
      return new Intl.NumberFormat('en-IN', {
        style: 'currency',
        currency: 'INR',
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
      }).format(num);
    } catch (_) {
      return '₹' + num.toFixed(2);
    }
  }

  function formatLitres(litres) {
    const num = Number(litres || 0);
    return num.toFixed(2) + ' L';
  }

  function formatIndianDate(dateStr) {
    if (!dateStr) return '-';
    const raw = String(dateStr).slice(0, 10);
    const parts = raw.split('-');
    if (parts.length === 3) {
      return `${parts[2]}/${parts[1]}/${parts[0]}`;
    }
    return raw;
  }

  function formatIndianDateTime(dtStr) {
    if (!dtStr) return '-';
    const d = new Date(String(dtStr).replace(' ', 'T'));
    if (Number.isNaN(d.getTime())) return String(dtStr);
    return d.toLocaleString('en-IN', {
      day: '2-digit',
      month: 'short',
      year: 'numeric',
      hour: '2-digit',
      minute: '2-digit',
    });
  }

  function todayISO() {
    const now = new Date();
    const y = now.getFullYear();
    const m = String(now.getMonth() + 1).padStart(2, '0');
    const d = String(now.getDate()).padStart(2, '0');
    return `${y}-${m}-${d}`;
  }

  function currentMonthISO() {
    return todayISO().slice(0, 7);
  }

  global.DM_CONFIG = DM_CONFIG;
  global.DM_FMT = {
    escapeHtml,
    formatINR,
    formatLitres,
    formatIndianDate,
    formatIndianDateTime,
    todayISO,
    currentMonthISO,
  };
})(window);
