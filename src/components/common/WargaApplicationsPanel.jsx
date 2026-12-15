import React, { useState } from 'react';
import { useAuth } from '../../context/AuthContext';
import PublicApplicationStatus from './PublicApplicationStatus';
import StatusBadge from './StatusBadge';
import useWargaApplications from '../../hooks/useWargaApplications';
import { Button } from '../ui/button';

export default function WargaApplicationsPanel({ history = false }) {
  const { currentUser } = useAuth();
  const { applications, loading, error, reload } = useWargaApplications(currentUser?.phoneVerified);
  const [selectedTicket, setSelectedTicket] = useState('');

  const selectedApplication = applications.find((item) => item.ticket_number === selectedTicket)
    || applications[0]
    || null;

  return (
    <section className="space-y-4 p-4 sm:p-6">
      <header className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h1 className="text-xl font-bold text-foreground">{history ? 'Riwayat pengajuan' : 'Status pengajuan'}</h1>
          <p className="mt-1 text-sm text-muted-foreground">Informasi yang ditampilkan hanya status dan nomor tiket.</p>
        </div>
        <Button type="button" variant="outline" size="lg" onClick={reload} disabled={loading}>Muat ulang</Button>
      </header>

      {loading && <p role="status" className="text-sm text-muted-foreground">Memuat daftar pengajuan...</p>}
      {error && (
        <div className="rounded-lg border border-destructive/50 p-3 text-sm" role="alert">
          <p>{error}</p>
          <Button type="button" variant="outline" size="lg" className="mt-2" onClick={reload}>Coba lagi</Button>
        </div>
      )}
      {!loading && !error && applications.length === 0 && (
        <p className="rounded-lg bg-muted/40 p-4 text-sm text-muted-foreground">Belum ada pengajuan untuk ditampilkan.</p>
      )}

      {!loading && !error && applications.length > 0 && (
        <div className="grid gap-4 lg:grid-cols-[minmax(0,0.8fr)_minmax(0,1.2fr)]">
          <ul className="space-y-2" aria-label="Daftar pengajuan">
            {applications.map((application) => (
              <li key={application.ticket_number}>
                <button
                  type="button"
                  onClick={() => setSelectedTicket(application.ticket_number)}
                  aria-current={selectedApplication?.ticket_number === application.ticket_number ? 'true' : undefined}
                  className={`min-h-16 w-full rounded-lg border p-3 text-left focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring ${selectedApplication?.ticket_number === application.ticket_number ? 'border-primary bg-primary/5' : 'border-border hover:bg-muted/40'}`}
                >
                  <span className="block break-all text-sm font-semibold text-foreground">{application.ticket_number}</span>
                  <span className="mt-1 block text-xs text-muted-foreground">{application.assistance_type_label}</span>
                  <span className="mt-2 block">
                    <StatusBadge status={application.status} label={application.status_label} size="sm" />
                  </span>
                </button>
              </li>
            ))}
          </ul>
          <PublicApplicationStatus application={selectedApplication} />
        </div>
      )}
    </section>
  );
}
