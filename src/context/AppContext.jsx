import React, { createContext, useContext } from 'react';
import { AuthProvider, useAuth } from './AuthContext';
import { RoleDataProvider, useRoleData } from './RoleDataContext';
import { UIProvider, useUI } from './UIContext';

const AppContext = createContext(null);

function AppBridge({ children }) {
  const auth = useAuth();
  const roleData = useRoleData();
  const ui = useUI();

  const value = {
    ...auth,
    ...roleData,
    ...ui,
    notifications: [],
    activeWhatsAppModal: null,
    setActiveWhatsAppModal() {},
    async refreshServerData() {
      try {
        await roleData.refreshApplications();
        ui.showToast('Data terbaru berhasil dimuat dari server.', 'success');
      } catch (error) {
        ui.showToast(error.message || 'Data server gagal dimuat.', 'error');
      }
    }
  };

  return <AppContext.Provider value={value}>{children}</AppContext.Provider>;
}

export function AppProvider({ children }) {
  return (
    <UIProvider>
      <AuthProvider>
        <RoleDataProvider>
          <AppBridge>{children}</AppBridge>
        </RoleDataProvider>
      </AuthProvider>
    </UIProvider>
  );
}

export function useApp() {
  const context = useContext(AppContext);
  if (!context) throw new Error('useApp must be used within an AppProvider');
  return context;
}
