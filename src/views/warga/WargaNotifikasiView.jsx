import React, { useEffect, useState } from 'react';
import { apiClient } from '../../api/apiClient';
import { useAuth } from '../../context/AuthContext';
import { Button } from '../../components/ui/button';

const EVENT_LABELS = {
  APPLICATION_RECEIVED: 'Pengajuan diterima',
  APPLICATION_RETURNED: 'Pengajuan perlu dilengkapi',
  APPLICATION_REJECTED: 'Pengajuan ditolak',
  APPLICATION_VERIFIED: 'Pengajuan diverifikasi',
  APPLICATION_FORWARDED: 'Pengajuan diteruskan ke dinas',
  OTP_VERIFICATION: 'Verifikasi WhatsApp'
};

const DELIVERY_LABELS = {
  QUEUED: 'Menunggu pengiriman',
  SENT: 'Terkirim',
  FAILED: 'Tidak terkirim'
};

function formatDate(value) {
  const date = new Date(value);
  return Number.isNaN(date.getTime())
    ? 'Waktu tidak tersedia'
    : date.toLocaleString('id-ID', { dateStyle: 'medium', timeStyle: 'short' });
}

export default function WargaNotifikasiView() {
  const { currentUser } = useAuth();
  const [notifications, setNotifications] = useState([]);
  const [loading, setLoading] = useState(Boolean(currentUser?.phoneVerified));
  const [error, setError] = useState('');
  const [reloadKey, setReloadKey] = useState(0);

  useEffect(() => {
    if (!currentUser?.phoneVerified) {
      setNotifications([]);
      setLoading(false);
      return undefined;
    }

    let active = true;
    setLoading(true);
    setError('');
    apiClient.get('/warga/notifications')
      .then((payload) => {
        if (active) setNotifications(Array.isArray(payload.data) ? payload.data : []);
      })
      .catch((requestError) => {
        if (active) setError(requestError.message || 'Notifikasi tidak dapat dimuat.');
      })
      .finally(() => {
        if (active) setLoading(false);
      });

    return () => { active = false; };
  }, [currentUser?.phoneVerified, reloadKey]);

  return (
    <section className="space-y-4 p-4 sm:p-6">
      <header className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h1 className="text-xl font-bold text-foreground">Notifikasi</h1>
          <p className="mt-1 text-sm text-muted-foreground">Ringkasan status pemberitahuan dari sistem.</p>
        </div>
        <Button type="button" variant="outline" size="lg" disabled={loading} onClick={() => setReloadKey((value) => value + 1)}>
          Muat ulang
        </Button>
      </header>
      {loading && <p role="status" className="text-sm text-muted-foreground">Memuat notifikasi...</p>}
      {error && <p role="alert" className="rounded-lg border border-destructive/50 p-3 text-sm">{error}</p>}
      {!loading && !error && notifications.length === 0 && (
        <p className="rounded-lg bg-muted/40 p-4 text-sm text-muted-foreground">Belum ada notifikasi.</p>
      )}
      {!loading && !error && notifications.length > 0 && (
        <ul className="space-y-2">
          {notifications.map((notification) => (
            <li key={notification.id} className="rounded-lg border border-border p-3">
              <p className="font-semibold text-foreground">{EVENT_LABELS[notification.event_type] || 'Pembaruan pengajuan'}</p>
              <p className="mt-1 text-sm text-muted-foreground">
                Status pemberitahuan: {DELIVERY_LABELS[notification.status] || notification.status}
              </p>
              <time className="mt-1 block text-xs text-muted-foreground">{formatDate(notification.created_at)}</time>
            </li>
          ))}
        </ul>
      )}
    </section>
  );
}
