import React, { createContext, useCallback, useContext, useEffect, useState } from 'react';
import {
  showAlert as swalAlert,
  showConfirm as swalConfirm,
  showToast as swalToast,
  showWhatsAppAlert as swalWhatsAppAlert
} from '../utils/sweetalert';

const UIContext = createContext(null);
const STORAGE_KEY_THEME = 'sapa_jarak_theme_v1';
const STORAGE_KEY_LOWBW = 'sapa_jarak_lowbw_v1';
const STORAGE_KEY_CURRENT_VIEW = 'sapa_jarak_current_view_v1';
const STORAGE_KEY_WARGA_VIEW = 'sapa_jarak_warga_view_v1';
const CURRENT_VIEWS = ['home', 'login', 'register', 'register_staff', 'ajukan', 'lacak', 'kasun_dashboard', 'desa_dashboard', 'warga_dashboard'];
const WARGA_VIEWS = ['beranda', 'ajukan', 'status', 'riwayat', 'notifikasi', 'profil'];

function readSessionChoice(key, choices, fallback) {
  try {
    const saved = sessionStorage.getItem(key);
    return choices.includes(saved) ? saved : fallback;
  } catch {
    return fallback;
  }
}

function hasSavedCurrentView() {
  try {
    const saved = sessionStorage.getItem(STORAGE_KEY_CURRENT_VIEW);
    return CURRENT_VIEWS.includes(saved) && saved !== 'home';
  } catch {
    return false;
  }
}

export function UIProvider({ children }) {
  const [theme, setTheme] = useState(() => {
    try {
      const saved = localStorage.getItem(STORAGE_KEY_THEME);
      if (saved === 'dark' || saved === 'light') return saved;
      return window.matchMedia?.('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
    } catch {
      return 'light';
    }
  });
  const [lowBandwidthMode, setLowBandwidthMode] = useState(() => {
    try {
      return localStorage.getItem(STORAGE_KEY_LOWBW) === 'true';
    } catch {
      return false;
    }
  });
  const [currentView, setCurrentView] = useState(() => readSessionChoice(STORAGE_KEY_CURRENT_VIEW, CURRENT_VIEWS, 'home'));
  const [wargaView, setWargaView] = useState(() => readSessionChoice(STORAGE_KEY_WARGA_VIEW, WARGA_VIEWS, 'beranda'));
  const [hasStoredCurrentView] = useState(hasSavedCurrentView);
  const [activeTicketNumber, setActiveTicketNumber] = useState(null);
  const [toastMessage, setToastMessage] = useState(null);
  const [isNotifDrawerOpen, setIsNotifDrawerOpen] = useState(false);
  const [loginRole, setLoginRole] = useState('warga');

  useEffect(() => {
    try {
      localStorage.setItem(STORAGE_KEY_THEME, theme);
      document.documentElement.classList.toggle('dark', theme === 'dark');
    } catch {
      // Theme preference is optional when browser storage is unavailable.
    }
  }, [theme]);

  useEffect(() => {
    try {
      localStorage.setItem(STORAGE_KEY_LOWBW, String(lowBandwidthMode));
      document.body.classList.toggle('low-bandwidth-active', lowBandwidthMode);
    } catch {
      // Low-bandwidth preference is optional when browser storage is unavailable.
    }
  }, [lowBandwidthMode]);

  useEffect(() => {
    try {
      sessionStorage.setItem(STORAGE_KEY_CURRENT_VIEW, currentView);
      sessionStorage.setItem(STORAGE_KEY_WARGA_VIEW, wargaView);
    } catch {
      // Session navigation is optional when browser storage is unavailable.
    }
  }, [currentView, wargaView]);

  useEffect(() => {
    const clearUserUiState = () => {
      setActiveTicketNumber(null);
      setWargaView('beranda');
      setIsNotifDrawerOpen(false);
    };
    window.addEventListener('sapa-jarak:clear-user-data', clearUserUiState);
    return () => window.removeEventListener('sapa-jarak:clear-user-data', clearUserUiState);
  }, []);

  const showToast = useCallback((message, type = 'success') => swalToast(message, type), []);
  const toggleTheme = useCallback(() => {
    setTheme((previous) => {
      const next = previous === 'dark' ? 'light' : 'dark';
      showToast(next === 'dark' ? 'Mode gelap diaktifkan' : 'Mode terang diaktifkan', 'info');
      return next;
    });
  }, [showToast]);
  const openLogin = useCallback((role = 'warga') => {
    setLoginRole(role);
    setCurrentView('login');
    window.scrollTo({ top: 0, behavior: 'smooth' });
  }, []);
  const openRegisterAccount = useCallback(() => {
    setCurrentView('register');
    window.scrollTo({ top: 0, behavior: 'smooth' });
  }, []);

  const value = {
    theme,
    toggleTheme,
    lowBandwidthMode,
    setLowBandwidthMode,
    currentView,
    setCurrentView,
    hasStoredCurrentView,
    wargaView,
    setWargaView,
    activeTicketNumber,
    setActiveTicketNumber,
    toastMessage,
    showToast,
    showAlert: swalAlert,
    showConfirm: swalConfirm,
    showWhatsAppAlert: swalWhatsAppAlert,
    isNotifDrawerOpen,
    setIsNotifDrawerOpen,
    loginRole,
    setLoginRole,
    openLogin,
    openRegisterAccount
  };

  return <UIContext.Provider value={value}>{children}</UIContext.Provider>;
}

export function useUI() {
  const context = useContext(UIContext);
  if (!context) throw new Error('useUI must be used within a UIProvider');
  return context;
}
