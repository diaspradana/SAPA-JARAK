import React, { useCallback, useEffect, useState } from 'react';
import { ChevronLeft, ChevronRight, ClipboardList, RefreshCw } from 'lucide-react';
import { apiClient } from '../../api/apiClient';
import { APPLICATION_STATUSES, ASSISTANCE_TYPES } from '../../data/applicationConstants';
import { useApp } from '../../context/AppContext';
import { Button } from '../../components/ui/button';
import StatusBadge from '../../components/common/StatusBadge';
import KasunApplicationDetailView from './KasunApplicationDetailView';
import KasunSurveyView from './KasunSurveyView';
import KasunCompleteDataView from './KasunCompleteDataView';

const QUEUE_STATUSES = ['SUBMITTED', 'NEEDS_COMPLETION'];
const KASUN_VIEW_STORAGE_KEY = 'sapa_jarak_kasun_view_v1';

function readKasunView() {
  try {
    return sessionStorage.getItem(KASUN_VIEW_STORAGE_KEY) === 'history' ? 'history' : 'queue';
  } catch {
    return 'queue';
  }
}

function formatDate(value) {
  if (!value) return 'Tanggal tidak tersedia';
  const date = new Date(value);
  return Number.isNaN(date.getTime())
    ? 'Tanggal tidak tersedia'
    : date.toLocaleString('id-ID', { dateStyle: 'medium', timeStyle: 'short' });
}

function statusMessage(error) {
  if (error.status === 403) return 'Antrean ini tidak dapat diakses untuk akun Anda.';
  if (error.status === 404) return 'Antrean tidak ditemukan.';
  if (error.status === 422) return error.message || 'Filter antrean tidak valid.';
  return error.message || 'Antrean tidak dapat dimuat.';
}

export default function KasunDashboardView() {
  const { showToast } = useApp();
  const [mode, setMode] = useState(readKasunView);
  const [selectedId, setSelectedId] = useState(null);
  const [assistanceType, setAssistanceType] = useState('');
  const [statusFilter, setStatusFilter] = useState('');
  const [page, setPage] = useState(1);
  const [queue, setQueue] = useState([]);
  const [meta, setMeta] = useState({ current_page: 1, last_page: 1, per_page: 15, total: 0 });
  const [counts, setCounts] = useState({ total: 0, submitted: 0, needs_completion: 0 });
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [reloadKey, setReloadKey] = useState(0);
  const [surveys, setSurveys] = useState([]);
  const [historyMeta, setHistoryMeta] = useState({ current_page: 1, last_page: 1, per_page: 15, total: 0 });
  const [historyPage, setHistoryPage] = useState(1);
  const [historyLoading, setHistoryLoading] = useState(false);
  const [historyError, setHistoryError] = useState('');
  const [historyReloadKey, setHistoryReloadKey] = useState(0);

  const reloadQueue = useCallback(() => setReloadKey((value) => value + 1), []);

  useEffect(() => {
    try {
      sessionStorage.setItem(KASUN_VIEW_STORAGE_KEY, mode === 'history' ? 'history' : 'queue');
    } catch {
      // Remembering the active Kasun page is optional.
    }
  }, [mode]);

  useEffect(() => {
    if (mode === 'history') return undefined;
    let active = true;
    setLoading(true);
    setError('');
    const params = new URLSearchParams({ page: String(page), per_page: '15' });
    if (statusFilter) params.set('status', statusFilter);

    apiClient.get(`/kasun/queue?${params.toString()}`)
      .then((payload) => {
        if (!active) return;
        setQueue(Array.isArray(payload.data) ? payload.data : []);
        setMeta(payload.meta || { current_page: page, last_page: 1, per_page: 15, total: 0 });
        setCounts(payload.counts || { total: 0, submitted: 0, needs_completion: 0 });
      })
      .catch((requestError) => {
        if (active) setError(statusMessage(requestError));
      })
      .finally(() => {
        if (active) setLoading(false);
      });

    return () => { active = false; };
  }, [mode, page, statusFilter, reloadKey]);

  useEffect(() => {
    if (mode !== 'history') return undefined;
    let active = true;
    setHistoryLoading(true);
    setHistoryError('');
    apiClient.get(`/kasun/survey-history?page=${historyPage}&per_page=15`)
      .then((payload) => {
        if (!active) return;
        setSurveys(Array.isArray(payload.data) ? payload.data : []);
        setHistoryMeta(payload.meta || { current_page: historyPage, last_page: 1, per_page: 15, total: 0 });
      })
      .catch((requestError) => {
        if (active) setHistoryError(requestError.message || 'Riwayat survei gagal dimuat.');
      })
      .finally(() => {
        if (active) setHistoryLoading(false);
      });

    return () => { active = false; };
  }, [mode, historyPage, historyReloadKey]);

  const openDetail = (applicationId) => {
    setSelectedId(applicationId);
    setMode('detail');
  };

  const returnToQueue = () => {
    setMode('queue');
    setSelectedId(null);
    setAssistanceType('');
  };

  const completeAction = (message) => {
    returnToQueue();
    reloadQueue();
    showToast(message, 'success');
  };

  if (mode === 'detail' && selectedId !== null) {
    return (
      <div className="mx-auto max-w-6xl px-4 py-6 sm:px-6">
        <div className="rounded-xl border border-border bg-card">
          <KasunApplicationDetailView
            applicationId={selectedId}
            onBack={returnToQueue}
            onSurvey={(type) => {
              setAssistanceType(type);
              setMode('survey');
            }}
            onCompleteData={() => setMode('complete')}
          />
        </div>
      </div>
    );
  }

  if (mode === 'survey' && selectedId !== null) {
    return (
      <div className="mx-auto max-w-4xl px-4 py-6 sm:px-6">
        <div className="rounded-xl border border-border bg-card">
          <KasunSurveyView
            applicationId={selectedId}
            assistanceType={assistanceType}
            onBack={() => setMode('detail')}
            onComplete={completeAction}
          />
        </div>
      </div>
    );
  }

  if (mode === 'complete' && selectedId !== null) {
    return (
      <div className="mx-auto max-w-4xl px-4 py-6 sm:px-6">
        <div className="rounded-xl border border-border bg-card">
          <KasunCompleteDataView
            applicationId={selectedId}
            onBack={() => setMode('detail')}
            onComplete={completeAction}
          />
        </div>
      </div>
    );
  }

  if (mode === 'history') {
    return (
      <section className="mx-auto max-w-6xl space-y-5 px-4 py-6 sm:px-6">
        <header className="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
          <div>
            <p className="text-sm font-semibold text-emerald-800 dark:text-emerald-300">Ruang kerja Kasun</p>
            <h1 className="mt-1 text-2xl font-bold text-foreground">Riwayat survei</h1>
            <p className="mt-1 text-sm text-muted-foreground">Hasil survei yang pernah Anda lakukan di dusun tugas Anda.</p>
          </div>
          <div className="flex gap-2">
            <Button type="button" variant="outline" size="lg" onClick={() => setMode('queue')}>
              Kembali ke antrean
            </Button>
            <Button type="button" variant="outline" size="lg" onClick={() => setHistoryReloadKey((value) => value + 1)} disabled={historyLoading}>
              <RefreshCw size={16} className="mr-2" aria-hidden="true" /> Muat ulang
            </Button>
          </div>
        </header>

        {historyLoading && <p role="status" className="text-sm text-muted-foreground">Memuat riwayat survei...</p>}
        {historyError && (
          <div className="rounded-lg border border-destructive/50 p-4" role="alert">
            <p className="text-sm">{historyError}</p>
            <Button type="button" variant="outline" size="lg" className="mt-3" onClick={() => setHistoryReloadKey((value) => value + 1)}>Coba lagi</Button>
          </div>
        )}
        {!historyLoading && !historyError && surveys.length === 0 && (
          <p className="rounded-lg bg-muted/40 p-4 text-sm text-muted-foreground">Belum ada riwayat survei.</p>
        )}
        {!historyLoading && !historyError && surveys.length > 0 && (
          <>
            <ul className="grid gap-3">
              {surveys.map((survey) => (
                <li key={survey.id} className="rounded-xl border border-border bg-card p-4 shadow-sm">
                  <div className="flex flex-wrap items-start justify-between gap-3">
                    <div className="min-w-0">
                      <p className="break-all font-bold text-foreground">{survey.ticket_number}</p>
                      <p className="mt-1 text-sm text-foreground">
                        {survey.assistance_type_label || survey.assistance_type}
                        {survey.beneficiary_name ? ` · ${survey.beneficiary_name}` : ''}
                      </p>
                      <p className="mt-1 text-xs text-muted-foreground">Disurvei {formatDate(survey.surveyed_at)}</p>
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                      <span className="rounded-full border border-border px-2.5 py-1 text-xs font-semibold text-foreground">
                        {survey.recommendation_label || survey.recommendation || 'Hasil tidak tersedia'}
                      </span>
                      <StatusBadge status={survey.status} label={survey.status_label} />
                    </div>
                  </div>
                  {survey.notes && <p className="mt-3 whitespace-pre-wrap text-sm text-muted-foreground">{survey.notes}</p>}
                  <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    className="mt-3"
                    onClick={() => openDetail(survey.application_id)}
                  >
                    Lihat pengajuan
                  </Button>
                </li>
              ))}
            </ul>
            <nav className="flex flex-wrap items-center justify-between gap-3 border-t border-border pt-4" aria-label="Paginasi riwayat survei">
              <p className="text-sm text-muted-foreground">
                Menampilkan {(historyPage - 1) * historyMeta.per_page + 1}–{Math.min(historyPage * historyMeta.per_page, historyMeta.total)} dari {historyMeta.total}
              </p>
              <div className="flex gap-2">
                <Button type="button" variant="outline" size="lg" onClick={() => setHistoryPage((value) => Math.max(1, value - 1))} disabled={historyLoading || historyPage <= 1}>
                  <ChevronLeft size={16} className="mr-1" aria-hidden="true" /> Sebelumnya
                </Button>
                <Button type="button" variant="outline" size="lg" onClick={() => setHistoryPage((value) => Math.min(historyMeta.last_page, value + 1))} disabled={historyLoading || historyPage >= historyMeta.last_page}>
                  Berikutnya <ChevronRight size={16} className="ml-1" aria-hidden="true" />
                </Button>
              </div>
            </nav>
          </>
        )}
      </section>
    );
  }

  const startIndex = meta.total === 0 ? 0 : (meta.current_page - 1) * meta.per_page + 1;
  const endIndex = Math.min(meta.current_page * meta.per_page, meta.total);

  return (
    <section className="mx-auto max-w-6xl space-y-5 px-4 py-6 sm:px-6">
      <header className="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
        <div>
          <p className="text-sm font-semibold text-emerald-800 dark:text-emerald-300">Ruang kerja Kasun</p>
          <h1 className="mt-1 text-2xl font-bold text-foreground">Antrean pengajuan</h1>
          <p className="mt-1 text-sm text-muted-foreground">Daftar pengajuan untuk dusun yang ditugaskan kepada Anda.</p>
        </div>
        <div className="flex flex-wrap gap-2">
          <Button type="button" variant="outline" size="lg" onClick={() => setMode('history')}>
            <ClipboardList size={16} className="mr-2" aria-hidden="true" /> Riwayat survei
          </Button>
          <Button type="button" variant="outline" size="lg" onClick={reloadQueue} disabled={loading}>
            <RefreshCw size={16} className="mr-2" aria-hidden="true" /> Muat ulang
          </Button>
        </div>
      </header>

      <div className="grid gap-3 sm:grid-cols-3">
        <div className="rounded-lg border border-border p-3">
          <p className="text-xs text-muted-foreground">Total antrean</p>
          <p className="mt-1 text-xl font-bold text-foreground">{counts.total}</p>
        </div>
        <div className="rounded-lg border border-border p-3">
          <p className="text-xs text-muted-foreground">Diajukan</p>
          <p className="mt-1 text-xl font-bold text-foreground">{counts.submitted}</p>
        </div>
        <div className="rounded-lg border border-border p-3">
          <p className="text-xs text-muted-foreground">Perlu dilengkapi</p>
          <p className="mt-1 text-xl font-bold text-foreground">{counts.needs_completion}</p>
        </div>
      </div>

      <div className="flex flex-col gap-2 sm:max-w-sm">
        <label htmlFor="kasun-queue-status" className="text-sm font-medium text-foreground">Filter status</label>
        <select
          id="kasun-queue-status"
          value={statusFilter}
          onChange={(event) => {
            setStatusFilter(event.target.value);
            setPage(1);
          }}
          className="min-h-11 w-full rounded-md border border-input bg-background px-3 text-sm text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
        >
          <option value="">Semua status</option>
          {QUEUE_STATUSES.map((status) => (
            <option key={status} value={status}>{APPLICATION_STATUSES[status].label}</option>
          ))}
        </select>
      </div>

      {loading && <p role="status" className="text-sm text-muted-foreground">Memuat antrean...</p>}
      {error && (
        <div className="rounded-lg border border-destructive/50 p-4" role="alert" aria-live="polite">
          <p className="text-sm">{error}</p>
          <Button type="button" variant="outline" size="lg" className="mt-3" onClick={reloadQueue}>Coba lagi</Button>
        </div>
      )}
      {!loading && !error && queue.length === 0 && (
        <p className="rounded-lg bg-muted/40 p-4 text-sm text-muted-foreground">Tidak ada pengajuan pada antrean ini.</p>
      )}

      {!loading && !error && queue.length > 0 && (
        <>
          <ul className="grid gap-3">
            {queue.map((application) => (
              <li key={application.id}>
                <button
                  type="button"
                  onClick={() => openDetail(application.id)}
                  className="grid min-h-24 w-full gap-3 rounded-xl border border-border bg-card p-4 text-left shadow-sm transition-colors hover:bg-muted/30 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring sm:grid-cols-[minmax(0,1fr)_auto] sm:items-center"
                >
                  <span className="min-w-0">
                    <span className="block break-all text-base font-bold text-foreground">{application.ticket_number}</span>
                    <span className="mt-1 block text-sm text-foreground">
                      {ASSISTANCE_TYPES[application.assistance_type]?.label || application.assistance_type_label}
                    </span>
                    <span className="mt-1 block break-words text-sm text-muted-foreground">
                      Penerima: {application.beneficiary_name || 'Nama belum tersedia'}
                    </span>
                    <span className="mt-1 block text-xs text-muted-foreground">
                      NIK: {application.nik_masked || 'Belum tersedia'} · {formatDate(application.submitted_at)}
                    </span>
                    {application.status_note && (
                      <span className="mt-2 inline-flex max-w-full rounded-md bg-amber-50 px-2 py-1 text-xs text-amber-950 dark:bg-amber-950/30 dark:text-amber-100">
                        Ada catatan: {application.status_note}
                      </span>
                    )}
                  </span>
                  <span className="flex items-center justify-between gap-3 sm:justify-end">
                    <StatusBadge status={application.status} label={application.status_label} />
                    <ChevronRight size={18} className="shrink-0 text-muted-foreground" aria-hidden="true" />
                  </span>
                </button>
              </li>
            ))}
          </ul>

          <nav className="flex flex-wrap items-center justify-between gap-3 border-t border-border pt-4" aria-label="Paginasi antrean">
            <p className="text-sm text-muted-foreground">
              Menampilkan {startIndex}–{endIndex} dari {meta.total}
            </p>
            <div className="flex gap-2">
              <Button type="button" variant="outline" size="lg" onClick={() => setPage((value) => Math.max(1, value - 1))} disabled={loading || meta.current_page <= 1}>
                <ChevronLeft size={16} className="mr-1" aria-hidden="true" /> Sebelumnya
              </Button>
              <Button type="button" variant="outline" size="lg" onClick={() => setPage((value) => Math.min(meta.last_page, value + 1))} disabled={loading || meta.current_page >= meta.last_page}>
                Berikutnya <ChevronRight size={16} className="ml-1" aria-hidden="true" />
              </Button>
            </div>
          </nav>
        </>
      )}
    </section>
  );
}
