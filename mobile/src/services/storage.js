import AsyncStorage from '@react-native-async-storage/async-storage';
import * as SecureStore from 'expo-secure-store';
import { API_ENVIRONMENTS, DEFAULT_API_ENV } from '../constants/config';

const KEYS = {
  AUTH_TOKEN: 'dm_auth_token_secure',
  USER_CACHE: 'dm_user_cache_v1',
  API_BASE_OVERRIDE: 'dm_api_base_override_v1',
  OFFLINE_QUEUE: 'dm_offline_pending_queue_v1',
};

async function secureSet(key, value) {
  try {
    const available = await SecureStore.isAvailableAsync();
    if (available) {
      await SecureStore.setItemAsync(key, value);
      return;
    }
  } catch (_) {}
  await AsyncStorage.setItem(key, value);
}

async function secureGet(key) {
  try {
    const available = await SecureStore.isAvailableAsync();
    if (available) {
      return await SecureStore.getItemAsync(key);
    }
  } catch (_) {}
  return await AsyncStorage.getItem(key);
}

async function secureDelete(key) {
  try {
    const available = await SecureStore.isAvailableAsync();
    if (available) {
      await SecureStore.deleteItemAsync(key);
    }
  } catch (_) {}
  await AsyncStorage.removeItem(key);
}

export const storage = {
  async saveToken(token) {
    await secureSet(KEYS.AUTH_TOKEN, String(token));
  },

  async getToken() {
    return await secureGet(KEYS.AUTH_TOKEN);
  },

  async clearToken() {
    await secureDelete(KEYS.AUTH_TOKEN);
  },

  async saveUserCache(user, subscription) {
    await AsyncStorage.setItem(
      KEYS.USER_CACHE,
      JSON.stringify({ user: user || null, subscription: subscription || null })
    );
  },

  async getUserCache() {
    const raw = await AsyncStorage.getItem(KEYS.USER_CACHE);
    if (!raw) return { user: null, subscription: null };
    try {
      return JSON.parse(raw);
    } catch (_) {
      return { user: null, subscription: null };
    }
  },

  async clearSession() {
    await this.clearToken();
    await AsyncStorage.removeItem(KEYS.USER_CACHE);
  },

  async getApiBaseUrl() {
    const override = await AsyncStorage.getItem(KEYS.API_BASE_OVERRIDE);
    if (override && override.trim().length > 0) {
      return override.trim().replace(/\/+$/, '');
    }
    return API_ENVIRONMENTS[DEFAULT_API_ENV];
  },

  async setApiBaseUrl(url) {
    const clean = String(url || '').trim().replace(/\/+$/, '');
    if (!clean) {
      await AsyncStorage.removeItem(KEYS.API_BASE_OVERRIDE);
      return API_ENVIRONMENTS[DEFAULT_API_ENV];
    }
    await AsyncStorage.setItem(KEYS.API_BASE_OVERRIDE, clean);
    return clean;
  },

  async getPendingQueue() {
    const raw = await AsyncStorage.getItem(KEYS.OFFLINE_QUEUE);
    if (!raw) return [];
    try {
      const parsed = JSON.parse(raw);
      return Array.isArray(parsed) ? parsed : [];
    } catch (_) {
      return [];
    }
  },

  async savePendingQueue(queue) {
    await AsyncStorage.setItem(KEYS.OFFLINE_QUEUE, JSON.stringify(queue || []));
  },
};
