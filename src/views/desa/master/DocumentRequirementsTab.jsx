import React, { useCallback, useEffect, useState } from 'react';
import { Pencil, Plus, Power, Save, Trash2 } from 'lucide-react';
import { apiClient } from '../../../api/apiClient';
import { ASSISTANCE_TYPES } from '../../../data/applicationConstants';
import { showConfirm } from '../../../utils/sweetalert';
import { Button } from '../../../components/ui/button';
import { Input } from '../../../components/ui/input';
import { Label } from '../../../components/ui/label';

const EMPTY_FORM = {
  id: null,
  type: 'RTLH',
  document_type: '',
  label: '',
  is_required: true,
  alternative_group: '',
  max_files: 1,
  is_active: true
};

export default function DocumentRequirementsTab({ onNotify }) {
  const [typeFilter, setTypeFilter] = useState('RTLH');
  const [requirements, setRequirements] = useState([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');

  const [form, setForm] = useState(EMPTY_FORM);
  const [formOpen, setFormOpen] = useState(false);
  const [saving, setSaving] = useState(false);
  const [fieldErrors, setFieldErrors] = useState({});
  const [formError, setFormError] = useState('');

  const [bulkMode, setBulkMode] = useState(false);
  const [bulkDraft, setBulkDraft] = useState([]);
  const [bulkSaving, setBulkSaving] = useState(false);

  const loadRequirements = useCallback(() => {
    setLoading(true);
    setError('');
    apiClient.get(`/desa/document-requirements?type=${encodeURIComponent(typeFilter)}`)
      .then((payload) => {
        const list = Array.isArray(payload.data) ? payload.data : [];
        setRequirements(list);
        setBulkDraft(list.map((item) => ({ ...item })));
      })
      .catch((requestError) => {
        setError(requestError.message || 'Syarat dokumen gagal dimuat.');
      })
      .finally(() => setLoading(false));
  }, [typeFilter]);

  useEffect(() => {
    loadRequirements();
  }, [loadRequirements]);

  const openCreate = () => {
    setForm({ ...EMPTY_FORM, type: typeFilter });
    setFieldErrors({});
    setFormError('');
    setFormOpen(true);
  };

  const openEdit = (item) => {
    setForm({
      id: item.id,
      type: item.type || typeFilter,
      document_type: item.document_type || '',
      label: item.label || '',
      is_required: Boolean(item.is_required),
      alternative_group: item.alternative_group || '',
      max_files: Number(item.max_files ?? 1),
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
      type: form.type,
      document_type: form.document_type.trim(),
      label: form.label.trim(),
      is_required: Boolean(form.is_required),
      alternative_group: form.alternative_group.trim() || null,
      max_files: Number(form.max_files) || 1,
      is_active: Boolean(form.is_active)
    };

    try {
      if (form.id) {
        await apiClient.put(`/desa/document-requirements/${form.id}`, payload);
        onNotify?.('Syarat dokumen berhasil diperbarui.', 'success');
      } else {
        await apiClient.post('/desa/document-requirements', payload);
        onNotify?.('Syarat dokumen berhasil ditambahkan.', 'success');
      }
      setFormOpen(false);
      loadRequirements();
    } catch (requestError) {
      setFieldErrors(requestError.fieldErrors || {});
      setFormError(
        requestError.fieldErrors?.alternative_group?.[0]
        || requestError.fieldErrors?.document_type?.[0]
        || requestError.message
        || 'Syarat dokumen gagal disimpan.'
      );
    } finally {
      setSaving(false);
    }
  };

  const handleToggleActive = async (item) => {
    try {
      await apiClient.put(`/desa/document-requirements/${item.id}`, {
        is_active: !item.is_active
      });
      onNotify?.(
        item.is_active ? 'Syarat dokumen dinonaktifkan.' : 'Syarat dokumen diaktifkan.',
        'success'
      );
      loadRequirements();
    } catch (requestError) {
      onNotify?.(
        requestError.fieldErrors?.alternative_group?.[0]
        || requestError.message
        || 'Status syarat dokumen gagal diubah.',
        'error'
      );
    }
  };

  const handleDelete = async (item) => {
    const confirmResult = await showConfirm({
      title: `Nonaktifkan / hapus "${item.label}"?`,
      text: 'Jika syarat dokumen sudah dipakai pengajuan, sistem akan menonaktifkannya agar berkas lama tetap terhubung.',
      icon: 'warning',
      confirmButtonText: 'Lanjutkan',
      confirmColorClass: 'bg-rose-700 hover:bg-rose-800'
    });
    if (!confirmResult.isConfirmed) return;

    try {
      const response = await apiClient.delete(`/desa/document-requirements/${item.id}`);
      onNotify?.(response.message || 'Syarat dokumen diperbarui.', 'success');
      loadRequirements();
    } catch (requestError) {
      onNotify?.(
        requestError.fieldErrors?.alternative_group?.[0]
        || requestError.message
        || 'Tindakan gagal diproses.',
        'error'
      );
    }
  };

  const handleBulkSave = async () => {
    if (bulkSaving || bulkDraft.length === 0) return;
    setBulkSaving(true);
    try {
      await apiClient.post('/desa/document-requirements/bulk', {
        requirements: bulkDraft.map((item) => ({
          id: item.id,
          type: item.type,
          document_type: item.document_type,
          label: item.label,
          is_required: Boolean(item.is_required),
          alternative_group: item.alternative_group || null,
          max_files: Number(item.max_files) || 1,
          is_active: Boolean(item.is_active)
        }))
      });
      onNotify?.('Perubahan massal syarat dokumen berhasil disimpan.', 'success');
      setBulkMode(false);
      loadRequirements();
    } catch (requestError) {
      onNotify?.(
        requestError.fieldErrors?.alternative_group?.[0]
        || requestError.message
        || 'Perubahan massal gagal disimpan.',
        'error'
      );
    } finally {
      setBulkSaving(false);
    }
  };

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h2 className="text-lg font-bold text-foreground">Syarat Dokumen Pengajuan</h2>
          <p className="text-xs text-muted-foreground">
            Atur dokumen wajib/opsional per jenis bantuan. Gunakan mode massal bila menonaktifkan seluruh grup alternatif sekaligus.
          </p>
        </div>
        <div className="flex flex-wrap items-center gap-2">
          <select
            aria-label="Filter jenis bantuan syarat dokumen"
            value={typeFilter}
            onChange={(event) => {
              setTypeFilter(event.target.value);
              setFormOpen(false);
              setBulkMode(false);
            }}
            className="min-h-9 rounded-md border border-input bg-background px-3 text-sm"
          >
            <option value="RTLH">{ASSISTANCE_TYPES.RTLH.label}</option>
            <option value="DISABILITAS">{ASSISTANCE_TYPES.DISABILITAS.label}</option>
          </select>
          <Button type="button" variant="outline" size="sm" onClick={() => setBulkMode((v) => !v)}>
            {bulkMode ? 'Tutup Mode Massal' : 'Mode Massal'}
          </Button>
          <Button type="button" size="sm" onClick={openCreate}>
            <Plus size={15} className="mr-1.5" /> Tambah Syarat
          </Button>
        </div>
      </div>

      {formOpen && (
        <form onSubmit={handleSave} className="space-y-3 rounded-xl border border-border bg-muted/20 p-4">
          <h3 className="text-sm font-bold text-foreground">
            {form.id ? 'Ubah Syarat Dokumen' : 'Tambah Syarat Dokumen'}
          </h3>
          {formError && (
            <p className="rounded-md border border-destructive/50 bg-destructive/10 p-2 text-xs text-destructive" role="alert">
              {formError}
            </p>
          )}
          <div className="grid gap-3 sm:grid-cols-2">
            <div className="space-y-1">
              <Label htmlFor="dr-doc-type">Kode tipe dokumen</Label>
              <Input
                id="dr-doc-type"
                value={form.document_type}
                maxLength={100}
                placeholder="Contoh: KTP"
                required
                onChange={(event) => setForm((c) => ({ ...c, document_type: event.target.value }))}
              />
              {fieldErrors.document_type && <p className="text-xs text-destructive">{fieldErrors.document_type[0]}</p>}
            </div>
            <div className="space-y-1">
              <Label htmlFor="dr-label">Label dokumen</Label>
              <Input
                id="dr-label"
                value={form.label}
                maxLength={255}
                placeholder="Contoh: Foto KTP Penerima"
                required
                onChange={(event) => setForm((c) => ({ ...c, label: event.target.value }))}
              />
            </div>
            <div className="space-y-1">
              <Label htmlFor="dr-alt-group">Grup alternatif (opsional)</Label>
              <Input
                id="dr-alt-group"
                value={form.alternative_group}
                maxLength={100}
                placeholder="Kosongkan jika bukan alternatif"
                onChange={(event) => setForm((c) => ({ ...c, alternative_group: event.target.value }))}
              />
              {fieldErrors.alternative_group && <p className="text-xs text-destructive">{fieldErrors.alternative_group[0]}</p>}
            </div>
            <div className="space-y-1">
              <Label htmlFor="dr-max-files">Maksimal berkas (1–10)</Label>
              <Input
                id="dr-max-files"
                type="number"
                min={1}
                max={10}
                required
                value={form.max_files}
                onChange={(event) => setForm((c) => ({ ...c, max_files: event.target.value }))}
              />
            </div>
          </div>
          <div className="flex flex-wrap gap-4 text-sm">
            <label className="flex items-center gap-2">
              <input
                type="checkbox"
                checked={form.is_required}
                onChange={(event) => setForm((c) => ({ ...c, is_required: event.target.checked }))}
                className="h-4 w-4 accent-emerald-700"
              />
              Wajib diunggah
            </label>
            <label className="flex items-center gap-2">
              <input
                type="checkbox"
                checked={form.is_active}
                onChange={(event) => setForm((c) => ({ ...c, is_active: event.target.checked }))}
                className="h-4 w-4 accent-emerald-700"
              />
              Aktif
            </label>
          </div>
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

      {loading && <p className="text-sm text-muted-foreground" role="status">Memuat syarat dokumen...</p>}
      {error && <p className="text-sm text-destructive" role="alert">{error}</p>}

      {!loading && !error && bulkMode && (
        <div className="space-y-3 rounded-xl border border-border p-4">
          <p className="text-xs text-muted-foreground">
            Centang atau hapus centang status aktif dan wajib, lalu klik Simpan Semua.
          </p>
          <ul className="space-y-2">
            {bulkDraft.map((item, idx) => (
              <li key={item.id} className="flex flex-wrap items-center justify-between gap-2 rounded-md border border-border p-2.5 text-sm">
                <div className="min-w-0">
                  <p className="font-semibold">{item.label}</p>
                  <p className="text-xs text-muted-foreground">
                    {item.document_type}{item.alternative_group ? ` · Grup: ${item.alternative_group}` : ''}
                  </p>
                </div>
                <div className="flex items-center gap-4 text-xs">
                  <label className="flex items-center gap-1.5">
                    <input
                      type="checkbox"
                      checked={Boolean(item.is_required)}
                      onChange={(event) => setBulkDraft((draft) => draft.map((row, rowIdx) =>
                        rowIdx === idx ? { ...row, is_required: event.target.checked } : row
                      ))}
                      className="h-4 w-4 accent-emerald-700"
                    />
                    Wajib
                  </label>
                  <label className="flex items-center gap-1.5">
                    <input
                      type="checkbox"
                      checked={Boolean(item.is_active)}
                      onChange={(event) => setBulkDraft((draft) => draft.map((row, rowIdx) =>
                        rowIdx === idx ? { ...row, is_active: event.target.checked } : row
                      ))}
                      className="h-4 w-4 accent-emerald-700"
                    />
                    Aktif
                  </label>
                </div>
              </li>
            ))}
          </ul>
          <Button type="button" size="sm" onClick={handleBulkSave} disabled={bulkSaving}>
            <Save size={14} className="mr-1.5" />
            {bulkSaving ? 'Menyimpan...' : 'Simpan Semua'}
          </Button>
        </div>
      )}

      {!loading && !error && !bulkMode && requirements.length === 0 && (
        <p className="rounded-lg bg-muted/40 p-4 text-sm text-muted-foreground">Belum ada syarat dokumen untuk jenis bantuan ini.</p>
      )}

      {!loading && !error && !bulkMode && requirements.length > 0 && (
        <ul className="space-y-2">
          {requirements.map((item) => (
            <li key={item.id} className="flex flex-col gap-3 rounded-lg border border-border p-3 sm:flex-row sm:items-center sm:justify-between">
              <div className="min-w-0 space-y-1">
                <div className="flex flex-wrap items-center gap-2">
                  <p className="font-semibold text-foreground">{item.label}</p>
                  <span className="rounded bg-muted px-2 py-0.5 font-mono text-[11px]">{item.document_type}</span>
                  <span className={`rounded px-2 py-0.5 text-[11px] font-semibold ${
                    item.is_active
                      ? 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-300'
                      : 'bg-muted text-muted-foreground'
                  }`}>
                    {item.is_active ? 'Aktif' : 'Nonaktif'}
                  </span>
                  {item.is_required && (
                    <span className="rounded bg-amber-500/10 px-2 py-0.5 text-[11px] font-semibold text-amber-800 dark:text-amber-300">
                      Wajib
                    </span>
                  )}
                </div>
                <p className="text-xs text-muted-foreground">
                  Maks. {item.max_files} berkas{item.alternative_group ? ` · Grup alternatif: ${item.alternative_group}` : ''}
                </p>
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
