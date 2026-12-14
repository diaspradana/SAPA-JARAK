import React, { useCallback, useEffect, useState } from 'react';
import { ArrowDown, ArrowUp, Pencil, Plus, Power, Trash2 } from 'lucide-react';
import { apiClient } from '../../../api/apiClient';
import { ASSISTANCE_TYPES } from '../../../data/applicationConstants';
import { showConfirm } from '../../../utils/sweetalert';
import { Button } from '../../../components/ui/button';
import { Input } from '../../../components/ui/input';
import { Label } from '../../../components/ui/label';

const EMPTY_FORM = {
  id: null,
  type: 'RTLH',
  label: '',
  input_type: 'boolean',
  optionsText: '',
  sort_order: 0,
  is_active: true
};

export default function SurveyCriteriaTab({ onNotify }) {
  const [typeFilter, setTypeFilter] = useState('RTLH');
  const [criteria, setCriteria] = useState([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');

  const [form, setForm] = useState(EMPTY_FORM);
  const [formOpen, setFormOpen] = useState(false);
  const [saving, setSaving] = useState(false);
  const [reordering, setReordering] = useState(false);
  const [fieldErrors, setFieldErrors] = useState({});
  const [formError, setFormError] = useState('');

  const loadCriteria = useCallback(() => {
    setLoading(true);
    setError('');
    apiClient.get(`/desa/survey-criteria?type=${encodeURIComponent(typeFilter)}`)
      .then((payload) => {
        setCriteria(Array.isArray(payload.data) ? payload.data : []);
      })
      .catch((requestError) => {
        setError(requestError.message || 'Kriteria survei gagal dimuat.');
      })
      .finally(() => setLoading(false));
  }, [typeFilter]);

  useEffect(() => {
    loadCriteria();
  }, [loadCriteria]);

  const openCreate = () => {
    setForm({
      ...EMPTY_FORM,
      type: typeFilter,
      sort_order: criteria.length + 1
    });
    setFieldErrors({});
    setFormError('');
    setFormOpen(true);
  };

  const openEdit = (item) => {
    setForm({
      id: item.id,
      type: item.type || typeFilter,
      label: item.label || '',
      input_type: item.input_type || 'boolean',
      optionsText: Array.isArray(item.options) ? item.options.join('\n') : '',
      sort_order: Number(item.sort_order ?? 0),
      is_active: Boolean(item.is_active)
    });
    setFieldErrors({});
    setFormError('');
    setFormOpen(true);
  };

  const handleSave = async (event) => {
    event.preventDefault();
    if (saving) return;

    const options = form.input_type === 'select'
      ? form.optionsText.split('\n').map((item) => item.trim()).filter(Boolean)
      : null;

    if (form.input_type === 'select' && (!options || options.length < 2)) {
      setFieldErrors({ options: ['Tipe select wajib memiliki minimal 2 opsi (satu opsi per baris).'] });
      return;
    }

    setSaving(true);
    setFieldErrors({});
    setFormError('');

    const payload = {
      type: form.type,
      label: form.label.trim(),
      input_type: form.input_type,
      options,
      sort_order: Number(form.sort_order) || 0,
      is_active: Boolean(form.is_active)
    };

    try {
      if (form.id) {
        await apiClient.put(`/desa/survey-criteria/${form.id}`, payload);
        onNotify?.('Kriteria survei berhasil diperbarui.', 'success');
      } else {
        await apiClient.post('/desa/survey-criteria', payload);
        onNotify?.('Kriteria survei berhasil ditambahkan.', 'success');
      }
      setFormOpen(false);
      loadCriteria();
    } catch (requestError) {
      const serverErrors = requestError.fieldErrors || {};
      setFieldErrors(serverErrors);
      const labelMsg = serverErrors.label?.[0] || '';
      if (labelMsg.toLowerCase().includes('sudah dipakai')) {
        setFormError(`${labelMsg} Saran: nonaktifkan kriteria ini lalu buat kriteria baru.`);
      } else {
        setFormError(requestError.message || 'Kriteria survei gagal disimpan.');
      }
    } finally {
      setSaving(false);
    }
  };

  const handleToggleActive = async (item) => {
    try {
      await apiClient.put(`/desa/survey-criteria/${item.id}`, {
        is_active: !item.is_active
      });
      onNotify?.(
        item.is_active ? 'Kriteria dinonaktifkan.' : 'Kriteria diaktifkan.',
        'success'
      );
      loadCriteria();
    } catch (requestError) {
      onNotify?.(requestError.message || 'Status kriteria gagal diubah.', 'error');
    }
  };

  const handleDelete = async (item) => {
    const confirmResult = await showConfirm({
      title: `Nonaktifkan / hapus "${item.label}"?`,
      text: 'Jika kriteria sudah memiliki jawaban survei, sistem akan menonaktifkannya agar riwayat jawaban tetap terbaca.',
      icon: 'warning',
      confirmButtonText: 'Lanjutkan',
      confirmColorClass: 'bg-rose-700 hover:bg-rose-800'
    });
    if (!confirmResult.isConfirmed) return;

    try {
      const response = await apiClient.delete(`/desa/survey-criteria/${item.id}`);
      onNotify?.(response.message || 'Kriteria survei diperbarui.', 'success');
      loadCriteria();
    } catch (requestError) {
      onNotify?.(requestError.message || 'Tindakan gagal diproses.', 'error');
    }
  };

  const activeCriteria = criteria.filter((item) => item.is_active);

  const moveActiveCriterion = async (itemId, direction) => {
    if (reordering) return;
    const index = activeCriteria.findIndex((item) => item.id === itemId);
    const swapIndex = direction === 'up' ? index - 1 : index + 1;
    if (index < 0 || swapIndex < 0 || swapIndex >= activeCriteria.length) return;

    const reorderedIds = activeCriteria.map((item) => item.id);
    const temp = reorderedIds[index];
    reorderedIds[index] = reorderedIds[swapIndex];
    reorderedIds[swapIndex] = temp;

    setReordering(true);
    try {
      await apiClient.post('/desa/survey-criteria/reorder', {
        type: typeFilter,
        ids: reorderedIds
      });
      onNotify?.('Urutan kriteria berhasil diperbarui.', 'success');
      loadCriteria();
    } catch (requestError) {
      onNotify?.(requestError.message || 'Urutan kriteria gagal diperbarui.', 'error');
    } finally {
      setReordering(false);
    }
  };

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <div>
          <h2 className="text-lg font-bold text-foreground">Checklist Survei Lapangan</h2>
          <p className="text-xs text-muted-foreground">
            Atur kriteria survei per jenis bantuan. Kriteria yang sudah dipakai tidak bisa diubah label/tipe/opsinya — nonaktifkan lalu buat baru.
          </p>
        </div>
        <div className="flex items-center gap-2">
          <select
            aria-label="Filter jenis bantuan kriteria"
            value={typeFilter}
            onChange={(event) => {
              setTypeFilter(event.target.value);
              setFormOpen(false);
            }}
            className="min-h-9 rounded-md border border-input bg-background px-3 text-sm"
          >
            <option value="RTLH">{ASSISTANCE_TYPES.RTLH.label}</option>
            <option value="DISABILITAS">{ASSISTANCE_TYPES.DISABILITAS.label}</option>
          </select>
          <Button type="button" size="sm" onClick={openCreate}>
            <Plus size={15} className="mr-1.5" /> Tambah Kriteria
          </Button>
        </div>
      </div>

      {formOpen && (
        <form onSubmit={handleSave} className="space-y-3 rounded-xl border border-border bg-muted/20 p-4">
          <h3 className="text-sm font-bold text-foreground">
            {form.id ? 'Ubah Kriteria Survei' : 'Tambah Kriteria Survei'}
          </h3>
          {formError && (
            <p className="rounded-md border border-destructive/50 bg-destructive/10 p-2.5 text-xs text-destructive" role="alert">
              {formError}
            </p>
          )}
          <div className="grid gap-3 sm:grid-cols-2">
            <div className="space-y-1">
              <Label htmlFor="sc-label">Label kriteria</Label>
              <Input
                id="sc-label"
                value={form.label}
                maxLength={255}
                required
                onChange={(event) => setForm((c) => ({ ...c, label: event.target.value }))}
              />
              {fieldErrors.label && <p className="text-xs text-destructive">{fieldErrors.label[0]}</p>}
            </div>
            <div className="space-y-1">
              <Label htmlFor="sc-input-type">Tipe input</Label>
              <select
                id="sc-input-type"
                value={form.input_type}
                onChange={(event) => setForm((c) => ({ ...c, input_type: event.target.value }))}
                className="min-h-10 w-full rounded-md border border-input bg-background px-3 text-sm"
              >
                <option value="boolean">Ya / Tidak (boolean)</option>
                <option value="select">Pilihan Ganda (select)</option>
                <option value="text">Teks Bebas (text)</option>
              </select>
            </div>
          </div>

          {form.input_type === 'select' && (
            <div className="space-y-1">
              <Label htmlFor="sc-options">Opsi pilihan (satu opsi per baris, minimal 2)</Label>
              <textarea
                id="sc-options"
                rows={3}
                value={form.optionsText}
                onChange={(event) => setForm((c) => ({ ...c, optionsText: event.target.value }))}
                placeholder={'Baik\nRusak Ringan\nRusak Berat'}
                className="w-full rounded-md border border-input bg-background px-3 py-2 text-sm"
              />
              {(fieldErrors.options || fieldErrors['options.1']) && (
                <p className="text-xs text-destructive">
                  {fieldErrors.options?.[0] || fieldErrors['options.1']?.[0]}
                </p>
              )}
            </div>
          )}

          <div className="grid gap-3 sm:grid-cols-2">
            <div className="space-y-1">
              <Label htmlFor="sc-sort">Urutan</Label>
              <Input
                id="sc-sort"
                type="number"
                min={0}
                value={form.sort_order}
                onChange={(event) => setForm((c) => ({ ...c, sort_order: event.target.value }))}
              />
            </div>
            <label className="flex items-center gap-2 pt-6 text-sm">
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

      {loading && <p className="text-sm text-muted-foreground" role="status">Memuat kriteria survei...</p>}
      {error && <p className="text-sm text-destructive" role="alert">{error}</p>}

      {!loading && !error && criteria.length === 0 && (
        <p className="rounded-lg bg-muted/40 p-4 text-sm text-muted-foreground">Belum ada kriteria survei untuk jenis bantuan ini.</p>
      )}

      {!loading && !error && criteria.length > 0 && (
        <ul className="space-y-2">
          {criteria.map((item) => {
            const activeIndex = item.is_active
              ? activeCriteria.findIndex((activeItem) => activeItem.id === item.id)
              : -1;
            return (
              <li key={item.id} className="flex flex-col gap-3 rounded-lg border border-border p-3 sm:flex-row sm:items-center sm:justify-between">
                <div className="min-w-0 space-y-1">
                  <div className="flex flex-wrap items-center gap-2">
                    <span className="font-mono text-xs text-muted-foreground">#{item.sort_order}</span>
                    <p className="font-semibold text-foreground">{item.label}</p>
                    <span className="rounded bg-muted px-2 py-0.5 text-[11px] font-medium text-foreground">
                      {item.input_type}
                    </span>
                    <span className={`rounded px-2 py-0.5 text-[11px] font-semibold ${
                      item.is_active
                        ? 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-300'
                        : 'bg-muted text-muted-foreground'
                    }`}>
                      {item.is_active ? 'Aktif' : 'Nonaktif'}
                    </span>
                  </div>
                  {item.input_type === 'select' && Array.isArray(item.options) && (
                    <p className="text-xs text-muted-foreground">Opsi: {item.options.join(', ')}</p>
                  )}
                </div>
                <div className="flex flex-wrap gap-1.5">
                  {item.is_active && (
                    <>
                      <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        disabled={reordering || activeIndex <= 0}
                        onClick={() => moveActiveCriterion(item.id, 'up')}
                        aria-label={`Naikkan urutan ${item.label}`}
                      >
                        <ArrowUp size={14} />
                      </Button>
                      <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        disabled={reordering || activeIndex === -1 || activeIndex >= activeCriteria.length - 1}
                        onClick={() => moveActiveCriterion(item.id, 'down')}
                        aria-label={`Turunkan urutan ${item.label}`}
                      >
                        <ArrowDown size={14} />
                      </Button>
                    </>
                  )}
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
            );
          })}
        </ul>
      )}
    </div>
  );
}
