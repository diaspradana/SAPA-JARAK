import { useEffect, useState } from 'react';
import { apiClient } from '../api/apiClient';

export default function useHamletOptions() {
  const [hamlets, setHamlets] = useState([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');

  useEffect(() => {
    let active = true;

    const fetchHamlets = async () => {
      try {
        const payload = await apiClient.get('/public/hamlets', { auth: false });
        if (!Array.isArray(payload.data)) throw new Error('Data dusun dan RT/RW gagal dimuat dari server.');
        if (active) setHamlets(payload.data);
      } catch (requestError) {
        if (active) setError(requestError.message || 'Data dusun dan RT/RW gagal dimuat dari server.');
      } finally {
        if (active) setLoading(false);
      }
    };

    fetchHamlets();
    return () => { active = false; };
  }, []);

  return { hamlets, loading, error };
}
