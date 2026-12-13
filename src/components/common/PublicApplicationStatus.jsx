import React from 'react';
import { APPLICATION_STATUSES } from '../../data/applicationConstants';
import StatusBadge from './StatusBadge';

const MILESTONES = [
  { status: 'SUBMITTED', label: 'Diajukan' },
  { status: 'SURVEYED', label: 'Disurvei Kasun' },
  { status: 'VERIFIED', label: 'Diverifikasi Desa' },
  { status: 'FORWARDED', label: 'Diteruskan ke Dinas' }
];

const NEXT_ACTIONS = {
  SUBMITTED: 'Pengajuan sudah diterima. Tunggu informasi survei dari Kasun.',
  SURVEYED: 'Survei selesai. Pengajuan menunggu verifikasi Pemerintah Desa.',
  NEEDS_COMPLETION: 'Hubungi Pemerintah Desa untuk mengetahui dokumen atau informasi yang perlu dilengkapi.',
  VERIFIED: 'Pengajuan sudah diverifikasi dan menunggu penerusan ke dinas.',
  FORWARDED: 'Pengajuan sudah diteruskan ke dinas. Tunggu tindak lanjut berikutnya.',
  REJECTED: 'Pengajuan ditolak. Hubungi Pemerintah Desa jika memerlukan penjelasan.'
};

function formatDate(value) {
  if (!value) return '';
  const date = new Date(value);
  return Number.isNaN(date.getTime())
    ? ''
    : date.toLocaleString('id-ID', { dateStyle: 'medium', timeStyle: 'short' });
}

function historyEntryFor(history, status) {
  return history.filter((entry) => entry?.status === status).slice(-1)[0];
}

export default function PublicApplicationStatus({ application }) {
  if (!application) return null;

  const history = Array.isArray(application.status_history) ? application.status_history : [];
  const reachedStatuses = new Set(history.map((entry) => entry?.status).filter(Boolean));
  reachedStatuses.add(application.status);
  if (['NEEDS_COMPLETION', 'VERIFIED', 'FORWARDED'].includes(application.status)) {
    reachedStatuses.add('SURVEYED');
  }
  if (['VERIFIED', 'FORWARDED'].includes(application.status)) {
    reachedStatuses.add('VERIFIED');
  }
  const currentLabel = application.status_label
    || APPLICATION_STATUSES[application.status]?.label
    || 'Status pengajuan';

  return (
    <section className="space-y-5 rounded-xl border border-border bg-card p-4 sm:p-6" aria-label="Detail status pengajuan">
      <header className="space-y-2">
        <p className="text-xs font-semibold uppercase tracking-wide text-muted-foreground">Nomor tiket</p>
        <p className="break-all text-xl font-bold text-foreground sm:text-2xl">{application.ticket_number}</p>
        <div className="flex flex-wrap items-center gap-2">
          <StatusBadge status={application.status} label={currentLabel} />
          <span className="text-sm text-muted-foreground">{application.assistance_type_label}</span>
        </div>
        <p className="text-sm text-muted-foreground">
          Diajukan: {formatDate(application.submitted_at) || 'Tanggal tidak tersedia'}
        </p>
      </header>

      <p className="rounded-lg bg-muted/50 p-3 text-sm text-foreground" aria-live="polite">
        {NEXT_ACTIONS[application.status] || 'Pantau perkembangan pengajuan melalui nomor tiket ini.'}
      </p>

      {(application.status === 'NEEDS_COMPLETION' || application.status === 'REJECTED') && (
        <div className="rounded-lg border border-amber-500/50 p-3 text-sm">
          <StatusBadge status={application.status} label={currentLabel} />
          <p className="mt-2">{NEXT_ACTIONS[application.status]}</p>
        </div>
      )}

      <div>
        <h3 className="mb-3 text-sm font-bold text-foreground">Tahapan pengajuan</h3>
        <ol className="space-y-3">
          {MILESTONES.map((milestone) => {
            const entry = historyEntryFor(history, milestone.status);
            const completed = reachedStatuses.has(milestone.status);
            const date = milestone.status === 'FORWARDED'
              ? formatDate(application.forwarded_at) || formatDate(entry?.tanggal)
              : formatDate(entry?.tanggal);
            return (
              <li key={milestone.status} className="flex gap-3">
                <span
                  className={`mt-0.5 flex h-6 w-6 shrink-0 items-center justify-center rounded-full border text-xs font-bold ${completed ? 'border-emerald-700 bg-emerald-700 text-white' : 'border-border bg-background text-muted-foreground'}`}
                  aria-hidden="true"
                >
                  {completed ? '✓' : '·'}
                </span>
                <div className="min-w-0">
                  <p className="text-sm font-semibold text-foreground">{milestone.label}</p>
                  <p className="text-xs text-muted-foreground">
                    {completed ? (date || 'Selesai') : 'Menunggu'}
                  </p>
                </div>
              </li>
            );
          })}
        </ol>
      </div>

      {history.some((entry) => ['NEEDS_COMPLETION', 'REJECTED'].includes(entry?.status)) && (
        <div>
          <h3 className="mb-2 text-sm font-bold text-foreground">Pembaruan status</h3>
          <ol className="space-y-2">
            {history.filter((entry) => ['NEEDS_COMPLETION', 'REJECTED'].includes(entry?.status)).map((entry, index) => (
              <li key={`${entry.status}-${entry.tanggal || index}`} className="flex flex-wrap items-center gap-2 text-sm">
                <StatusBadge status={entry.status} label={entry.label} size="sm" />
                {formatDate(entry.tanggal) && <time className="text-xs text-muted-foreground">{formatDate(entry.tanggal)}</time>}
              </li>
            ))}
          </ol>
        </div>
      )}

      {application.forwarded_to_name && (
        <div className="rounded-lg border border-border p-3 text-sm">
          <p className="font-semibold text-foreground">Diteruskan kepada {application.forwarded_to_name}</p>
          {formatDate(application.forwarded_at) && (
            <p className="mt-1 text-xs text-muted-foreground">Tanggal penerusan: {formatDate(application.forwarded_at)}</p>
          )}
        </div>
      )}
    </section>
  );
}
