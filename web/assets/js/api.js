/* ==========================================================================
   DairyMitra — Centralized REST API Client, Token Storage & UI Alerts
   ========================================================================== */
(function (global) {
  'use strict';

  const TOKEN_KEY = 'dm_auth_token';
  const DEMO_FLAG_KEY = 'dm_is_demo';
  const USER_CACHE_KEY = 'dm_user_cache';

  const DM_STORAGE = {
    saveSession(token, user, isDemo) {
      this.clearSession();
      const store = isDemo ? window.sessionStorage : window.localStorage;
      store.setItem(TOKEN_KEY, token);
      store.setItem(DEMO_FLAG_KEY, isDemo ? '1' : '0');
      if (user) {
        store.setItem(USER_CACHE_KEY, JSON.stringify(user));
      }
    },

    getToken() {
      return window.sessionStorage.getItem(TOKEN_KEY) || window.localStorage.getItem(TOKEN_KEY) || null;
    },

    isDemoSession() {
      const flag = window.sessionStorage.getItem(DEMO_FLAG_KEY) || window.localStorage.getItem(DEMO_FLAG_KEY);
      return flag === '1';
    },

    getCachedUser() {
      const raw = window.sessionStorage.getItem(USER_CACHE_KEY) || window.localStorage.getItem(USER_CACHE_KEY);
      if (!raw) return null;
      try {
        return JSON.parse(raw);
      } catch (_) {
        return null;
      }
    },

    updateCachedUser(user) {
      const store = window.sessionStorage.getItem(TOKEN_KEY) ? window.sessionStorage : window.localStorage;
      store.setItem(USER_CACHE_KEY, JSON.stringify(user));
    },

    clearSession() {
      window.sessionStorage.removeItem(TOKEN_KEY);
      window.sessionStorage.removeItem(DEMO_FLAG_KEY);
      window.sessionStorage.removeItem(USER_CACHE_KEY);
      window.localStorage.removeItem(TOKEN_KEY);
      window.localStorage.removeItem(DEMO_FLAG_KEY);
      window.localStorage.removeItem(USER_CACHE_KEY);
    },
  };

  function ensureToastContainer() {
    let el = document.getElementById('dm-toast-container');
    if (!el) {
      el = document.createElement('div');
      el.id = 'dm-toast-container';
      el.setAttribute('aria-live', 'polite');
      document.body.appendChild(el);
    }
    return el;
  }

  function showToast(message, type = 'success', durationMs = 4500) {
    const container = ensureToastContainer();
    const toast = document.createElement('div');
    toast.className = `dm-toast ${type === 'error' ? 'toast-error' : type === 'warning' ? 'toast-warning' : ''}`;
    toast.innerHTML = `
      <span>${DM_FMT.escapeHtml(message)}</span>
      <button type="button" class="dm-toast-close" aria-label="Close">&times;</button>
    `;
    toast.querySelector('.dm-toast-close').addEventListener('click', () => toast.remove());
    container.appendChild(toast);
    if (durationMs > 0) {
      window.setTimeout(() => {
        if (toast.parentNode) toast.remove();
      }, durationMs);
    }
  }

  function showAlert(containerId, message, type = 'error') {
    const el = typeof containerId === 'string' ? document.getElementById(containerId) : containerId;
    if (!el) return;
    if (!message) {
      el.innerHTML = '';
      el.classList.add('hidden');
      return;
    }
    el.className = `alert alert-${type}`;
    el.textContent = message;
    el.classList.remove('hidden');
  }

  function clearFieldErrors(formEl) {
    if (!formEl) return;
    formEl.querySelectorAll('.is-invalid').forEach((node) => node.classList.remove('is-invalid'));
    formEl.querySelectorAll('.field-error').forEach((node) => {
      node.textContent = '';
    });
  }

  function applyFieldErrors(formEl, errors) {
    if (!formEl || !errors || typeof errors !== 'object') return;
    Object.keys(errors).forEach((field) => {
      const input = formEl.querySelector(`[name="${field}"]`);
      if (input) input.classList.add('is-invalid');
      const errEl = formEl.querySelector(`[data-error-for="${field}"]`);
      if (errEl) errEl.textContent = String(errors[field]);
    });
  }

  async function request(path, options = {}) {
    const method = (options.method || 'GET').toUpperCase();
    const headers = Object.assign({ 'X-Client-Type': 'web' }, options.headers || {});
    const token = DM_STORAGE.getToken();

    if (token && !options.skipAuth) {
      headers['Authorization'] = `Bearer ${token}`;
    }

    let body = options.body;
    if (body && !(body instanceof FormData) && typeof body === 'object') {
      headers['Content-Type'] = 'application/json';
      body = JSON.stringify(body);
    }

    const url = DM_CONFIG.API_BASE_URL + path;

    try {
      const response = await fetch(url, {
        method,
        headers,
        body: method === 'GET' || method === 'HEAD' ? undefined : body,
      });

      const contentType = response.headers.get('content-type') || '';
      let payload = null;
      if (contentType.includes('application/json')) {
        payload = await response.json();
      } else {
        const text = await response.text();
        payload = {
          success: response.ok,
          message: response.ok ? 'OK' : (text || `Request failed with status ${response.status}`),
          data: {},
          errors: {},
        };
      }

      if (response.status === 401 && !options.ignoreUnauthorizedRedirect) {
        DM_STORAGE.clearSession();
        if (!window.location.pathname.endsWith('login.html')) {
          window.location.href = 'login.html?reason=session_expired';
        }
      }

      return {
        ok: response.ok && Boolean(payload && payload.success),
        status: response.status,
        message: (payload && payload.message) || (response.ok ? 'Success' : 'Request failed.'),
        data: (payload && payload.data) || {},
        errors: (payload && payload.errors) || {},
      };
    } catch (err) {
      return {
        ok: false,
        status: 0,
        message: 'Unable to reach DairyMitra server. Please check that XAMPP Apache & MySQL are running.',
        data: {},
        errors: { network: err && err.message ? err.message : 'network_error' },
      };
    }
  }

  async function downloadCsv(path, filename) {
    const token = DM_STORAGE.getToken();
    const headers = { 'X-Client-Type': 'web' };
    if (token) headers['Authorization'] = `Bearer ${token}`;

    try {
      const response = await fetch(DM_CONFIG.API_BASE_URL + path, { method: 'GET', headers });
      if (!response.ok) {
        let msg = `Export failed (HTTP ${response.status}).`;
        try {
          const j = await response.json();
          if (j && j.message) msg = j.message;
        } catch (_) {}
        return { ok: false, status: response.status, message: msg };
      }
      const blob = await response.blob();
      const blobUrl = window.URL.createObjectURL(blob);
      const a = document.createElement('a');
      a.href = blobUrl;
      a.download = filename || 'dairymitra_report.csv';
      document.body.appendChild(a);
      a.click();
      a.remove();
      window.URL.revokeObjectURL(blobUrl);
      return { ok: true, status: 200, message: 'CSV report downloaded.' };
    } catch (_) {
      return { ok: false, status: 0, message: 'Network error while exporting CSV report.' };
    }
  }

  global.DM_STORAGE = DM_STORAGE;
  global.DM_API = {
    request,
    get: (path, opts) => request(path, Object.assign({}, opts, { method: 'GET' })),
    post: (path, body, opts) => request(path, Object.assign({}, opts, { method: 'POST', body })),
    put: (path, body, opts) => request(path, Object.assign({}, opts, { method: 'PUT', body })),
    patch: (path, body, opts) => request(path, Object.assign({}, opts, { method: 'PATCH', body })),
    del: (path, opts) => request(path, Object.assign({}, opts, { method: 'DELETE' })),
    downloadCsv,
  };
  global.DM_UI = {
    showToast,
    showAlert,
    clearFieldErrors,
    applyFieldErrors,
  };
})(window);
