import React, { useEffect, useMemo, useState } from 'react';
import { Activity, Copy, Plus, RefreshCw, ShieldCheck, Users } from 'lucide-react';
import { apiClient } from '../../api/apiClient';
import { useApp } from '../../context/AppContext';
import useHamletOptions from '../../hooks/useHamletOptions';
import { Button } from '../../components/ui/button';
import { Input } from '../../components/ui/input';

const ACCOUNT_TABS = [
  { id: 'kasun', label: 'Akun Kasun', icon: Users },
  { id: 'warga', label: 'Akun Warga', icon: Users },
  { id: 'admin', label: 'Petugas Desa', icon: ShieldCheck },
  { id: 'invitation', label: 'Kode Undangan', icon: Copy },
  { id: 'activity', label: 'Log Aktivitas', icon: Activity }
];
const ACCOUNT_TAB_STORAGE_KEY = 'sapa_jarak_account_tab_v1';

function readAccountTab() {
  try {
    const saved = sessionStorage.getItem(ACCOUNT_TAB_STORAGE_KEY);
    return ACCOUNT_TABS.some((tab) => tab.id === saved) ? saved : 'kasun';
  } catch {
    return 'kasun';
  }
}

const EMPTY_FORM = {
  name: '',
  email: '',
  phone: '',
  password: '',
  hamlet_id: '',
  status: 'active'
};

function formatDate(value) {
  if (!value) return 'Tanggal tidak tersedia';
  const date = new Date(value);
  return Number.isNaN(date.getTime())
    ? 'Tanggal tidak tersedia'
    : date.toLocaleString('id-ID', { dateStyle: 'medium', timeStyle: 'short' });
}

function AccountPanel({ category, currentUser, onNotify }) {
  const { showConfirm } = useApp();
  const { hamlets, loading: hamletsLoading, error: hamletsError } = useHamletOptions();
  const [accounts, setAccounts] = useState([]);
  const [search, setSearch] = useState('');
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [refreshKey, setRefreshKey] = useState(0);
  const [createOpen, setCreateOpen] = useState(false);
  const [editingId, setEditingId] = useState(null);
  const [form, setForm] = useState(EMPTY_FORM);
  const [saving, setSaving] = useState(false);
  const [deletingId, setDeletingId] = useState(null);

  useEffect(() => {
    let active = true;
    setLoading(true);
    setError('');
    apiClient.get(`/admin/managed-accounts/${category}`)
      .then((payload) => {
        if (active) setAccounts(Array.isArray(payload.data) ? payload.data : []);
      })
      .catch((requestError) => {
        if (active) setError(requestError.message || 'Daftar akun gagal dimuat.');
      })
      .finally(() => {
        if (active) setLoading(false);
      });

    return () => { active = false; };
  }, [category, refreshKey]);

  const visibleAccounts = useMemo(() => {
    const query = search.trim().toLowerCase();
    if (!query) return accounts;
    return accounts.filter((account) => [
      account.name,
      account.email,
      account.phone,
      account.hamlet?.name,
      account.status
    ].some((value) => String(value || '').toLowerCase().includes(query)));
  }, [accounts, search]);

  const updateForm = (field) => (event) => {
    setForm((previous) => ({ ...previous, [field]: event.target.value }));
  };

  const startEditing = (account) => {
    setEditingId(account.id);
    setCreateOpen(false);
    setForm({
      ...EMPTY_FORM,
      name: account.name || '',
      email: account.email || '',
      phone: account.phone || '',
      hamlet_id: account.hamlet_id ? String(account.hamlet_id) : '',
      status: account.status || 'active'
    });
  };

  const cancelEditing = () => {
    setEditingId(null);
    setForm(EMPTY_FORM);
  };

  const submitCreateKasun = async (event) => {
    event.preventDefault();
    if (saving) return;
    setSaving(true);
    try {
      const payload = {
        name: form.name.trim(),
        email: form.email.trim() || null,
        phone: form.phone.trim(),
        password: form.password,
        hamlet_id: Number(form.hamlet_id)
      };
      const result = await apiClient.post('/admin/managed-accounts/kasun', payload);
      setAccounts((previous) => [...previous, result.data].sort((a, b) => a.name.localeCompare(b.name)));
      setCreateOpen(false);
      setForm(EMPTY_FORM);
      onNotify(result.message || 'Akun Kasun berhasil dibuat.');
    } catch (requestError) {
      onNotify(requestError.message || 'Akun Kasun gagal dibuat.', 'error');
    } finally {
      setSaving(false);
    }
  };

  const submitUpdate = async (event, account) => {
    event.preventDefault();
    if (saving) return;
    setSaving(true);
    try {
      const payload = {
        name: form.name.trim(),
        email: form.email.trim() || null,
        phone: form.phone.trim(),
        status: form.status
      };
      if (category === 'kasun') payload.hamlet_id = Number(form.hamlet_id);
      if (form.password) payload.password = form.password;
      const result = await apiClient.put(`/admin/managed-accounts/${category}/${account.id}`, payload);
      setAccounts((previous) => previous.map((item) => item.id === account.id ? result.data : item));
      cancelEditing();
      onNotify(result.message || 'Akun berhasil diperbarui.');
    } catch (requestError) {
      onNotify(requestError.message || 'Perubahan akun gagal disimpan.', 'error');
    } finally {
      setSaving(false);
    }
  };

  const deleteInactiveAccount = async (account) => {
    if (account.status !== 'inactive' || !['kasun', 'warga'].includes(category) || deletingId !== null) return;
    const confirmation = await showConfirm({
      title: `Hapus akun ${account.name}?`,
      text: 'Akun nonaktif akan dihapus permanen. Tindakan ini tidak dapat dibatalkan.',
      icon: 'warning',
      confirmButtonText: 'Ya, hapus akun',
      confirmColorClass: 'bg-rose-700 hover:bg-rose-800'
    });
    if (!confirmation.isConfirmed) return;

    setDeletingId(account.id);
    try {
      const result = await apiClient.delete(`/admin/managed-accounts/${category}/${account.id}`);
      setAccounts((previous) => previous.filter((item) => item.id !== account.id));
      onNotify(result.message || 'Akun berhasil dihapus.');
    } catch (requestError) {
      onNotify(requestError.message || 'Akun gagal dihapus.', 'error');
    } finally {
      setDeletingId(null);
    }
  };

  return (
    <section className="space-y-4">
      <div className="flex flex-wrap items-end justify-between gap-3">
        <div>
          <h2 className="text-lg font-bold text-foreground">
            {category === 'kasun' ? 'Kelola akun Kasun' : category === 'warga' ? 'Kelola akun warga' : 'Kelola akun petugas desa'}
          </h2>
          <p className="mt-1 text-sm text-muted-foreground">
            {category === 'kasun'
              ? 'Akun Kasun dibuat langsung oleh administrator dan dikaitkan dengan dusun. Akun nonaktif dapat dihapus.'
              : category === 'warga'
                ? 'Perbarui data dasar, status akun, atau atur password baru atas permintaan warga. Akun nonaktif dapat dihapus.'
                : 'Pendaftaran petugas desa baru menggunakan kode undangan. Akun menunggu aktivasi setelah mendaftar.'}
          </p>
        </div>
        <div className="flex gap-2">
          {category === 'kasun' && (
            <Button
              type="button"
              size="sm"
              onClick={() => {
                cancelEditing();
                setCreateOpen((open) => !open);
              }}
            >
              <Plus size={15} className="mr-1.5" /> Daftarkan Kasun
            </Button>
          )}
          <Button type="button" variant="outline" size="sm" onClick={() => setRefreshKey((key) => key + 1)} disabled={loading}>
            <RefreshCw size={14} className="mr-1.5" /> Muat ulang
          </Button>
        </div>
      </div>

      {createOpen && category === 'kasun' && (
        <form onSubmit={submitCreateKasun} className="grid gap-3 rounded-xl border border-border bg-muted/20 p-4 sm:grid-cols-2">
          <h3 className="sm:col-span-2 text-sm font-bold">Data akun Kasun baru</h3>
          <label className="space-y-1 text-xs font-medium">
            Nama lengkap
            <Input required maxLength={255} value={form.name} onChange={updateForm('name')} autoComplete="name" />
          </label>
          <label className="space-y-1 text-xs font-medium">
            Nomor telepon
            <Input required maxLength={30} value={form.phone} onChange={updateForm('phone')} autoComplete="tel" />
          </label>
          <label className="space-y-1 text-xs font-medium">
            Email (opsional)
            <Input type="email" value={form.email} onChange={updateForm('email')} autoComplete="email" />
          </label>
          <label className="space-y-1 text-xs font-medium">
            Dusun
            <select
              required
              value={form.hamlet_id}
              onChange={updateForm('hamlet_id')}
              disabled={hamletsLoading}
              className="mt-1 min-h-10 w-full rounded-md border border-input bg-background px-3 text-sm"
            >
              <option value="">Pilih dusun</option>
              {hamlets.map((hamlet) => <option key={hamlet.id} value={hamlet.id}>{hamlet.name}</option>)}
            </select>
          </label>
          <label className="space-y-1 text-xs font-medium sm:col-span-2">
            Password awal
            <Input type="password" required minLength={8} value={form.password} onChange={updateForm('password')} autoComplete="new-password" />
          </label>
          {hamletsError && <p className="sm:col-span-2 text-sm text-destructive" role="alert">{hamletsError}</p>}
          <div className="flex gap-2 sm:col-span-2">
            <Button type="submit" disabled={saving || hamletsLoading || Boolean(hamletsError)}>
              {saving ? 'Mendaftarkan...' : 'Simpan akun Kasun'}
            </Button>
            <Button type="button" variant="outline" onClick={() => { setCreateOpen(false); setForm(EMPTY_FORM); }}>
              Batal
            </Button>
          </div>
        </form>
      )}

      <label className="block max-w-md space-y-1 text-xs font-medium">
        Cari akun
        <Input type="search" value={search} onChange={(event) => setSearch(event.target.value)} placeholder="Nama, telepon, email, atau dusun" />
      </label>

      {loading && <p className="text-sm text-muted-foreground" role="status">Memuat daftar akun...</p>}
      {error && (
        <div className="rounded-lg border border-destructive/40 p-4" role="alert">
          <p className="text-sm text-destructive">{error}</p>
          <Button type="button" variant="outline" size="sm" className="mt-2" onClick={() => setRefreshKey((key) => key + 1)}>Coba lagi</Button>
        </div>
      )}
      {!loading && !error && visibleAccounts.length === 0 && (
        <p className="rounded-lg border border-dashed border-border p-5 text-sm text-muted-foreground">
          {accounts.length ? 'Tidak ada akun yang cocok dengan pencarian.' : 'Belum ada akun pada kategori ini.'}
        </p>
      )}
      {!loading && !error && visibleAccounts.length > 0 && (
        <ul className="space-y-3">
          {visibleAccounts.map((account) => (
            <li key={account.id} className="rounded-xl border border-border bg-card p-4">
              {editingId === account.id ? (
                <form onSubmit={(event) => submitUpdate(event, account)} className="grid gap-3 sm:grid-cols-2">
                  <label className="space-y-1 text-xs font-medium">
                    Nama
                    <Input required maxLength={255} value={form.name} onChange={updateForm('name')} />
                  </label>
                  <label className="space-y-1 text-xs font-medium">
                    Nomor telepon
                    <Input required maxLength={30} value={form.phone} onChange={updateForm('phone')} />
                  </label>
                  <label className="space-y-1 text-xs font-medium">
                    Email
                    <Input type="email" value={form.email} onChange={updateForm('email')} />
                  </label>
                  {category === 'kasun' && (
                    <label className="space-y-1 text-xs font-medium">
                      Dusun
                      <select required value={form.hamlet_id} onChange={updateForm('hamlet_id')} className="mt-1 min-h-10 w-full rounded-md border border-input bg-background px-3 text-sm">
                        {hamlets.map((hamlet) => <option key={hamlet.id} value={hamlet.id}>{hamlet.name}</option>)}
                      </select>
                    </label>
                  )}
                  <label className="space-y-1 text-xs font-medium">
                    Status
                    <select value={form.status} onChange={updateForm('status')} className="mt-1 min-h-10 w-full rounded-md border border-input bg-background px-3 text-sm">
                      <option value="active">Aktif</option>
                      <option value="inactive">Nonaktif</option>
                    </select>
                  </label>
                  {account.id !== currentUser?.id && (
                    <label className="space-y-1 text-xs font-medium">
                      Password baru (opsional)
                      <Input type="password" minLength={8} value={form.password} onChange={updateForm('password')} autoComplete="new-password" />
                    </label>
                  )}
                  <p className="sm:col-span-2 text-xs text-muted-foreground">
                    Password baru hanya disimpan bila diisi. Semua sesi akun akan dicabut setelah password diubah atau akun dinonaktifkan.
                  </p>
                  <div className="flex gap-2 sm:col-span-2">
                    <Button type="submit" disabled={saving}>{saving ? 'Menyimpan...' : 'Simpan perubahan'}</Button>
                    <Button type="button" variant="outline" onClick={cancelEditing}>Batal</Button>
                  </div>
                </form>
              ) : (
                <div className="flex flex-wrap items-start justify-between gap-3">
                  <div className="min-w-0">
                    <h3 className="break-words font-bold text-foreground">{account.name}</h3>
                    <p className="mt-1 break-all text-sm text-muted-foreground">{account.phone}{account.email ? ` · ${account.email}` : ''}</p>
                    {account.hamlet?.name && <p className="mt-1 text-xs text-muted-foreground">{account.hamlet.name}</p>}
                  </div>
                  <div className="flex items-center gap-2">
                    <span className={`rounded-full px-2.5 py-1 text-xs font-semibold ${account.status === 'active' ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-200' : 'bg-muted text-muted-foreground'}`}>
                      {account.status === 'active' ? 'Aktif' : 'Nonaktif'}
                    </span>
                    <Button type="button" variant="outline" size="sm" onClick={() => startEditing(account)}>Kelola</Button>
                    {account.status === 'inactive' && ['kasun', 'warga'].includes(category) && (
                      <Button
                        type="button"
                        variant="destructive"
                        size="sm"
                        disabled={deletingId !== null}
                        onClick={() => deleteInactiveAccount(account)}
                      >
                        {deletingId === account.id ? 'Menghapus...' : 'Hapus'}
                      </Button>
                    )}
                  </div>
                </div>
              )}
            </li>
          ))}
        </ul>
      )}
    </section>
  );
}

function InvitationPanel({ onNotify }) {
  const [metadata, setMetadata] = useState(null);
  const [issuedCode, setIssuedCode] = useState(null);
  const [expiresInHours, setExpiresInHours] = useState('24');
  const [loading, setLoading] = useState(true);
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState('');

  useEffect(() => {
    let active = true;
    apiClient.get('/admin/invitation-code')
      .then((payload) => { if (active) setMetadata(payload.data); })
      .catch((requestError) => { if (active) setError(requestError.message || 'Status undangan gagal dimuat.'); })
      .finally(() => { if (active) setLoading(false); });
    return () => { active = false; };
  }, []);

  const issueCode = async () => {
    if (saving) return;
    setSaving(true);
    setError('');
    setIssuedCode(null);
    try {
      const payload = await apiClient.post('/admin/invitation-code/regenerate', {
        role: 'admin',
        expires_in_hours: Number(expiresInHours)
      });
      setIssuedCode(payload.data);
      setMetadata((previous) => ({
        ...previous,
        has_existing_admin: true,
        invitation: {
          role: 'admin',
          hamlet_id: null,
          expires_at: payload.data.expires_at,
          used: false,
          active: true
        }
      }));
      onNotify(payload.message || 'Kode undangan berhasil dibuat.');
    } catch (requestError) {
      setError(requestError.message || 'Kode undangan gagal dibuat.');
    } finally {
      setSaving(false);
    }
  };

  const copyCode = async () => {
    try {
      await navigator.clipboard.writeText(issuedCode.code);
      onNotify('Kode undangan berhasil disalin.');
    } catch {
      onNotify('Kode tidak dapat disalin otomatis. Silakan salin kode yang tampil.', 'error');
    }
  };

  return (
    <section className="max-w-3xl space-y-4 rounded-xl border border-border bg-card p-4 sm:p-6">
      <div>
        <h2 className="text-lg font-bold text-foreground">Kode undangan petugas desa</h2>
        <p className="mt-1 text-sm text-muted-foreground">
          Kode ini diperlukan untuk pendaftaran administrator/petugas desa setelah akun pertama dibuat. Kasun didaftarkan langsung melalui menu Akun Kasun.
        </p>
      </div>
      {loading && <p className="text-sm text-muted-foreground" role="status">Memuat status kode undangan...</p>}
      {error && <p className="text-sm text-destructive" role="alert">{error}</p>}
      {!loading && metadata?.invitation?.expires_at && (
        <div className="rounded-lg bg-muted/40 p-3 text-sm">
          <p className="font-semibold text-foreground">Kode terakhir: {metadata.invitation.active ? 'masih aktif' : metadata.invitation.used ? 'sudah digunakan' : 'kedaluwarsa'}</p>
          <p className="mt-1 text-muted-foreground">Berlaku sampai {formatDate(metadata.invitation.expires_at)}. Kode lama tidak ditampilkan kembali.</p>
        </div>
      )}
      <p className="rounded-lg border border-amber-500/30 bg-amber-500/5 p-3 text-sm text-muted-foreground">
        Membuat kode baru akan mengganti kode sebelumnya. Kode hanya ditampilkan sekali setelah dibuat.
      </p>
      <div className="flex flex-wrap items-end gap-3">
        <label className="space-y-1 text-xs font-medium">
          Masa berlaku
          <select value={expiresInHours} onChange={(event) => setExpiresInHours(event.target.value)} className="mt-1 min-h-10 rounded-md border border-input bg-background px-3 text-sm">
            <option value="24">24 jam</option>
            <option value="48">48 jam</option>
            <option value="72">72 jam</option>
            <option value="168">7 hari</option>
          </select>
        </label>
        <Button type="button" onClick={issueCode} disabled={saving || loading}>
          <ShieldCheck size={15} className="mr-1.5" /> {saving ? 'Membuat kode...' : 'Buat kode undangan'}
        </Button>
      </div>
      {issuedCode && (
        <div className="rounded-xl border border-emerald-700/30 bg-emerald-50 p-4 dark:bg-emerald-950/30">
          <p className="text-sm font-semibold text-foreground">Salin dan berikan kode ini kepada petugas baru:</p>
          <div className="mt-2 flex flex-wrap items-center gap-2">
            <code className="rounded-md bg-background px-3 py-2 text-lg font-bold tracking-wider text-foreground">{issuedCode.code}</code>
            <Button type="button" variant="outline" size="sm" onClick={copyCode}><Copy size={14} className="mr-1.5" /> Salin</Button>
          </div>
          <p className="mt-2 text-xs text-muted-foreground">Berlaku sampai {formatDate(issuedCode.expires_at)}. Petugas yang mendaftar akan menunggu aktivasi administrator.</p>
        </div>
      )}
    </section>
  );
}

function ActivityPanel() {
  const [logs, setLogs] = useState([]);
  const [pagination, setPagination] = useState({ current_page: 1, last_page: 1, total: 0 });
  const [page, setPage] = useState(1);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [refreshKey, setRefreshKey] = useState(0);

  useEffect(() => {
    let active = true;
    setLoading(true);
    setError('');
    apiClient.get(`/admin/audit-logs?user_role=admin&per_page=20&page=${page}`)
      .then((payload) => {
        if (!active) return;
        setLogs(Array.isArray(payload.data) ? payload.data : []);
        setPagination(payload.pagination || { current_page: page, last_page: 1, total: 0 });
      })
      .catch((requestError) => {
        if (active) setError(requestError.message || 'Log aktivitas gagal dimuat.');
      })
      .finally(() => {
        if (active) setLoading(false);
      });
    return () => { active = false; };
  }, [page, refreshKey]);

  return (
    <section className="space-y-4">
      <div className="flex flex-wrap items-end justify-between gap-3">
        <div>
          <h2 className="text-lg font-bold text-foreground">Log aktivitas petugas desa</h2>
          <p className="mt-1 text-sm text-muted-foreground">Aktivitas akun dengan peran administrator, termasuk login, pengelolaan akun, dan perubahan data.</p>
        </div>
        <Button type="button" variant="outline" size="sm" onClick={() => setRefreshKey((key) => key + 1)} disabled={loading}>
          <RefreshCw size={14} className="mr-1.5" /> Muat ulang
        </Button>
      </div>
      {loading && <p className="text-sm text-muted-foreground" role="status">Memuat log aktivitas...</p>}
      {error && <p className="rounded-lg border border-destructive/40 p-4 text-sm text-destructive" role="alert">{error}</p>}
      {!loading && !error && logs.length === 0 && (
        <p className="rounded-lg border border-dashed border-border p-5 text-sm text-muted-foreground">Belum ada aktivitas petugas desa yang tercatat.</p>
      )}
      {!loading && !error && logs.length > 0 && (
        <>
          <ul className="space-y-2">
            {logs.map((log) => (
              <li key={log.id} className="rounded-lg border border-border p-3">
                <div className="flex flex-wrap justify-between gap-2">
                  <p className="font-semibold text-foreground">{log.user?.name || log.actor_name || 'Akun tidak tersedia'}</p>
                  <time className="text-xs text-muted-foreground">{formatDate(log.created_at)}</time>
                </div>
                <p className="mt-1 break-all text-sm text-muted-foreground">
                  {String(log.action || '').replaceAll('_', ' ')}{log.entity_id ? ` · ID terkait ${log.entity_id}` : ''}
                </p>
                {log.ip_address && <p className="mt-1 text-xs text-muted-foreground">IP: {log.ip_address}</p>}
              </li>
            ))}
          </ul>
          <div className="flex flex-wrap items-center justify-between gap-3 border-t border-border pt-3">
            <p className="text-sm text-muted-foreground">Total {pagination.total || 0} aktivitas</p>
            <div className="flex gap-2">
              <Button type="button" variant="outline" size="sm" onClick={() => setPage((value) => Math.max(1, value - 1))} disabled={loading || page <= 1}>Sebelumnya</Button>
              <span className="self-center text-xs text-muted-foreground">Halaman {pagination.current_page || page} dari {pagination.last_page || 1}</span>
              <Button type="button" variant="outline" size="sm" onClick={() => setPage((value) => Math.min(pagination.last_page, value + 1))} disabled={loading || page >= pagination.last_page}>Berikutnya</Button>
            </div>
          </div>
        </>
      )}
    </section>
  );
}

export default function DesaAccountManagementView({ onNotify }) {
  const { currentUser } = useApp();
  const [activeTab, setActiveTab] = useState(readAccountTab);

  useEffect(() => {
    try {
      sessionStorage.setItem(ACCOUNT_TAB_STORAGE_KEY, activeTab);
    } catch {
      // Remembering the active account tab is optional.
    }
  }, [activeTab]);

  return (
    <section className="space-y-5 rounded-xl border border-border bg-card p-4 sm:p-6">
      <header>
        <h2 className="text-xl font-bold text-foreground">Manajemen akun &amp; keamanan</h2>
        <p className="mt-1 text-sm text-muted-foreground">Pendaftaran Kasun, pengelolaan akun warga, undangan petugas desa, dan jejak aktivitas administrator.</p>
      </header>
      <nav className="flex flex-wrap gap-2" aria-label="Menu manajemen akun">
        {ACCOUNT_TABS.map(({ id, label, icon: Icon }) => (
          <Button
            key={id}
            type="button"
            variant={activeTab === id ? 'default' : 'outline'}
            size="sm"
            onClick={() => setActiveTab(id)}
            aria-current={activeTab === id ? 'page' : undefined}
          >
            <Icon size={14} className="mr-1.5" aria-hidden="true" /> {label}
          </Button>
        ))}
      </nav>
      {['kasun', 'warga', 'admin'].includes(activeTab) && (
        <AccountPanel
          key={activeTab}
          category={activeTab}
          currentUser={currentUser}
          onNotify={onNotify}
        />
      )}
      {activeTab === 'invitation' && <InvitationPanel onNotify={onNotify} />}
      {activeTab === 'activity' && <ActivityPanel />}
    </section>
  );
}
