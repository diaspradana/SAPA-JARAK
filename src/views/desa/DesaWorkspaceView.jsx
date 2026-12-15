import React, { Suspense, lazy, useCallback, useEffect, useState } from 'react';
import {
  ChevronLeft,
  ChevronRight,
  Database,
  Download,
  LayoutDashboard,
  RefreshCw,
  Search,
  UsersRound
} from 'lucide-react';
import { apiClient } from '../../api/apiClient';
import {
  APPLICATION_STATUSES,
  ASSISTANCE_TYPES,
  SURVEY_RECOMMENDATIONS
} from '../../data/applicationConstants';
import { useApp } from '../../context/AppContext';
import useHamletOptions from '../../hooks/useHamletOptions';
import { Button } from '../../components/ui/button';
import { Input } from '../../components/ui/input';
import StatusBadge from '../../components/common/StatusBadge';

const DesaApplicationDetailView = lazy(() => import('./DesaApplicationDetailView'));
const DesaMasterDataView = lazy(() => import('./DesaMasterDataView'));
const DesaAccountManagementView = lazy(() => import('./DesaAccountManagementView'));

const STATUS_OPTIONS = [
  'SURVEYED',
  'SUBMITTED',
  'NEEDS_COMPLETION',
  'VERIFIED',
  'FORWARDED',
  'REJECTED'
];
const SECTION_STORAGE_KEY = 'sapa_jarak_desa_section_v1';
const WORKSPACE_SECTIONS = ['dashboard', 'master', 'accounts'];

function readWorkspaceSection() {
  try {
    const section = sessionStorage.getItem(SECTION_STORAGE_KEY);
    return WORKSPACE_SECTIONS.includes(section) ? section : 'dashboard';
  } catch {
    return 'dashboard';
  }
}

function formatDate(value) {
  if (!value) return 'Tanggal tidak tersedia';
  const date = new Date(value);
  return Number.isNaN(date.getTime())
    ? 'Tanggal tidak tersedia'
    : date.toLocaleString('id-ID', { dateStyle: 'medium', timeStyle: 'short' });
}

export default function DesaWorkspaceView() {
  const { showToast } = useApp();
  const { hamlets } = useHamletOptions();

  const [section, setSection] = useState(readWorkspaceSection);
  const [selectedId, setSelectedId] = useState(null);

  const [statusFilter, setStatusFilter] = useState('SURVEYED');
  const [hamletId, setHamletId] = useState('');
  const [typeFilter, setTypeFilter] = useState('');
  const [dateFrom, setDateFrom] = useState('');
  const [dateTo, setDateTo] = useState('');
  const [searchInput, setSearchInput] = useState('');
  const [searchQuery, setSearchQuery] = useState('');
  const [page, setPage] = useState(1);

  const [queue, setQueue] = useState([]);
  const [counts, setCounts] = useState({ total: 0, by_status: [], by_hamlet: [], by_type: [] });
  const [meta, setMeta] = useState({ current_page: 1, last_page: 1, per_page: 15, total: 0 });
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');

  const [recapRows, setRecapRows] = useState([]);
  const [recapLoading, setRecapLoading] = useState(true);
  const [recapError, setRecapError] = useState('');
  const [csvBusy, setCsvBusy] = useState(false);

  const [reloadKey, setReloadKey] = useState(0);
  const reloadAll = useCallback(() => setReloadKey((value) => value + 1), []);

  useEffect(() => {
    try {
      sessionStorage.setItem(SECTION_STORAGE_KEY, section);
    } catch {
      // Remembering the active workspace section is optional.
    }
  }, [section]);

  useEffect(() => {
    if (section !== 'dashboard' || selectedId !== null) return undefined;
    let active = true;
    setLoading(true);
    setError('');

    const params = new URLSearchParams({
      status: statusFilter,
      page: String(page),
      per_page: '15'
    });
    if (hamletId) params.set('hamlet_id', hamletId);
    if (typeFilter) params.set('type', typeFilter);
    if (dateFrom) params.set('date_from', dateFrom);
    if (dateTo) params.set('date_to', dateTo);
    if (searchQuery.trim()) params.set('search', searchQuery.trim());

    apiClient.get(`/desa/dashboard?${params.toString()}`)
      .then((payload) => {
        if (!active) return;
        setQueue(Array.isArray(payload.data) ? payload.data : []);
        setCounts(payload.counts || { total: 0, by_status: [], by_hamlet: [], by_type: [] });
        setMeta(payload.meta || { current_page: page, last_page: 1, per_page: 15, total: 0 });
      })
      .catch((requestError) => {
        if (active) setError(requestError.message || 'Data dashboard gagal dimuat.');
      })
      .finally(() => {
        if (active) setLoading(false);
      });

    return () => { active = false; };
  }, [section, selectedId, statusFilter, hamletId, typeFilter, dateFrom, dateTo, searchQuery, page, reloadKey]);

  useEffect(() => {
    if (section !== 'dashboard' || selectedId !== null) return undefined;
    let active = true;
    setRecapLoading(true);
    setRecapError('');

    const params = new URLSearchParams({ format: 'json' });
    if (dateFrom) params.set('date_from', dateFrom);
    if (dateTo) params.set('date_to', dateTo);

    apiClient.get(`/desa/reports/recap?${params.toString()}`)
      .then((payload) => {
        if (active) setRecapRows(Array.isArray(payload.data) ? payload.data : []);
      })
      .catch((requestError) => {
        if (active) setRecapError(requestError.message || 'Rekap agregat gagal dimuat.');
      })
      .finally(() => {
        if (active) setRecapLoading(false);
      });

    return () => { active = false; };
  }, [section, selectedId, dateFrom, dateTo, reloadKey]);

  const handleSearchSubmit = (event) => {
    event.preventDefault();
    setPage(1);
    setSearchQuery(searchInput.trim());
  };

  const handleResetFilters = () => {
    setStatusFilter('SURVEYED');
    setHamletId('');
    setTypeFilter('');
    setDateFrom('');
    setDateTo('');
    setSearchInput('');
    setSearchQuery('');
    setPage(1);
  };

  const handleDownloadRecapCsv = async () => {
    if (csvBusy) return;
    setCsvBusy(true);
    try {
      const params = new URLSearchParams({ format: 'csv' });
      if (dateFrom) params.set('date_from', dateFrom);
      if (dateTo) params.set('date_to', dateTo);

      const result = await apiClient.getBlob(`/desa/reports/recap?${params.toString()}`);
      const url = URL.createObjectURL(result.blob);
      const link = document.createElement('a');
      link.href = url;
      link.download = 'rekap-pengajuan.csv';
      document.body.appendChild(link);
      link.click();
      document.body.removeChild(link);
      URL.revokeObjectURL(url);
    } catch (requestError) {
      showToast(requestError.message || 'Rekap CSV gagal diunduh.', 'error');
    } finally {
      setCsvBusy(false);
    }
  };

  if (selectedId !== null) {
    return (
      <div className="mx-auto max-w-6xl px-4 py-6 sm:px-6">
        <div className="rounded-xl border border-border bg-card">
          <Suspense fallback={<p className="p-6 text-sm text-muted-foreground" role="status">Memuat detail pengajuan...</p>}>
            <DesaApplicationDetailView
              applicationId={selectedId}
              onBack={() => {
                setSelectedId(null);
                reloadAll();
              }}
              onNotify={(message, type) => showToast(message, type || 'success')}
            />
          </Suspense>
        </div>
      </div>
    );
  }

  const startIndex = meta.total === 0 ? 0 : (meta.current_page - 1) * meta.per_page + 1;
  const endIndex = Math.min(meta.current_page * meta.per_page, meta.total);

  return (
    <section className="mx-auto max-w-6xl space-y-6 px-4 py-6 sm:px-6">
      <header className="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
        <div>
          <p className="text-sm font-semibold text-emerald-800 dark:text-emerald-300">Pemerintah Desa Jarak</p>
          <h1 className="mt-1 text-2xl font-bold text-foreground">Ruang Kerja Pemerintah Desa</h1>
          <p className="mt-1 text-sm text-muted-foreground">
            Verifikasi hasil survei Kasun, penerusan ke dinas, dan pengelolaan data master.
          </p>
        </div>

        <div className="flex flex-wrap gap-2">
          <Button
            type="button"
            variant={section === 'dashboard' ? 'default' : 'outline'}
            size="sm"
            onClick={() => setSection('dashboard')}
          >
            <LayoutDashboard size={15} className="mr-1.5" /> Antrean &amp; Rekap
          </Button>
          <Button
            type="button"
            variant={section === 'master' ? 'default' : 'outline'}
            size="sm"
            onClick={() => setSection('master')}
          >
            <Database size={15} className="mr-1.5" /> Data Master
          </Button>
          <Button
            type="button"
            variant={section === 'accounts' ? 'default' : 'outline'}
            size="sm"
            onClick={() => setSection('accounts')}
          >
            <UsersRound size={15} className="mr-1.5" /> Manajemen Akun
          </Button>
        </div>
      </header>

      {section === 'master' ? (
        <Suspense fallback={<p className="p-4 text-sm text-muted-foreground" role="status">Memuat halaman data master...</p>}>
          <DesaMasterDataView onNotify={(message, type) => showToast(message, type || 'success')} />
        </Suspense>
      ) : section === 'accounts' ? (
        <Suspense fallback={<p className="p-4 text-sm text-muted-foreground" role="status">Memuat manajemen akun...</p>}>
          <DesaAccountManagementView onNotify={(message, type) => showToast(message, type || 'success')} />
        </Suspense>
      ) : (
        <>
          <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            <div className="rounded-xl border border-border bg-card p-4">
              <p className="text-xs text-muted-foreground">Total Pengajuan (Filter Aktif)</p>
              <p className="mt-1 text-2xl font-bold text-foreground">{counts.total ?? 0}</p>
            </div>
            {(counts.by_type || []).map((item) => (
              <div key={item.type} className="rounded-xl border border-border bg-card p-4">
                <p className="text-xs text-muted-foreground">{item.label || item.type}</p>
                <p className="mt-1 text-2xl font-bold text-foreground">{item.count}</p>
              </div>
            ))}
          </div>

          <div className="grid gap-4 lg:grid-cols-2">
            <section className="rounded-xl border border-border bg-card p-4 space-y-2">
              <h2 className="text-sm font-bold text-foreground">Rekap per Status</h2>
              <div className="grid grid-cols-2 gap-2 sm:grid-cols-3">
                {(counts.by_status || []).map((item) => (
                  <button
                    key={item.status}
                    type="button"
                    onClick={() => {
                      setStatusFilter(item.status);
                      setPage(1);
                    }}
                    className={`rounded-lg border p-2.5 text-left transition-colors ${
                      statusFilter === item.status
                        ? 'border-emerald-700 bg-emerald-50/70 dark:bg-emerald-950/30'
                        : 'border-border hover:bg-muted/40'
                    }`}
                  >
                    <p className="text-[11px] text-muted-foreground">
                      {APPLICATION_STATUSES[item.status]?.label || item.label || item.status}
                    </p>
                    <p className="mt-0.5 text-lg font-bold text-foreground">{item.count}</p>
                  </button>
                ))}
              </div>
            </section>

            <section className="rounded-xl border border-border bg-card p-4 space-y-2">
              <h2 className="text-sm font-bold text-foreground">Rekap per Dusun</h2>
              {(counts.by_hamlet || []).length === 0 ? (
                <p className="text-xs text-muted-foreground">Belum ada data rekap dusun.</p>
              ) : (
                <ul className="grid grid-cols-2 gap-2 sm:grid-cols-3">
                  {counts.by_hamlet.map((item) => (
                    <li key={item.hamlet_id} className="rounded-lg border border-border p-2.5">
                      <p className="truncate text-[11px] text-muted-foreground">{item.hamlet_name || `Dusun #${item.hamlet_id}`}</p>
                      <p className="mt-0.5 text-lg font-bold text-foreground">{item.count}</p>
                    </li>
                  ))}
                </ul>
              )}
            </section>
          </div>

          <section className="rounded-xl border border-border bg-card p-4 space-y-4">
            <div className="flex flex-wrap items-center justify-between gap-2">
              <h2 className="text-base font-bold text-foreground">Filter Antrean</h2>
              <div className="flex gap-2">
                <Button type="button" variant="ghost" size="sm" onClick={handleResetFilters}>
                  Reset Filter
                </Button>
                <Button type="button" variant="outline" size="sm" onClick={reloadAll} disabled={loading}>
                  <RefreshCw size={14} className="mr-1.5" /> Muat Ulang
                </Button>
              </div>
            </div>

            <form onSubmit={handleSearchSubmit} className="grid gap-3 sm:grid-cols-2 lg:grid-cols-6">
              <div>
                <label htmlFor="desa-filter-status" className="mb-1 block text-xs font-medium">Status</label>
                <select
                  id="desa-filter-status"
                  value={statusFilter}
                  onChange={(event) => {
                    setStatusFilter(event.target.value);
                    setPage(1);
                  }}
                  className="min-h-10 w-full rounded-md border border-input bg-background px-3 text-sm"
                >
                  {STATUS_OPTIONS.map((status) => (
                    <option key={status} value={status}>
                      {APPLICATION_STATUSES[status]?.label || status}
                    </option>
                  ))}
                </select>
              </div>

              <div>
                <label htmlFor="desa-filter-hamlet" className="mb-1 block text-xs font-medium">Dusun</label>
                <select
                  id="desa-filter-hamlet"
                  value={hamletId}
                  onChange={(event) => {
                    setHamletId(event.target.value);
                    setPage(1);
                  }}
                  className="min-h-10 w-full rounded-md border border-input bg-background px-3 text-sm"
                >
                  <option value="">Semua dusun</option>
                  {hamlets.map((hamlet) => (
                    <option key={hamlet.id} value={hamlet.id}>{hamlet.name}</option>
                  ))}
                </select>
              </div>

              <div>
                <label htmlFor="desa-filter-type" className="mb-1 block text-xs font-medium">Jenis bantuan</label>
                <select
                  id="desa-filter-type"
                  value={typeFilter}
                  onChange={(event) => {
                    setTypeFilter(event.target.value);
                    setPage(1);
                  }}
                  className="min-h-10 w-full rounded-md border border-input bg-background px-3 text-sm"
                >
                  <option value="">Semua jenis</option>
                  <option value="RTLH">{ASSISTANCE_TYPES.RTLH.label}</option>
                  <option value="DISABILITAS">{ASSISTANCE_TYPES.DISABILITAS.label}</option>
                </select>
              </div>

              <div>
                <label htmlFor="desa-filter-from" className="mb-1 block text-xs font-medium">Dari tanggal</label>
                <Input
                  id="desa-filter-from"
                  type="date"
                  value={dateFrom}
                  onChange={(event) => {
                    setDateFrom(event.target.value);
                    setPage(1);
                  }}
                />
              </div>

              <div>
                <label htmlFor="desa-filter-to" className="mb-1 block text-xs font-medium">Sampai tanggal</label>
                <Input
                  id="desa-filter-to"
                  type="date"
                  value={dateTo}
                  onChange={(event) => {
                    setDateTo(event.target.value);
                    setPage(1);
                  }}
                />
              </div>

              <div className="flex flex-col justify-end">
                <label htmlFor="desa-filter-search" className="mb-1 block text-xs font-medium">Cari tiket / nama</label>
                <div className="flex gap-1.5">
                  <Input
                    id="desa-filter-search"
                    value={searchInput}
                    maxLength={100}
                    placeholder="Tiket atau nama..."
                    onChange={(event) => setSearchInput(event.target.value)}
                  />
                  <Button type="submit" size="icon" aria-label="Cari pengajuan">
                    <Search size={15} />
                  </Button>
                </div>
              </div>
            </form>
          </section>

          <section className="space-y-3">
            <h2 className="text-base font-bold text-foreground">
              Daftar Antrean ({APPLICATION_STATUSES[statusFilter]?.label || statusFilter})
            </h2>

            {loading && <p role="status" className="text-sm text-muted-foreground">Memuat antrean pengajuan...</p>}
            {error && (
              <div className="rounded-lg border border-destructive/50 p-4" role="alert">
                <p className="text-sm text-destructive">{error}</p>
                <Button type="button" variant="outline" size="sm" className="mt-2" onClick={reloadAll}>
                  Coba Lagi
                </Button>
              </div>
            )}

            {!loading && !error && queue.length === 0 && (
              <p className="rounded-lg bg-muted/40 p-4 text-sm text-muted-foreground">
                Tidak ada pengajuan untuk filter yang dipilih.
              </p>
            )}

            {!loading && !error && queue.length > 0 && (
              <>
                <ul className="grid gap-3">
                  {queue.map((application) => (
                    <li key={application.id}>
                      <button
                        type="button"
                        onClick={() => setSelectedId(application.id)}
                        className="grid min-h-24 w-full gap-3 rounded-xl border border-border bg-card p-4 text-left shadow-sm transition-colors hover:bg-muted/30 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring sm:grid-cols-[minmax(0,1fr)_auto] sm:items-center"
                      >
                        <span className="min-w-0">
                          <span className="block break-all text-base font-bold text-foreground">
                            {application.ticket_number}
                          </span>
                          <span className="mt-1 block text-sm text-foreground">
                            {ASSISTANCE_TYPES[application.assistance_type]?.label || application.assistance_type_label}
                            {application.hamlet?.name ? ` · ${application.hamlet.name}` : ''}
                          </span>
                          <span className="mt-1 block break-words text-sm text-muted-foreground">
                            Penerima: {application.beneficiary_name || 'Belum tersedia'}
                          </span>
                          <span className="mt-1 block text-xs text-muted-foreground">
                            NIK: {application.nik_masked || 'Belum diisi'} · {formatDate(application.submitted_at)}
                          </span>
                          {application.latest_recommendation && (
                            <span className="mt-1.5 inline-flex rounded bg-muted px-2 py-0.5 text-[11px] font-medium text-foreground">
                              Rekomendasi Kasun: {SURVEY_RECOMMENDATIONS[application.latest_recommendation] || application.latest_recommendation}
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

                <nav className="flex flex-wrap items-center justify-between gap-3 border-t border-border pt-4" aria-label="Paginasi antrean desa">
                  <p className="text-sm text-muted-foreground">
                    Menampilkan {startIndex}–{endIndex} dari {meta.total}
                  </p>
                  <div className="flex gap-2">
                    <Button
                      type="button"
                      variant="outline"
                      size="sm"
                      onClick={() => setPage((value) => Math.max(1, value - 1))}
                      disabled={loading || meta.current_page <= 1}
                    >
                      <ChevronLeft size={16} className="mr-1" /> Sebelumnya
                    </Button>
                    <Button
                      type="button"
                      variant="outline"
                      size="sm"
                      onClick={() => setPage((value) => Math.min(meta.last_page, value + 1))}
                      disabled={loading || meta.current_page >= meta.last_page}
                    >
                      Berikutnya <ChevronRight size={16} className="ml-1" />
                    </Button>
                  </div>
                </nav>
              </>
            )}
          </section>

          <section className="rounded-xl border border-border bg-card p-4 space-y-3">
            <div className="flex flex-wrap items-center justify-between gap-2">
              <div>
                <h2 className="text-base font-bold text-foreground">Rekapitulasi Agregat (Dusun × Jenis × Status)</h2>
                <p className="text-xs text-muted-foreground">
                  Ringkasan jumlah pengajuan tanpa data pribadi warga.
                </p>
              </div>
              <Button type="button" variant="outline" size="sm" onClick={handleDownloadRecapCsv} disabled={csvBusy || recapLoading}>
                <Download size={14} className="mr-1.5" />
                {csvBusy ? 'Mengunduh...' : 'Unduh Rekap CSV'}
              </Button>
            </div>

            {recapLoading && <p className="text-xs text-muted-foreground" role="status">Memuat rekap agregat...</p>}
            {recapError && <p className="text-xs text-destructive" role="alert">{recapError}</p>}

            {!recapLoading && !recapError && recapRows.length === 0 && (
              <p className="text-xs text-muted-foreground">Belum ada data rekap untuk rentang tanggal ini.</p>
            )}

            {!recapLoading && !recapError && recapRows.length > 0 && (
              <div className="overflow-x-auto">
                <table className="w-full text-left text-xs">
                  <thead>
                    <tr className="border-b border-border text-muted-foreground">
                      <th className="py-2 pr-3 font-semibold">Dusun</th>
                      <th className="py-2 pr-3 font-semibold">Jenis Bantuan</th>
                      <th className="py-2 pr-3 font-semibold">Status</th>
                      <th className="py-2 text-right font-semibold">Jumlah</th>
                    </tr>
                  </thead>
                  <tbody>
                    {recapRows.map((row, idx) => (
                      <tr key={`${row.hamlet_id}-${row.assistance_type}-${row.status}-${idx}`} className="border-b border-border/50">
                        <td className="py-2 pr-3">{row.hamlet}</td>
                        <td className="py-2 pr-3">{ASSISTANCE_TYPES[row.assistance_type]?.label || row.assistance_type}</td>
                        <td className="py-2 pr-3">{APPLICATION_STATUSES[row.status]?.label || row.status}</td>
                        <td className="py-2 text-right font-bold">{row.count}</td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              </div>
            )}
          </section>
        </>
      )}
    </section>
  );
}
