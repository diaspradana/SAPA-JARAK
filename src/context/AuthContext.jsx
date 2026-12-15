import React, { createContext, useCallback, useContext, useEffect, useState } from 'react';
import { apiClient } from '../api/apiClient';
import { defaultViewForRole } from '../routing/roleAccess';
import { useUI } from './UIContext';

const AuthContext = createContext(null);
const LEGACY_USER_KEY = 'sapa_jarak_user_v1';
const LEGACY_ROLE_KEY = 'sapa_jarak_role_v1';

function mapAuthenticatedUser(user) {
  const role = user?.role;
  return {
    id: user?.id,
    name: user?.name || '',
    email: user?.email || '',
    role,
    phoneVerified: user?.phone_verified === true,
    roleLabel: role === 'admin'
      ? 'Pemerintah Desa'
      : role === 'kasun'
        ? `Kepala Dusun${user?.hamlet?.name ? ` · ${user.hamlet.name}` : ''}`
        : 'Warga',
    hamletId: user?.hamlet_id || user?.hamlet?.id || null,
    hamletName: user?.hamlet?.name || '',
    avatarInitials: String(user?.name || '')
      .split(/\s+/)
      .filter(Boolean)
      .slice(0, 2)
      .map((part) => part[0])
      .join('')
      .toUpperCase()
  };
}

function clearLegacyProfileStorage() {
  try {
    localStorage.removeItem(LEGACY_USER_KEY);
    localStorage.removeItem(LEGACY_ROLE_KEY);
    sessionStorage.removeItem('readNotifIds');
  } catch {
    // Continue with the in-memory session if browser storage is unavailable.
  }
}

export function AuthProvider({ children }) {
  const { setCurrentView, hasStoredCurrentView, setLoginRole, showToast } = useUI();
  const [currentUser, setCurrentUser] = useState(null);
  const [authLoading, setAuthLoading] = useState(Boolean(apiClient.getToken()));

  const clearSession = useCallback(() => {
    try {
      apiClient.clearToken();
    } catch {
      // In-memory session cleanup must still complete if storage is unavailable.
    }
    clearLegacyProfileStorage();
    setCurrentUser(null);
    window.dispatchEvent(new Event('sapa-jarak:clear-user-data'));
  }, []);

  const handleUnauthorized = useCallback(() => {
    clearSession();
    setCurrentView('login');
    setLoginRole('warga');
    showToast('Sesi berakhir, silakan masuk kembali', 'warning');
  }, [clearSession, setCurrentView, setLoginRole, showToast]);

  useEffect(() => {
    clearLegacyProfileStorage();
    apiClient.setUnauthorizedHandler(handleUnauthorized);
    return () => apiClient.setUnauthorizedHandler(null);
  }, [handleUnauthorized]);

  useEffect(() => {
    const token = apiClient.getToken();
    if (!token) {
      setAuthLoading(false);
      return undefined;
    }

    let active = true;
    apiClient.get('/auth/me')
      .then((payload) => {
        if (!active) return;
        const user = mapAuthenticatedUser(payload.data);
        setCurrentUser(user);
        if (!hasStoredCurrentView) setCurrentView(defaultViewForRole(user.role));
      })
      .catch((error) => {
        if (!active) return;
        if (apiClient.getToken()) showToast(error.message || 'Sesi tidak dapat dipulihkan. Silakan masuk kembali.', 'error');
      })
      .finally(() => {
        if (active) setAuthLoading(false);
      });

    return () => {
      active = false;
    };
  }, [handleUnauthorized, hasStoredCurrentView, setCurrentView, showToast]);

  const acceptAuthenticatedPayload = (payload) => {
    if (payload.data?.access_token) apiClient.setToken(payload.data.access_token);
    const user = mapAuthenticatedUser(payload.data?.user);
    setCurrentUser(user);
    setCurrentView(user.role === 'public'
      ? 'warga_dashboard'
      : user.role === 'kasun'
        ? 'kasun_dashboard'
        : 'desa_dashboard');
    return user;
  };

  const login = async (identifier, password) => {
    const payload = await apiClient.post('/auth/login', {
      login: String(identifier || '').trim(),
      password
    }, { auth: false });
    const user = acceptAuthenticatedPayload(payload);
    showToast(`Berhasil masuk. Selamat datang, ${user.name}.`, 'success');
    return user;
  };

  const registerWarga = async (formData) => {
    const payload = await apiClient.post('/auth/register', {
      name: formData.name,
      phone: formData.phone,
      email: formData.email || null,
      password: formData.password,
      hamlet_id: formData.hamletId,
      nik: formData.nik,
      kk_number: formData.kkNumber,
      rt: formData.rt,
      rw: formData.rw,
      address: formData.address
    }, { auth: false });
    const user = acceptAuthenticatedPayload(payload);
    showToast(payload.message || 'Pendaftaran warga berhasil.', 'success');
    return user;
  };

  const registerStaff = async (formData) => {
    try {
      const payload = await apiClient.post('/auth/register-staff', {
        name: formData.name,
        phone: formData.phone,
        email: formData.email || null,
        password: formData.password,
        role: 'admin',
        invitation_code: formData.invitationCode || null
      }, { auth: false });
      if (payload.data?.access_token) {
        const user = acceptAuthenticatedPayload(payload);
        showToast(payload.message || 'Pendaftaran berhasil.', 'success');
        return { user, message: payload.message || '' };
      }
      return { user: null, message: payload.message || 'Pendaftaran diterima.' };
    } catch (error) {
      if (error.status !== 429) {
        error.message = 'Pendaftaran petugas tidak dapat diproses dengan data tersebut.';
      }
      error.fieldErrors = {};
      throw error;
    }
  };

  const updatePassword = async (currentPassword, newPassword) => apiClient.put('/auth/password', {
    current_password: currentPassword,
    new_password: newPassword,
    new_password_confirmation: newPassword
  });

  const refreshCurrentUser = useCallback(async () => {
    const payload = await apiClient.get('/auth/me');
    const user = mapAuthenticatedUser(payload.data);
    setCurrentUser(user);
    return user;
  }, []);

  const updateProfile = async (profile) => {
    const payload = await apiClient.put('/warga/profile', profile);
    await refreshCurrentUser();
    return payload;
  };

  const logout = async () => {
    let requestFailed = false;
    if (apiClient.getToken()) {
      try {
        await apiClient.post('/auth/logout', {});
      } catch (error) {
        if (error.status === 401 || !apiClient.getToken()) {
          clearSession();
          return;
        }
        requestFailed = true;
      }
    }
    clearSession();
    setCurrentView('home');
    showToast(
      requestFailed
        ? 'Sesi di perangkat ini telah dihapus. Server tidak dapat dihubungi.'
        : 'Anda telah keluar dari akun.',
      requestFailed ? 'warning' : 'info'
    );
  };

  const logoutAll = async () => {
    let requestFailed = false;
    if (apiClient.getToken()) {
      try {
        await apiClient.post('/auth/logout-all', {});
      } catch (error) {
        if (error.status === 401 || !apiClient.getToken()) {
          clearSession();
          return;
        }
        requestFailed = true;
      }
    }
    clearSession();
    setCurrentView('home');
    showToast(
      requestFailed
        ? 'Sesi di perangkat ini telah dihapus. Server tidak dapat dihubungi.'
        : 'Semua sesi akun telah diakhiri.',
      requestFailed ? 'warning' : 'info'
    );
  };

  const value = {
    currentUser,
    authLoading,
    login,
    registerWarga,
    registerStaff,
    refreshCurrentUser,
    updateProfile,
    updatePassword,
    logout,
    logoutAll
  };

  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>;
}

export function useAuth() {
  const context = useContext(AuthContext);
  if (!context) throw new Error('useAuth must be used within an AuthProvider');
  return context;
}
