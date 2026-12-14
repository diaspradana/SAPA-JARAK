import React, { useEffect, useRef, useState } from 'react';
import { ArrowLeft, FileText, X } from 'lucide-react';
import { apiClient } from '../../api/apiClient';
import { Button } from '../../components/ui/button';
import { Input } from '../../components/ui/input';

const MAX_FILE_BYTES = 10 * 1024 * 1024;
const ACCEPTED_TYPES = new Set([
  'image/jpeg',
  'image/png',
  'application/pdf'
]);

function isAcceptedFile(file) {
  const extension = file.name.split('.').pop().toLowerCase();
  return ACCEPTED_TYPES.has(file.type) || ['jpg', 'jpeg', 'png', 'pdf'].includes(extension);
}

function formatFieldError(errors, field) {
  const value = errors[field];
  return Array.isArray(value) ? value[0] : value;
}

export default function KasunCompleteDataView({ applicationId, onBack, onComplete }) {
  const formRef = useRef(null);
  const submitLock = useRef(false);
  const [application, setApplication] = useState(null);
  const [requirements, setRequirements] = useState([]);
  const [files, setFiles] = useState({});
  const [loading, setLoading] = useState(true);
  const [loadError, setLoadError] = useState('');
  const [fieldErrors, setFieldErrors] = useState({});
  const [errorMessage, setErrorMessage] = useState('');
  const [nik, setNik] = useState('');
  const [kkNumber, setKkNumber] = useState('');
  const [phone, setPhone] = useState('');
  const [submitting, setSubmitting] = useState(false);
  const [reloadKey, setReloadKey] = useState(0);
  const errorSummary = useRef(null);

  useEffect(() => {
    let active = true;
    setLoading(true);
    setLoadError('');
    setApplication(null);
    setRequirements([]);

    apiClient.get(`/kasun/applications/${applicationId}`)
      .then(async (detailPayload) => {
        if (!active) return;
        const detail = detailPayload.data;
        if (detail.status !== 'NEEDS_COMPLETION') {
          setLoadError('Data hanya dapat dilengkapi pada pengajuan berstatus Perlu Dilengkapi.');
          return;
        }
        setApplication(detail);
        const configPayload = await apiClient.get(
          `/public/form-config?type=${encodeURIComponent(detail.assistance_type)}`,
          { auth: false }
        );
        if (active) setRequirements(Array.isArray(configPayload.data) ? configPayload.data : []);
      })
      .catch((requestError) => {
        if (!active) return;
        setLoadError(
          requestError.status === 403
            ? 'Pengajuan ini berada di luar wilayah dusun Anda.'
            : requestError.status === 404
              ? 'Pengajuan tidak ditemukan.'
              : requestError.message || 'Data pengajuan tidak dapat dimuat.'
        );
      })
      .finally(() => {
        if (active) setLoading(false);
      });

    return () => { active = false; };
  }, [applicationId, reloadKey]);

  const focusFirstError = () => {
    window.setTimeout(() => {
      const field = formRef.current?.querySelector('[aria-invalid="true"]');
      if (field) field.focus();
      else errorSummary.current?.focus();
    }, 0);
  };

  const addFiles = (requirement, event) => {
    const selected = Array.from(event.target.files || []);
    event.target.value = '';
    setFieldErrors({});

    const existingCount = (application?.documents || [])
      .filter((document) => document.document_type === requirement.document_type)
      .length;
    const selectedFiles = files[requirement.document_type] || [];
    const maxFiles = requirement.max_files === null ? null : Number(requirement.max_files);
    const availableCount = maxFiles === null
      ? selected.length
      : Math.max(0, maxFiles - existingCount - selectedFiles.length);
    if (availableCount === 0) {
      setFieldErrors({
        [`documents.${requirement.document_type}`]: [
          `Batas berkas ${requirement.label} sudah tercapai.`
        ]
      });
      return;
    }

    const valid = [];
    for (const file of selected.slice(0, availableCount)) {
      if (!isAcceptedFile(file)) {
        setFieldErrors((current) => ({
          ...current,
          [`documents.${requirement.document_type}`]: ['Gunakan berkas JPG, PNG, atau PDF.']
        }));
        continue;
      }
      if (file.size > MAX_FILE_BYTES) {
        setFieldErrors((current) => ({
          ...current,
          [`documents.${requirement.document_type}`]: ['Ukuran setiap berkas maksimal 10 MB.']
        }));
        continue;
      }
      valid.push(file);
    }

    if (selected.length > availableCount) {
      setFieldErrors((current) => ({
        ...current,
        [`documents.${requirement.document_type}`]: [`Maksimal ${maxFiles} berkas untuk jenis ini.`]
      }));
    }
    if (valid.length) {
      setFiles((current) => ({
        ...current,
        [requirement.document_type]: [...(current[requirement.document_type] || []), ...valid]
      }));
    }
  };

  const removeFile = (documentType, index) => {
    setFiles((current) => ({
      ...current,
      [documentType]: (current[documentType] || []).filter((_, fileIndex) => fileIndex !== index)
    }));
  };

  const submitCompletion = async (event) => {
    event.preventDefault();
    if (submitLock.current || !application) return;

    const beneficiary = application.beneficiary || {};
    const submittedNik = beneficiary.nik ? '' : nik.trim();
    const submittedKkNumber = beneficiary.kk_number ? '' : kkNumber.trim();
    const submittedPhone = beneficiary.phone ? '' : phone.trim();
    const totalFiles = Object.values(files).reduce((count, items) => count + items.length, 0);
    if (!submittedNik && !submittedKkNumber && !submittedPhone && totalFiles === 0) {
      setErrorMessage('Isi minimal satu data penerima atau unggah dokumen tambahan.');
      focusFirstError();
      return;
    }
    if (submittedNik && !/^\d{16}$/.test(submittedNik)) {
      setFieldErrors({ nik: ['NIK harus terdiri dari 16 angka.'] });
      focusFirstError();
      return;
    }
    if (submittedKkNumber && !/^\d{16}$/.test(submittedKkNumber)) {
      setFieldErrors({ kk_number: ['Nomor KK harus terdiri dari 16 angka.'] });
      focusFirstError();
      return;
    }
    if (submittedPhone.length > 30) {
      setFieldErrors({ phone: ['Nomor WhatsApp maksimal 30 karakter.'] });
      focusFirstError();
      return;
    }

    submitLock.current = true;
    setSubmitting(true);
    setErrorMessage('');
    setFieldErrors({});

    const body = new FormData();
    if (submittedNik) body.append('nik', submittedNik);
    if (submittedKkNumber) body.append('kk_number', submittedKkNumber);
    if (submittedPhone) body.append('phone', submittedPhone);
    Object.entries(files).forEach(([documentType, items]) => {
      items.forEach((file) => body.append(`documents[${documentType}][]`, file));
    });

    try {
      const payload = await apiClient.post(`/kasun/applications/${applicationId}/complete-data`, body);
      onComplete(payload.message || 'Data pengajuan berhasil dilengkapi dan dikirim kembali ke antrean survei.');
    } catch (requestError) {
      const errors = { ...(requestError.fieldErrors || {}) };
      Object.entries(requestError.fieldErrors || {}).forEach(([key, messages]) => {
        if (!key.startsWith('documents.')) return;
        const documentType = key.split('.')[1];
        const documentKey = `documents.${documentType}`;
        errors[documentKey] = [...(errors[documentKey] || []), ...messages];
      });
      setFieldErrors(errors);
      setErrorMessage(requestError.message || 'Data pengajuan tidak dapat dilengkapi.');
      focusFirstError();
    } finally {
      submitLock.current = false;
      setSubmitting(false);
    }
  };

  if (loading) {
    return <p className="p-5 text-sm text-muted-foreground" role="status">Memuat data pengajuan...</p>;
  }

  if (loadError || !application) {
    return (
      <section className="space-y-4 p-4 sm:p-6">
        <Button type="button" variant="outline" size="lg" onClick={onBack}>
          <ArrowLeft size={16} className="mr-2" aria-hidden="true" /> Kembali ke detail
        </Button>
        <div role="alert" className="rounded-lg border border-destructive/50 p-3 text-sm">{loadError || 'Data pengajuan tidak tersedia.'}</div>
        {loadError.includes('tidak dapat dimuat') && (
          <Button type="button" variant="outline" size="lg" onClick={() => setReloadKey((value) => value + 1)}>Coba lagi</Button>
        )}
      </section>
    );
  }

  const beneficiary = application.beneficiary || {};

  return (
    <form ref={formRef} onSubmit={submitCompletion} noValidate className="space-y-5 p-4 sm:p-6">
      <header className="flex flex-wrap items-start justify-between gap-3">
        <div>
          <p className="text-sm font-semibold text-emerald-800 dark:text-emerald-300">Pelengkapan data</p>
          <h1 className="mt-1 text-xl font-bold text-foreground">Lengkapi pengajuan</h1>
          <p className="mt-1 break-all text-sm text-muted-foreground">{application.ticket_number}</p>
        </div>
        <Button type="button" variant="outline" size="lg" onClick={onBack} disabled={submitting}>
          <ArrowLeft size={16} className="mr-2" aria-hidden="true" /> Kembali ke detail
        </Button>
      </header>

      {errorMessage && (
        <div ref={errorSummary} tabIndex={-1} role="alert" aria-live="assertive" className="rounded-lg border border-destructive/50 p-3 text-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring">
          {errorMessage}
        </div>
      )}

      <section className="space-y-3 rounded-lg border border-border p-4">
        <h2 className="font-bold text-foreground">Data penerima manfaat</h2>
        {[
          { key: 'nik', label: 'NIK', value: beneficiary.nik, input: nik, setInput: setNik, maxLength: 16, inputMode: 'numeric' },
          { key: 'kk_number', label: 'Nomor KK', value: beneficiary.kk_number, input: kkNumber, setInput: setKkNumber, maxLength: 16, inputMode: 'numeric' },
          { key: 'phone', label: 'Nomor WhatsApp penerima', value: beneficiary.phone, input: phone, setInput: setPhone, maxLength: 30, inputMode: 'tel' }
        ].map((field) => (
          <div key={field.key}>
            <label htmlFor={`complete-${field.key}`} className="mb-1 block text-sm font-medium">{field.label}</label>
            {field.value ? (
              <Input id={`complete-${field.key}`} value={field.value} readOnly aria-readonly="true" className="bg-muted" />
            ) : (
              <Input
                id={`complete-${field.key}`}
                inputMode={field.inputMode}
                maxLength={field.maxLength}
                value={field.input}
                onChange={(event) => field.setInput(
                  field.key === 'nik' || field.key === 'kk_number'
                    ? event.target.value.replace(/\D/g, '').slice(0, field.maxLength)
                    : event.target.value
                )}
                aria-invalid={Boolean(formatFieldError(fieldErrors, field.key))}
                aria-describedby={`complete-${field.key}-error`}
              />
            )}
            {formatFieldError(fieldErrors, field.key) && (
              <p id={`complete-${field.key}-error`} className="mt-1 text-sm text-destructive" role="alert" aria-live="polite">
                {formatFieldError(fieldErrors, field.key)}
              </p>
            )}
          </div>
        ))}
      </section>

      <section className="space-y-3">
        <div>
          <h2 className="font-bold text-foreground">Dokumen tambahan (opsional)</h2>
          <p className="mt-1 text-sm text-muted-foreground">Pilih jenis dokumen aktif untuk bantuan ini. Maksimal 10 MB per berkas.</p>
        </div>
        {requirements.length === 0 && <p className="text-sm text-muted-foreground">Tidak ada jenis dokumen aktif yang tersedia.</p>}
        {requirements.map((requirement) => {
          const currentFiles = (application.documents || [])
            .filter((document) => document.document_type === requirement.document_type);
          const selectedFiles = files[requirement.document_type] || [];
          const errorKey = `documents.${requirement.document_type}`;
          const max = requirement.max_files === null ? null : Number(requirement.max_files);
          const reachedLimit = max !== null && currentFiles.length + selectedFiles.length >= max;
          return (
            <fieldset key={requirement.document_type} className="space-y-2 rounded-lg border border-border p-3">
              <legend className="px-1 text-sm font-semibold text-foreground">{requirement.label}</legend>
              <p className="text-xs text-muted-foreground">
                Berkas saat ini: {currentFiles.length}
                {max !== null ? ` dari maksimal ${max}` : ''}
              </p>
              <label htmlFor={`complete-doc-${requirement.document_type}`} className="block text-sm font-medium">Tambah berkas</label>
              <input
                id={`complete-doc-${requirement.document_type}`}
                type="file"
                accept=".jpg,.jpeg,.png,.pdf,image/jpeg,image/png,application/pdf"
                multiple
                disabled={reachedLimit}
                onChange={(event) => addFiles(requirement, event)}
                aria-invalid={Boolean(formatFieldError(fieldErrors, errorKey))}
                aria-describedby={`complete-doc-error-${requirement.document_type}`}
                className="min-h-11 w-full rounded-md border border-input bg-background p-2 text-sm text-foreground file:mr-3 file:min-h-8 file:rounded-md file:border-0 file:bg-muted file:px-3"
              />
              {formatFieldError(fieldErrors, errorKey) && (
                <p id={`complete-doc-error-${requirement.document_type}`} className="text-sm text-destructive" role="alert" aria-live="polite">
                  {formatFieldError(fieldErrors, errorKey)}
                </p>
              )}
              {selectedFiles.map((file, index) => (
                <div key={`${file.name}-${index}`} className="flex items-center gap-2 rounded-md bg-muted/40 p-2">
                  <FileText size={18} className="shrink-0 text-muted-foreground" aria-hidden="true" />
                  <span className="min-w-0 flex-1 break-all text-xs text-foreground">{file.name}</span>
                  <Button type="button" variant="outline" size="lg" onClick={() => removeFile(requirement.document_type, index)} aria-label={`Hapus ${file.name}`}>
                    <X size={15} aria-hidden="true" /> Hapus
                  </Button>
                </div>
              ))}
            </fieldset>
          );
        })}
      </section>

      {formatFieldError(fieldErrors, 'completion') && (
        <p className="text-sm text-destructive" role="alert" aria-live="polite">
          {formatFieldError(fieldErrors, 'completion')}
        </p>
      )}
      <div className="flex flex-col-reverse justify-between gap-2 border-t border-border pt-4 sm:flex-row">
        <Button type="button" variant="outline" size="lg" onClick={onBack} disabled={submitting}>Kembali ke detail</Button>
        <Button type="submit" size="lg" disabled={submitting}>
          {submitting ? 'Menyimpan...' : 'Simpan dan kirim kembali ke antrean'}
        </Button>
      </div>
    </form>
  );
}
