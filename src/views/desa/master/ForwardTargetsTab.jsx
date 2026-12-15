import React, { useCallback, useEffect, useState } from 'react';
import { Pencil, Plus, Power, Trash2 } from 'lucide-react';
import { apiClient } from '../../../api/apiClient';
import { SERVES_TYPES } from '../../../data/applicationConstants';
import { showConfirm } from '../../../utils/sweetalert';
import { Button } from '../../../components/ui/button';
import { Input } from '../../../components/ui/input';
import { Label } from '../../../components/ui/label';

const EMPTY_FORM = {
  id: null,
  name: '',
  serves_type: 'BOTH',
  email: '',
  phone: '',
  address: '',
  is_active: true
};

export default function ForwardTargetsTab({ onNotify }) {
  const [targets, setTargets] = useState([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [form, setForm] = useState(EMPTY_FORM);
  const [formOpen, setFormOpen] = useState(false);
  const [saving, setSaving] = useState(false);
  const [fieldErrors, setFieldErrors] = useState({});
  const [formError, setFormError] = useState('');

  const loadTargets = useCallback(() => {
    setLoading(true);
    setError('');
    apiClient.get('/desa/forward-targets')
      .then((payload) => {
        setTargets(Array.isArray(payload.data) ? payload.data : []);
      })
      .catch((requestError) => {
        setError(requestError.message || 'Data dinas tujuan gagal dimuat.');
      })
      .finally(() => setLoading(false));
  }, []);

  useEffect(() => {
    loadTargets();
  }, [loadTargets]);

  const openCreate = () => {
    setForm(EMPTY_FORM);
    setFieldErrors({});
    setFormError('');
    setFormOpen(true);
  };

  const openEdit = (item) => {
    setForm({
      id: item.id,
      name: item.name || '',
      serves_type: item.serves_type || 'BOTH',
      email: item.email || '',
      phone: item.phone || '',
      address: item.address || '',
      is_active: Boolean(item.is_active)
    });
    setFieldErrors({});
    setFormError('');
    setFormOpen(true);
  };

  const handleSave = async (event) => {
    event.preventDefault();
    if (saving) return;

    setSaving(true);
    setFieldErrors({});
    setFormError('');

    const payload = {
      name: form.name.trim(),
      serves_type: form.serves_type,
      email: form.email.trim() || null,
      phone: form.phone.trim() || null,
      address: form.address.trim() || null,
      is_active: Boolean(form.is_active)
    };

    try {
      if (form.id) {
        await apiClient.put(`/desa/forward-targets/${form.id}`, payload);
        onNotify?.('Dinas tujuan berhasil diperbarui.', 'success');
      } else {
        await apiClient.post('/desa/forward-targets', payload);
        onNotify?.('Dinas tujuan berhasil ditambahkan.', 'success');
      }
      setFormOpen(false);
      loadTargets();
    } catch (requestError) {
      setFieldErrors(requestError.fieldErrors || {});
      setFormError(requestError.message || 'Data dinas tujuan gagal disimpan.');
    } finally {
      setSaving(false);
    }
  };

  const handleToggleActive = async (item) => {
    try {
      await apiClient.put(`/desa/forward-targets/${item.id}`, {
        is_active: !item.is_active
      });
      onNotify?.(
        item.is_active ? 'Dinas tujuan dinonaktifkan.' : 'Dinas tujuan diaktifkan.',
        'success'
      );
      loadTargets();
    } catch (requestError) {
      onNotify?.(requestError.message || 'Status dinas gagal diubah.', 'error');
    }
  };

  const handleDelete = async (item) => {
    const confirmResult = await showConfirm({
      title: `Nonaktifkan / hapus "${item.name}"?`,
      text: 'Jika dinas ini sudah pernah dipakai pada penerusan, sistem akan menonaktifkannya secara otomatis agar riwayat tetap terjaga.',
      icon: 'warning',
      confirmButtonText: 'Lanjutkan',
      confirmColorClass: 'bg-rose-700 hover:bg-rose-800'
    });
    if (!confirmResult.isConfirmed) return;

    try {
      const response = await apiClient.delete(`/desa/forward-targets/${item.id}`);
      onNotify?.(response.message || 'Dinas tujuan diperbarui.', 'success');
      loadTargets();
    } catch (requestError) {
      onNotify?.(requestError.message || 'Tindakan gagal diproses.', 'error');
    }
  };

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h2 className="text-lg font-bold text-foreground">Daftar Dinas Tujuan</h2>
          <p className="text-xs text-muted-foreground">
            Kelola instansi tujuan penerusan bantuan. Gunakan nonaktifkan jika dinas sudah pernah dipakai.
          </p>
        </div>
        <Button type="button" size="sm" onClick={openCreate}>
          <Plus size={15} className="mr-1.5" /> Tambah Dinas
        </Button>
      </div>

      {formOpen && (
        <form onSubmit={handleSave} className="space-y-3 rounded-xl border border-border bg-muted/20 p-4">
          <h3 className="text-sm font-bold text-foreground">
            {form.id ? 'Ubah Dinas Tujuan' : 'Tambah Dinas Tujuan'}
          </h3>
          {formError && (
            <p className="rounded-md border border-destructive/50 bg-destructive/10 p-2 text-xs text-destructive" role="alert">
              {formError}
            </p>
          )}
          <div className="grid gap-3 sm:grid-cols-2">
            <div className="space-y-1">
              <Label htmlFor="ft-name">Nama dinas</Label>
              <Input
                id="ft-name"
                value={form.name}
                maxLength={255}
                required
                onChange={(event) => setForm((c) => ({ ...c, name: event.target.value }))}
              />
              {fieldErrors.name && <p className="text-xs text-destructive">{fieldErrors.name[0]}</p>}
            </div>
            <div className="space-y-1">
              <Label htmlFor="ft-serves">Jenis bantuan dilayani</Label>
              <select
                id="ft-serves"
                value={form.serves_type}
                onChange={(event) => setForm((c) => ({ ...c, serves_type: event.target.value }))}
                className="min-h-10 w-full rounded-md border border-input bg-background px-3 text-sm"
              >
                {Object.entries(SERVES_TYPES).map(([value, label]) => (
                  <option key={value} value={value}>{label}</option>
                ))}
              </select>
            </div>
            <div className="space-y-1">
              <Label htmlFor="ft-email">Email (opsional)</Label>
              <Input
                id="ft-email"
                type="email"
                value={form.email}
                maxLength={191}
                onChange={(event) => setForm((c) => ({ ...c, email: event.target.value }))}
              />
              {fieldErrors.email && <p className="text-xs text-destructive">{fieldErrors.email[0]}</p>}
            </div>
            <div className="space-y-1">
              <Label htmlFor="ft-phone">Telepon (opsional)</Label>
              <Input
                id="ft-phone"
                value={form.phone}
                maxLength={30}
                onChange={(event) => setForm((c) => ({ ...c, phone: event.target.value }))}
              />
            </div>
          </div>
          <div className="space-y-1">
            <Label htmlFor="ft-address">Alamat (opsional)</Label>
            <Input
              id="ft-address"
              value={form.address}
              maxLength={500}
              onChange={(event) => setForm((c) => ({ ...c, address: event.target.value }))}
            />
          </div>
          <label className="flex items-center gap-2 text-sm">
            <input
              type="checkbox"
              checked={form.is_active}
              onChange={(event) => setForm((c) => ({ ...c, is_active: event.target.checked }))}
              className="h-4 w-4 accent-emerald-700"
            />
            Aktif
          </label>
          <div className="flex gap-2">
            <Button type="submit" size="sm" disabled={saving}>
              {saving ? 'Menyimpan...' : 'Simpan'}
            </Button>
            <Button type="button" variant="outline" size="sm" onClick={() => setFormOpen(false)} disabled={saving}>
              Batal
            </Button>
          </div>
        </form>
      )}

      {loading && <p className="text-sm text-muted-foreground" role="status">Memuat daftar dinas...</p>}
      {error && <p className="text-sm text-destructive" role="alert">{error}</p>}

      {!loading && !error && targets.length === 0 && (
        <p className="rounded-lg bg-muted/40 p-4 text-sm text-muted-foreground">Belum ada dinas tujuan.</p>
      )}

      {!loading && !error && targets.length > 0 && (
        <ul className="space-y-2">
          {targets.map((item) => (
            <li key={item.id} className="flex flex-col gap-3 rounded-lg border border-border p-3 sm:flex-row sm:items-center sm:justify-between">
              <div className="min-w-0 space-y-1">
                <div className="flex flex-wrap items-center gap-2">
                  <p className="font-semibold text-foreground">{item.name}</p>
                  <span className={`rounded px-2 py-0.5 text-[11px] font-semibold ${
                    item.is_active
                      ? 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-300'
                      : 'bg-muted text-muted-foreground'
                  }`}>
                    {item.is_active ? 'Aktif' : 'Nonaktif'}
                  </span>
                  <span className="rounded bg-muted px-2 py-0.5 text-[11px] font-medium text-foreground">
                    {SERVES_TYPES[item.serves_type] || item.serves_type}
                  </span>
                </div>
                <p className="text-xs text-muted-foreground">
                  {item.email || 'Tanpa email'} · {item.phone || 'Tanpa telepon'}
                </p>
                {item.address && <p className="text-xs text-muted-foreground">{item.address}</p>}
              </div>
              <div className="flex flex-wrap gap-2">
                <Button type="button" variant="outline" size="sm" onClick={() => openEdit(item)}>
                  <Pencil size={14} className="mr-1" /> Ubah
                </Button>
                <Button type="button" variant="outline" size="sm" onClick={() => handleToggleActive(item)}>
                  <Power size={14} className="mr-1" /> {item.is_active ? 'Nonaktifkan' : 'Aktifkan'}
                </Button>
                <Button type="button" variant="ghost" size="sm" onClick={() => handleDelete(item)}>
                  <Trash2 size={14} className="mr-1 text-destructive" /> Hapus
                </Button>
              </div>
            </li>
          ))}
        </ul>
      )}
    </div>
  );
}
