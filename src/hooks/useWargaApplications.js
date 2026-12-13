import { useEffect, useState } from 'react';
import { apiClient } from '../api/apiClient';

export default function useWargaApplications(enabled) {
  const [applications, setApplications] = useState([]);
  const [loading, setLoading] = useState(Boolean(enabled));
  const [error, setError] = useState('');
  const [reloadKey, setReloadKey] = useState(0);

  useEffect(() => {
    if (!enabled) {
      setApplications([]);
      setLoading(false);
      setError('');
      return undefined;
    }

    let active = true;
    setLoading(true);
    setError('');
    apiClient.get('/warga/applications')
      .then((payload) => {
        if (active) setApplications(Array.isArray(payload.data) ? payload.data : []);
      })
      .catch((requestError) => {
        if (active) setError(requestError.message || 'Daftar pengajuan tidak dapat dimuat.');
      })
      .finally(() => {
        if (active) setLoading(false);
      });

    return () => { active = false; };
  }, [enabled, reloadKey]);

  return {
    applications,
    loading,
    error,
    reload: () => setReloadKey((value) => value + 1)
  };
}
