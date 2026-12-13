import React, { useCallback, useEffect, useState } from 'react';
import { Search } from 'lucide-react';
import { apiClient } from '../../api/apiClient';
import { useApp } from '../../context/AppContext';
import PublicApplicationStatus from '../../components/common/PublicApplicationStatus';
import { Button } from '../../components/ui/button';
import { Input } from '../../components/ui/input';

export default function TrackingDetailView() {
  const { activeTicketNumber } = useApp();
  const [ticketNumber, setTicketNumber] = useState(activeTicketNumber || '');
  const [application, setApplication] = useState(null);
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState('');

  const trackTicket = useCallback(async (value) => {
    const ticket = String(value || '').trim();
    if (!ticket) {
      setError('Masukkan nomor tiket untuk melacak pengajuan.');
      setApplication(null);
      return;
    }

    setLoading(true);
    setError('');
    setApplication(null);
    try {
      const payload = await apiClient.get(`/public/applications/track/${encodeURIComponent(ticket)}`, { auth: false });
      setApplication(payload.data);
    } catch (requestError) {
      setError(requestError.status === 404
        ? 'Pengajuan tidak ditemukan. Periksa kembali nomor tiket.'
        : requestError.message || 'Status pengajuan tidak dapat dimuat.');
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    if (!activeTicketNumber) return;
    setTicketNumber(activeTicketNumber);
    trackTicket(activeTicketNumber);
  }, [activeTicketNumber, trackTicket]);

  const submit = (event) => {
    event.preventDefault();
    trackTicket(ticketNumber);
  };

  return (
    <section className="mx-auto max-w-3xl space-y-5 px-4 py-8 sm:px-6 sm:py-12">
      <header>
        <p className="text-sm font-semibold text-emerald-800 dark:text-emerald-300">Pelacakan pengajuan</p>
        <h1 className="mt-1 text-2xl font-bold text-foreground">Lacak status pengajuan</h1>
        <p className="mt-2 text-sm text-muted-foreground">Masukkan nomor tiket untuk melihat status dan tahapan pengajuan.</p>
      </header>

      <form className="flex flex-col gap-2 sm:flex-row" onSubmit={submit}>
        <div className="flex-1">
          <label htmlFor="track-ticket-number" className="sr-only">Nomor tiket</label>
          <Input
            id="track-ticket-number"
            value={ticketNumber}
            onChange={(event) => setTicketNumber(event.target.value)}
            autoCapitalize="characters"
            autoComplete="off"
            placeholder="Masukkan nomor tiket"
            aria-invalid={Boolean(error)}
            aria-describedby="track-ticket-error"
          />
        </div>
        <Button type="submit" size="lg" className="min-h-11" disabled={loading}>
          <Search size={16} className="mr-2" aria-hidden="true" />
          {loading ? 'Mencari...' : 'Lacak tiket'}
        </Button>
      </form>

      <div id="track-ticket-error" aria-live="polite">
        {error && <p className="rounded-lg border border-destructive/50 p-3 text-sm text-foreground" role="alert">{error}</p>}
      </div>
      {loading && <p role="status" className="text-sm text-muted-foreground">Memuat status pengajuan...</p>}
      {application && <PublicApplicationStatus application={application} />}
    </section>
  );
}
