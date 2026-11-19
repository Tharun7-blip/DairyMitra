import React, { createContext, useCallback, useContext, useEffect, useState } from 'react';
import { api, setUnauthorizedHandler } from './api';
import { storage } from './storage';

const AuthContext = createContext(null);

export function AuthProvider({ children }) {
  const [bootstrapping, setBootstrapping] = useState(true);
  const [user, setUser] = useState(null);
  const [subscription, setSubscription] = useState(null);

  const clearLocalAuth = useCallback(async () => {
    await storage.clearSession();
    setUser(null);
    setSubscription(null);
  }, []);

  useEffect(() => {
    setUnauthorizedHandler(() => {
      clearLocalAuth();
    });
    return () => setUnauthorizedHandler(null);
  }, [clearLocalAuth]);

  const restoreSession = useCallback(async () => {
    setBootstrapping(true);
    try {
      const token = await storage.getToken();
      if (!token) {
        setUser(null);
        setSubscription(null);
        return;
      }

      const res = await api.get('/auth/me', { ignoreUnauthorized: true });
      if (res.ok && res.data && res.data.user) {
        setUser(res.data.user);
        setSubscription(res.data.subscription || null);
        await storage.saveUserCache(res.data.user, res.data.subscription || null);
      } else if (res.isNetworkError) {
        // Offline startup: restore cached user profile so farmer can still enter offline records
        const cached = await storage.getUserCache();
        if (cached && cached.user) {
          setUser(cached.user);
          setSubscription(cached.subscription || null);
        }
      } else {
        await clearLocalAuth();
      }
    } finally {
      setBootstrapping(false);
    }
  }, [clearLocalAuth]);

  useEffect(() => {
    restoreSession();
  }, [restoreSession]);

  const login = async (mobile, password) => {
    const res = await api.post(
      '/auth/login',
      { mobile, password, device_name: 'DairyMitra Android App' },
      { skipAuth: true, ignoreUnauthorized: true }
    );
    if (res.ok && res.data && res.data.token) {
      await storage.saveToken(res.data.token);
      await storage.saveUserCache(res.data.user, res.data.subscription);
      setUser(res.data.user);
      setSubscription(res.data.subscription || null);
    }
    return res;
  };

  const demoLogin = async () => {
    const res = await api.post(
      '/auth/demo-login',
      { device_name: 'DairyMitra Android Demo' },
      { skipAuth: true, ignoreUnauthorized: true }
    );
    if (res.ok && res.data && res.data.token) {
      await storage.saveToken(res.data.token);
      await storage.saveUserCache(res.data.user, res.data.subscription);
      setUser(res.data.user);
      setSubscription(res.data.subscription || null);
    }
    return res;
  };

  const register = async (payload) => {
    return await api.post('/auth/register', payload, {
      skipAuth: true,
      ignoreUnauthorized: true,
    });
  };

  const verifyEmail = async (email, otp) => {
    return await api.post(
      '/auth/verify-email',
      { email, otp },
      { skipAuth: true, ignoreUnauthorized: true }
    );
  };

  const resendEmailOtp = async (email) => {
    return await api.post(
      '/auth/resend-email-otp',
      { email },
      { skipAuth: true, ignoreUnauthorized: true }
    );
  };

  const forgotPassword = async (email) => {
    return await api.post(
      '/auth/forgot-password',
      { email },
      { skipAuth: true, ignoreUnauthorized: true }
    );
  };

  const verifyResetOtp = async (email, otp) => {
    return await api.post(
      '/auth/verify-reset-otp',
      { email, otp },
      { skipAuth: true, ignoreUnauthorized: true }
    );
  };

  const resetPassword = async (email, resetToken, newPassword, confirmPassword) => {
    return await api.post(
      '/auth/reset-password',
      {
        email,
        reset_token: resetToken,
        new_password: newPassword,
        confirm_password: confirmPassword,
      },
      { skipAuth: true, ignoreUnauthorized: true }
    );
  };

  const refreshProfile = async () => {
    const res = await api.get('/auth/me');
    if (res.ok && res.data && res.data.user) {
      setUser(res.data.user);
      setSubscription(res.data.subscription || null);
      await storage.saveUserCache(res.data.user, res.data.subscription || null);
    }
    return res;
  };

  const logout = async () => {
    await api.post('/auth/logout', {}, { ignoreUnauthorized: true });
    await clearLocalAuth();
  };

  const value = {
    bootstrapping,
    user,
    subscription,
    isAuthenticated: Boolean(user),
    isDemo: Boolean(user && user.is_demo),
    isPremium: Boolean(subscription && subscription.is_premium),
    login,
    demoLogin,
    register,
    verifyEmail,
    resendEmailOtp,
    forgotPassword,
    verifyResetOtp,
    resetPassword,
    refreshProfile,
    logout,
    restoreSession,
  };

  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>;
}

export function useAuth() {
  const ctx = useContext(AuthContext);
  if (!ctx) {
    throw new Error('useAuth must be used inside AuthProvider');
  }
  return ctx;
}
