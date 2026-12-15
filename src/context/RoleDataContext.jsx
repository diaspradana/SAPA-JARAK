import React, { createContext, useCallback, useContext, useEffect, useRef, useState } from 'react';
import { apiClient } from '../api/apiClient';
import { useAuth } from './AuthContext';

const RoleDataContext = createContext(null);

function unwrapItems(payload) {
  const data = payload?.data;
  if (Array.isArray(data)) return data;
  if (Array.isArray(data?.data)) return data.data;
  if (Array.isArray(data?.applications)) return data.applications;
  if (Array.isArray(data?.items)) return data.items;
  return null;
}

function toSummary(application) {
  return {
    id: application.id,
    ticketNumber: application.ticket_number || '',
    assistanceType: application.assistance_type || '',
    status: application.status || '',
    submittedAt: application.submitted_at || application.created_at || null
  };
}

function endpointForRole(role) {
  if (role === 'public') return '/warga/applications';
  if (role === 'kasun') return '/kasun/queue';
  if (role === 'admin') return '/desa/dashboard';
  return null;
}

export function RoleDataProvider({ children }) {
  const { currentUser } = useAuth();
  const [applicationSummaries, setApplicationSummaries] = useState([]);
  const [syncStatus, setSyncStatus] = useState('idle');
  const [syncError, setSyncError] = useState('');
  const [lastSyncedAt, setLastSyncedAt] = useState(null);
  const requestSequence = useRef(0);

  const clearRoleData = useCallback(() => {
    requestSequence.current += 1;
    setApplicationSummaries([]);
    setSyncStatus('idle');
    setSyncError('');
    setLastSyncedAt(null);
  }, []);

  const refreshApplications = useCallback(async () => {
    const endpoint = endpointForRole(currentUser?.role);
    if (!endpoint) {
      clearRoleData();
      throw new Error('Silakan masuk untuk memuat data pengajuan.');
    }
    const requestId = ++requestSequence.current;
    setSyncStatus('syncing');
    try {
      const payload = await apiClient.get(endpoint);
      const items = unwrapItems(payload);
      if (!items) throw new Error('Format data pengajuan dari server tidak sesuai.');
      const summaries = items.map(toSummary);
      if (requestId !== requestSequence.current) {
        throw new Error('Permintaan data dibatalkan karena sesi berubah.');
      }
      setApplicationSummaries(summaries);
      setSyncStatus('synced');
      setSyncError('');
      setLastSyncedAt(new Date().toISOString());
      return summaries;
    } catch (error) {
      if (requestId === requestSequence.current) {
        setSyncStatus('error');
        setSyncError(error.message);
      }
      throw error;
    }
  }, [clearRoleData, currentUser?.role]);

  useEffect(() => {
    if (!currentUser) clearRoleData();
  }, [clearRoleData, currentUser]);

  useEffect(() => {
    window.addEventListener('sapa-jarak:clear-user-data', clearRoleData);
    return () => window.removeEventListener('sapa-jarak:clear-user-data', clearRoleData);
  }, [clearRoleData]);

  return (
    <RoleDataContext.Provider value={{
      applicationSummaries,
      syncStatus,
      syncError,
      lastSyncedAt,
      refreshApplications
    }}>
      {children}
    </RoleDataContext.Provider>
  );
}

export function useRoleData() {
  const context = useContext(RoleDataContext);
  if (!context) throw new Error('useRoleData must be used within a RoleDataProvider');
  return context;
}
