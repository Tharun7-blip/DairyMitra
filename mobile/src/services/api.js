import * as FileSystem from 'expo-file-system';
import * as Sharing from 'expo-sharing';
import { APP_CONSTANTS } from '../constants/config';
import { storage } from './storage';

let unauthorizedHandler = null;

export function setUnauthorizedHandler(fn) {
  unauthorizedHandler = fn;
}

async function fetchWithTimeout(url, options, timeoutMs = APP_CONSTANTS.REQUEST_TIMEOUT_MS) {
  const controller = new AbortController();
  const timer = setTimeout(() => controller.abort(), timeoutMs);
  try {
    return await fetch(url, { ...options, signal: controller.signal });
  } finally {
    clearTimeout(timer);
  }
}

export async function apiRequest(path, options = {}) {
  const baseUrl = await storage.getApiBaseUrl();
  const method = (options.method || 'GET').toUpperCase();
  const headers = {
    'X-Client-Type': 'mobile',
    ...(options.headers || {}),
  };

  if (!options.skipAuth) {
    const token = await storage.getToken();
    if (token) {
      headers.Authorization = `Bearer ${token}`;
    }
  }

  let body = options.body;
  const isFormData = typeof FormData !== 'undefined' && body instanceof FormData;
  if (body && !isFormData && typeof body === 'object') {
    headers['Content-Type'] = 'application/json';
    body = JSON.stringify(body);
  }

  try {
    const response = await fetchWithTimeout(`${baseUrl}${path}`, {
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
        message: response.ok ? 'OK' : text || `Request failed (HTTP ${response.status})`,
        data: {},
        errors: {},
      };
    }

    if (response.status === 401 && !options.ignoreUnauthorized && typeof unauthorizedHandler === 'function') {
      unauthorizedHandler();
    }

    return {
      ok: response.ok && Boolean(payload && payload.success),
      status: response.status,
      isNetworkError: false,
      message: (payload && payload.message) || (response.ok ? 'Success' : 'Request failed.'),
      data: (payload && payload.data) || {},
      errors: (payload && payload.errors) || {},
    };
  } catch (err) {
    const isAbort = err && err.name === 'AbortError';
    return {
      ok: false,
      status: 0,
      isNetworkError: true,
      message: isAbort
        ? 'Request timed out. Check your Wi-Fi connection and server IP in Settings.'
        : 'Unable to reach DairyMitra server. Check your internet connection or API URL in Settings.',
      data: {},
      errors: { network: err && err.message ? err.message : 'network_error' },
    };
  }
}

export async function exportCsvReport(fromDate, toDate) {
  const baseUrl = await storage.getApiBaseUrl();
  const token = await storage.getToken();
  const filename = `dairymitra_report_${fromDate}_to_${toDate}.csv`;
  const targetUri = `${FileSystem.cacheDirectory}${filename}`;
  const url = `${baseUrl}/reports/export?from_date=${encodeURIComponent(fromDate)}&to_date=${encodeURIComponent(toDate)}`;

  try {
    const downloadRes = await FileSystem.downloadAsync(url, targetUri, {
      headers: {
        'X-Client-Type': 'mobile',
        ...(token ? { Authorization: `Bearer ${token}` } : {}),
      },
    });

    if (downloadRes.status !== 200) {
      return { ok: false, message: `Export failed with HTTP ${downloadRes.status}.` };
    }

    const canShare = await Sharing.isAvailableAsync();
    if (canShare) {
      await Sharing.shareAsync(downloadRes.uri, {
        mimeType: 'text/csv',
        dialogTitle: 'Share DairyMitra CSV Report',
      });
    }
    return { ok: true, uri: downloadRes.uri, message: 'CSV report exported successfully.' };
  } catch (err) {
    return {
      ok: false,
      message: err && err.message ? err.message : 'Failed to export CSV report.',
    };
  }
}

export const api = {
  get: (path, opts) => apiRequest(path, { ...opts, method: 'GET' }),
  post: (path, body, opts) => apiRequest(path, { ...opts, method: 'POST', body }),
  put: (path, body, opts) => apiRequest(path, { ...opts, method: 'PUT', body }),
  patch: (path, body, opts) => apiRequest(path, { ...opts, method: 'PATCH', body }),
  del: (path, opts) => apiRequest(path, { ...opts, method: 'DELETE' }),
  exportCsvReport,
};
