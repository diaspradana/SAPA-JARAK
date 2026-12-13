import React, { useEffect, useRef, useState } from 'react';
import { CheckCircle2, ChevronLeft, ChevronRight, Copy, FileText } from 'lucide-react';
import { apiClient } from '../../api/apiClient';
import { ASSISTANCE_TYPES } from '../../data/applicationConstants';
import { useApp } from '../../context/AppContext';
import useHamletOptions from '../../hooks/useHamletOptions';
import MapLocationPicker from '../../components/common/MapLocationPicker';
import { Button } from '../../components/ui/button';
import { Input } from '../../components/ui/input';

const STEPS = ['Jenis bantuan', 'Pemohon', 'Penerima manfaat', 'Dokumen', 'Tinjau dan kirim'];
const MAX_FILE_BYTES = 10 * 1024 * 1024;
const ALLOWED_IMAGE_TYPES = new Set(['image/jpeg', 'image/png']);

const EMPTY_FORM = {
  reporter_name: '',
  reporter_phone: '',
  reporter_relationship: '',
  is_on_behalf: false,
  beneficiary_name: '',
  nik: '',
  kk_number: '',
  hamlet_id: '',
  rt: '',
  rw: '',
  address: '',
  description: '',
  latitude: null,
  longitude: null
};

function retrySeconds(value) {
  if (!value) return 0;
  const seconds = Number(value);
  if (Number.isFinite(seconds)) return Math.max(0, Math.ceil(seconds));
  const dateSeconds = Math.ceil((Date.parse(value) - Date.now()) / 1000);
  return Number.isFinite(dateSeconds) ? Math.max(0, dateSeconds) : 0;
}

function fileExtension(name) {
  return String(name || '').split('.').pop().toLowerCase();
}

function isImageFile(file) {
  return ALLOWED_IMAGE_TYPES.has(file.type) || ['jpg', 'jpeg', 'png'].includes(fileExtension(file.name));
}

function isPdfFile(file) {
  return file.type === 'application/pdf' || fileExtension(file.name) === 'pdf';
}

function loadImage(file) {
  return new Promise((resolve, reject) => {
    const url = URL.createObjectURL(file);
    const image = new Image();
    image.onload = () => {
      URL.revokeObjectURL(url);
      resolve(image);
    };
    image.onerror = () => {
      URL.revokeObjectURL(url);
      reject(new Error('Gambar tidak dapat dibaca.'));
    };
    image.src = url;
  });
}

async function compressImage(file) {
  let source;
  let width;
  let height;
  let closeSource = false;

  if (typeof createImageBitmap === 'function') {
    source = await createImageBitmap(file);
    width = source.width;
    height = source.height;
    closeSource = true;
  } else {
    source = await loadImage(file);
    width = source.naturalWidth;
    height = source.naturalHeight;
  }

  const scale = Math.min(1, 1600 / Math.max(width, height));
  const canvas = document.createElement('canvas');
  canvas.width = Math.max(1, Math.round(width * scale));
  canvas.height = Math.max(1, Math.round(height * scale));
  const context = canvas.getContext('2d');
  if (!context) {
    if (closeSource) source.close();
    throw new Error('Gambar tidak dapat diproses pada perangkat ini.');
  }
  context.drawImage(source, 0, 0, canvas.width, canvas.height);
  if (closeSource) source.close();

  const blob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', 0.8));
  if (!blob) throw new Error('Gambar tidak dapat dikompresi.');
  const name = file.name.replace(/\.[^.]+$/, '') || 'gambar';
  return new File([blob], `${name}.jpg`, { type: 'image/jpeg', lastModified: Date.now() });
}

function requirementGroups(requirements) {
  const groups = [];
  const alternativeGroups = new Map();
  requirements.forEach((requirement) => {
    if (!requirement.alternative_group) {
      groups.push({ key: requirement.document_type, alternative: false, items: [requirement] });
      return;
    }
    if (!alternativeGroups.has(requirement.alternative_group)) {
      const group = {
        key: `alternative-${requirement.alternative_group}`,
        alternative: true,
        items: []
      };
      alternativeGroups.set(requirement.alternative_group, group);
      groups.push(group);
    }
    alternativeGroups.get(requirement.alternative_group).items.push(requirement);
  });
  return groups;
}

function maskedIdentity(value) {
  if (!value) return 'Belum diisi';
  return `${value.slice(0, 4)}${'*'.repeat(Math.max(0, value.length - 8))}${value.slice(-4)}`;
}

function formatFieldError(errors, key) {
  const values = errors[key];
  return Array.isArray(values) ? values[0] : values;
}

export default function SubmissionWizardView() {
  const { setActiveTicketNumber, setCurrentView } = useApp();
  const { hamlets, loading: hamletsLoading, error: hamletsError } = useHamletOptions();
  const formRef = useRef(null);
  const errorSummaryRef = useRef(null);
  const documentsRef = useRef({});
  const configRequestRef = useRef(0);
  const submissionLockRef = useRef(false);
  const [step, setStep] = useState(1);
  const [assistanceType, setAssistanceType] = useState('');
  const [requirements, setRequirements] = useState([]);
  const [configLoading, setConfigLoading] = useState(false);
  const [configError, setConfigError] = useState('');
  const [form, setForm] = useState(EMPTY_FORM);
  const [otpCode, setOtpCode] = useState('');
  const [otpSent, setOtpSent] = useState(false);
  const [otpCooldown, setOtpCooldown] = useState(0);
  const [otpBusy, setOtpBusy] = useState(false);
  const [otpMessage, setOtpMessage] = useState('');
  const [documents, setDocuments] = useState({});
  const [documentMessage, setDocumentMessage] = useState('');
  const [fieldErrors, setFieldErrors] = useState({});
  const [errorMessage, setErrorMessage] = useState('');
  const [consent, setConsent] = useState(false);
  const [submitting, setSubmitting] = useState(false);
  const [uploadProgress, setUploadProgress] = useState(0);
  const [success, setSuccess] = useState(null);
  const [copyMessage, setCopyMessage] = useState('');

  useEffect(() => {
    documentsRef.current = documents;
  }, [documents]);

  useEffect(() => () => {
    Object.values(documentsRef.current).flat().forEach((item) => {
      if (item.preview) URL.revokeObjectURL(item.preview);
    });
  }, []);

  useEffect(() => {
    if (otpCooldown <= 0) return undefined;
    const timer = window.setInterval(() => setOtpCooldown((value) => Math.max(0, value - 1)), 1000);
    return () => window.clearInterval(timer);
  }, [otpCooldown]);

  const updateForm = (key, value) => {
    setForm((current) => ({ ...current, [key]: value }));
    setFieldErrors((current) => ({ ...current, [key]: undefined }));
    if (key === 'reporter_phone') {
      setOtpSent(false);
      setOtpCode('');
      setOtpMessage('');
      setOtpCooldown(0);
    }
  };

  const focusFirstError = () => {
    window.setTimeout(() => {
      const field = formRef.current?.querySelector('[aria-invalid="true"]');
      if (field) field.focus();
      else errorSummaryRef.current?.focus();
    }, 0);
  };

  const selectAssistanceType = async (type) => {
    const requestId = configRequestRef.current + 1;
    configRequestRef.current = requestId;
    setAssistanceType(type);
    setConfigError('');
    setDocumentMessage('');
    setFieldErrors({});
    Object.values(documentsRef.current).flat().forEach((item) => {
      if (item.preview) URL.revokeObjectURL(item.preview);
    });
    setDocuments({});
    setConfigLoading(true);
    try {
      const payload = await apiClient.get(`/public/form-config?type=${encodeURIComponent(type)}`, { auth: false });
      if (!Array.isArray(payload.data)) throw new Error('Daftar dokumen tidak dapat dimuat.');
      if (configRequestRef.current === requestId) setRequirements(payload.data);
    } catch (requestError) {
      if (configRequestRef.current === requestId) {
        setRequirements([]);
        setConfigError(requestError.message || 'Daftar dokumen tidak dapat dimuat.');
      }
    } finally {
      if (configRequestRef.current === requestId) setConfigLoading(false);
    }
  };

  const requestOtp = async () => {
    if (otpBusy || !form.reporter_name.trim() || !form.reporter_phone.trim()) {
      if (!form.reporter_name.trim()) {
        setFieldErrors((current) => ({ ...current, reporter_name: ['Nama pemohon wajib diisi.'] }));
      }
      if (!form.reporter_phone.trim()) {
        setFieldErrors((current) => ({ ...current, reporter_phone: ['Nomor WhatsApp wajib diisi.'] }));
      }
      focusFirstError();
      return;
    }
    setOtpBusy(true);
    setErrorMessage('');
    setOtpMessage('');
    setFieldErrors({});
    try {
      const payload = await apiClient.post('/public/otp/request', {
        phone: form.reporter_phone.trim(),
        name: form.reporter_name.trim()
      }, { auth: false });
      setOtpSent(true);
      setOtpCooldown(60);
      if (import.meta.env.DEV && payload.simulation_otp) {
        setOtpCode(String(payload.simulation_otp));
      }
      setOtpMessage(payload.message || 'Kode OTP telah diminta.');
    } catch (requestError) {
      setOtpCooldown(retrySeconds(requestError.retryAfter));
      setErrorMessage(requestError.message || 'Kode OTP tidak dapat diminta.');
      if (requestError.fieldErrors?.phone) setFieldErrors({ reporter_phone: requestError.fieldErrors.phone });
      focusFirstError();
    } finally {
      setOtpBusy(false);
    }
  };

  const maxFilesFor = (requirement) => {
    const value = Number(requirement.max_files);
    return Number.isInteger(value) && value > 0 ? value : 5;
  };

  const handleFilesSelected = async (requirement, event) => {
    const selected = Array.from(event.target.files || []);
    event.target.value = '';
    setDocumentMessage('');
    setFieldErrors({});
    if (!selected.length) return;

    const currentFiles = documents[requirement.document_type] || [];
    const availableSlots = Math.max(0, maxFilesFor(requirement) - currentFiles.length);
    if (availableSlots === 0) {
      setDocumentMessage(`Batas berkas untuk ${requirement.label} sudah tercapai.`);
      return;
    }

    const nextFiles = [];
    for (const file of selected.slice(0, availableSlots)) {
      if (file.size > MAX_FILE_BYTES) {
        setDocumentMessage(`${file.name}: ukuran berkas awal melebihi 10 MB.`);
        continue;
      }

      try {
        let preparedFile;
        if (isImageFile(file)) {
          preparedFile = await compressImage(file);
        } else if (isPdfFile(file)) {
          preparedFile = file;
        } else {
          setDocumentMessage(`${file.name}: gunakan berkas JPG, PNG, atau PDF.`);
          continue;
        }

        if (preparedFile.size > MAX_FILE_BYTES) {
          setDocumentMessage(`${file.name}: ukuran setelah diproses melebihi 10 MB.`);
          continue;
        }
        nextFiles.push({
          file: preparedFile,
          preview: URL.createObjectURL(preparedFile)
        });
      } catch (requestError) {
        setDocumentMessage(requestError.message || `Berkas ${file.name} tidak dapat diproses.`);
      }
    }

    if (selected.length > availableSlots) {
      setDocumentMessage(`Jumlah berkas untuk ${requirement.label} dibatasi ${maxFilesFor(requirement)}.`);
    }
    if (nextFiles.length) {
      setDocuments((current) => ({
        ...current,
        [requirement.document_type]: [...(current[requirement.document_type] || []), ...nextFiles]
      }));
    }
  };

  const removeFile = (documentType, index) => {
    const file = documents[documentType]?.[index];
    if (file?.preview) URL.revokeObjectURL(file.preview);
    setDocuments((current) => ({
      ...current,
      [documentType]: (current[documentType] || []).filter((_, fileIndex) => fileIndex !== index)
    }));
  };

  const validateDocuments = () => {
    const errors = {};
    requirementGroups(requirements).forEach((group) => {
      const eligibleItems = group.items.filter((item) => (
        !(form.is_on_behalf && ['KTP', 'KK'].includes(item.document_type))
      ));
      const required = eligibleItems.some((item) => item.is_required);
      if (!required) return;
      const hasAny = eligibleItems.some((item) => (documents[item.document_type] || []).length > 0);
      if (!hasAny) {
        errors[`group:${group.key}`] = group.alternative
          ? 'Unggah minimal satu dokumen dari pilihan ini.'
          : `Dokumen ${eligibleItems[0]?.label || ''} wajib diunggah.`;
      }
    });
    return errors;
  };

  const validateStep = () => {
    const errors = {};
    if (step === 1) {
      if (!assistanceType) errors.assistance_type = ['Pilih jenis bantuan terlebih dahulu.'];
      if (configLoading) errors.assistance_type = ['Tunggu sampai daftar dokumen selesai dimuat.'];
      if (assistanceType && !requirements.length && !configLoading) {
        errors.assistance_type = ['Daftar dokumen belum tersedia. Muat ulang jenis bantuan.'];
      }
    }
    if (step === 2) {
      if (!form.reporter_name.trim()) errors.reporter_name = ['Nama pemohon wajib diisi.'];
      if (!form.reporter_phone.trim()) errors.reporter_phone = ['Nomor WhatsApp wajib diisi.'];
      if (form.is_on_behalf && !form.reporter_relationship.trim()) {
        errors.reporter_relationship = ['Hubungan dengan penerima manfaat wajib diisi.'];
      }
      if (!otpSent) errors.otp_code = ['Minta kode OTP terlebih dahulu.'];
      else if (!/^\d{6}$/.test(otpCode)) errors.otp_code = ['Masukkan kode OTP 6 digit.'];
    }
    if (step === 3) {
      ['beneficiary_name', 'hamlet_id', 'rt', 'rw', 'address', 'description'].forEach((key) => {
        if (!String(form[key] || '').trim()) errors[key] = ['Bagian ini wajib diisi.'];
      });
      if (!form.is_on_behalf && !/^\d{16}$/.test(form.nik)) {
        errors.nik = ['NIK wajib terdiri dari 16 angka.'];
      } else if (form.nik && !/^\d{16}$/.test(form.nik)) {
        errors.nik = ['NIK harus terdiri dari 16 angka.'];
      }
      if (!form.is_on_behalf && !/^\d{16}$/.test(form.kk_number)) {
        errors.kk_number = ['Nomor KK wajib terdiri dari 16 angka.'];
      } else if (form.kk_number && !/^\d{16}$/.test(form.kk_number)) {
        errors.kk_number = ['Nomor KK harus terdiri dari 16 angka.'];
      }
    }
    if (step === 4) {
      Object.assign(errors, validateDocuments());
    }

    setFieldErrors(errors);
    setErrorMessage('');
    if (Object.keys(errors).length) {
      focusFirstError();
      return false;
    }
    return true;
  };

  const goNext = () => {
    if (validateStep()) setStep((current) => Math.min(STEPS.length, current + 1));
  };

  const goBack = () => {
    setFieldErrors({});
    setErrorMessage('');
    setStep((current) => Math.max(1, current - 1));
  };

  const submitApplication = async (event) => {
    event.preventDefault();
    if (submissionLockRef.current) return;
    if (!validateStep() || !consent || submitting) {
      if (!consent) setErrorMessage('Setujui penggunaan data sebelum mengirim pengajuan.');
      return;
    }

    submissionLockRef.current = true;
    setSubmitting(true);
    setUploadProgress(0);
    setErrorMessage('');
    setFieldErrors({});

    const body = new FormData();
    body.append('assistance_type', assistanceType);
    body.append('reporter_name', form.reporter_name.trim());
    body.append('reporter_phone', form.reporter_phone.trim());
    body.append('reporter_relationship', form.is_on_behalf ? form.reporter_relationship.trim() : 'Diri Sendiri');
    body.append('is_on_behalf', form.is_on_behalf ? '1' : '0');
    body.append('beneficiary_name', form.beneficiary_name.trim());
    if (form.nik) body.append('nik', form.nik);
    if (form.kk_number) body.append('kk_number', form.kk_number);
    body.append('hamlet_id', form.hamlet_id);
    body.append('rt', form.rt);
    body.append('rw', form.rw);
    body.append('address', form.address.trim());
    body.append('description', form.description.trim());
    body.append('otp_code', otpCode);
    if (form.latitude !== null && form.longitude !== null) {
      body.append('latitude', String(form.latitude));
      body.append('longitude', String(form.longitude));
    }
    Object.entries(documents).forEach(([documentType, files]) => {
      files.forEach(({ file }) => body.append(`documents[${documentType}][]`, file));
    });

    try {
      const payload = await apiClient.post('/public/applications', body, {
        auth: false,
        onUploadProgress: setUploadProgress
      });
      setSuccess(payload.data);
      setActiveTicketNumber(payload.data.ticket_number);
    } catch (requestError) {
      const errors = { ...(requestError.fieldErrors || {}) };
      Object.entries(requestError.fieldErrors || {}).forEach(([key, messages]) => {
        if (!key.startsWith('documents.')) return;
        const documentType = key.split('.')[1];
        const documentKey = `documents.${documentType}`;
        errors[documentKey] = [...(errors[documentKey] || []), ...messages];
      });
      setFieldErrors(errors);
      setErrorMessage(
        formatFieldError(errors, 'application')
        || requestError.message
        || 'Pengajuan tidak dapat dikirim.'
      );
      const keys = Object.keys(errors);
      if (keys.some((key) => key.startsWith('documents'))) setStep(4);
      else if (keys.some((key) => ['otp_code', 'reporter_name', 'reporter_phone', 'reporter_relationship'].includes(key))) setStep(2);
      else if (keys.some((key) => ['beneficiary_name', 'nik', 'kk_number', 'hamlet_id', 'rt', 'rw', 'address', 'description'].includes(key))) setStep(3);
      else if (errors.assistance_type) setStep(1);
      focusFirstError();
    } finally {
      submissionLockRef.current = false;
      setSubmitting(false);
    }
  };

  const handleFormSubmit = (event) => {
    if (step < STEPS.length) {
      event.preventDefault();
      goNext();
      return;
    }
    submitApplication(event);
  };

  const copyTicket = async () => {
    try {
      await navigator.clipboard.writeText(success.ticket_number);
      setCopyMessage('Nomor tiket berhasil disalin.');
    } catch {
      setCopyMessage('Tidak dapat menyalin otomatis. Silakan pilih dan salin nomor tiket.');
    }
  };

  const openTracking = () => {
    setCurrentView('lacak');
  };

  const renderError = (key) => {
    const message = formatFieldError(fieldErrors, key);
    return message ? <p className="mt-1 text-sm text-destructive" role="alert">{message}</p> : null;
  };

  const selectedHamlet = hamlets.find((hamlet) => String(hamlet.id) === String(form.hamlet_id));
  const groups = requirementGroups(requirements);

  if (success) {
    return (
      <section className="mx-auto max-w-2xl px-4 py-10 sm:px-6">
        <div className="rounded-2xl border border-emerald-700/30 bg-card p-6 text-center shadow-sm sm:p-8">
          <CheckCircle2 size={44} className="mx-auto text-emerald-700" aria-hidden="true" />
          <h1 className="mt-4 text-2xl font-bold text-foreground">Pengajuan berhasil dikirim</h1>
          <p className="mt-2 text-sm text-muted-foreground">Simpan nomor tiket ini untuk memantau status pengajuan.</p>
          <p className="my-5 break-all rounded-lg bg-muted p-4 text-2xl font-bold tracking-wide text-foreground sm:text-3xl">{success.ticket_number}</p>
          <div className="flex flex-col justify-center gap-2 sm:flex-row">
            <Button type="button" size="lg" onClick={copyTicket}>
              <Copy size={16} className="mr-2" aria-hidden="true" /> Salin nomor tiket
            </Button>
            <Button type="button" variant="outline" size="lg" onClick={openTracking}>Lacak tiket</Button>
          </div>
          <p className="mt-4 text-sm text-muted-foreground" aria-live="polite">
            {copyMessage || 'Nomor tiket juga dikirim melalui WhatsApp jika layanan pesan tersedia.'}
          </p>
        </div>
      </section>
    );
  }

  return (
    <section className="mx-auto max-w-4xl px-4 py-6 sm:px-6 sm:py-10">
      <header className="mb-5">
        <p className="text-sm font-semibold text-emerald-800 dark:text-emerald-300">Pengajuan bantuan</p>
        <h1 className="mt-1 text-2xl font-bold text-foreground">Form pengajuan warga</h1>
        <p className="mt-2 rounded-lg bg-muted/50 p-3 text-sm text-muted-foreground">
          Draf dan berkas hanya tersimpan sementara di halaman ini. Jika tab ditutup atau halaman dimuat ulang, isian dan berkas akan hilang.
        </p>
      </header>

      <ol className="mb-5 grid grid-cols-2 gap-2 sm:grid-cols-5" aria-label="Tahapan formulir">
        {STEPS.map((label, index) => (
          <li key={label} aria-current={step === index + 1 ? 'step' : undefined} className={`rounded-lg border p-2 text-xs ${step === index + 1 ? 'border-primary bg-primary/5 font-semibold text-foreground' : 'border-border text-muted-foreground'}`}>
            <span className="mr-1 font-bold">{index + 1}.</span>{label}
          </li>
        ))}
      </ol>

      <form ref={formRef} onSubmit={handleFormSubmit} noValidate className="rounded-2xl border border-border bg-card p-4 shadow-sm sm:p-6">
        {errorMessage && (
          <div ref={errorSummaryRef} tabIndex={-1} className="mb-4 rounded-lg border border-destructive/50 bg-destructive/5 p-3 text-sm text-foreground focus:outline-none focus-visible:ring-2 focus-visible:ring-ring" role="alert" aria-live="assertive">
            {errorMessage}
          </div>
        )}

        {step === 1 && (
          <div className="space-y-4">
            <div>
              <h2 className="text-lg font-bold text-foreground">Pilih jenis bantuan</h2>
              <p className="mt-1 text-sm text-muted-foreground">Pilih layanan yang sesuai dengan kebutuhan penerima manfaat.</p>
            </div>
            <div className="grid gap-3 sm:grid-cols-2">
              {Object.entries(ASSISTANCE_TYPES).map(([type, config]) => (
                <button
                  key={type}
                  type="button"
                  aria-pressed={assistanceType === type}
                  aria-invalid={Boolean(fieldErrors.assistance_type)}
                  aria-describedby="assistance-type-error"
                  onClick={() => selectAssistanceType(type)}
                  className={`min-h-24 rounded-xl border p-4 text-left focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring ${assistanceType === type ? 'border-emerald-700 bg-emerald-50 dark:bg-emerald-950/30' : 'border-border hover:bg-muted/40'}`}
                >
                  <span className="block font-bold text-foreground">{type === 'RTLH' ? 'RTLH' : 'Disabilitas'}</span>
                  <span className="mt-1 block text-sm text-muted-foreground">{config.label}</span>
                  <span className="mt-2 block text-xs text-muted-foreground">
                    {type === 'RTLH'
                      ? 'Untuk warga yang membutuhkan perbaikan rumah.'
                      : 'Untuk warga penyandang disabilitas yang membutuhkan dukungan.'}
                  </span>
                </button>
              ))}
            </div>
            {configLoading && <p role="status" className="text-sm text-muted-foreground">Memuat daftar dokumen...</p>}
            {configError && <p role="alert" className="text-sm text-destructive">{configError}</p>}
            {assistanceType && !configLoading && requirements.length > 0 && (
              <div className="rounded-lg bg-muted/40 p-3">
                <h3 className="text-sm font-semibold text-foreground">Dokumen yang diminta</h3>
                <ul className="mt-2 list-inside list-disc space-y-1 text-sm text-muted-foreground">
                  {requirements.map((requirement) => (
                    <li key={requirement.document_type}>
                      {requirement.label}{requirement.is_required ? ' (wajib)' : ' (opsional)'}
                      {requirement.alternative_group ? ' — dapat menjadi pilihan alternatif' : ''}
                    </li>
                  ))}
                </ul>
              </div>
            )}
            <div id="assistance-type-error">{renderError('assistance_type')}</div>
          </div>
        )}

        {step === 2 && (
          <div className="space-y-4">
            <div>
              <h2 className="text-lg font-bold text-foreground">Data pemohon</h2>
              <p className="mt-1 text-sm text-muted-foreground">Kode OTP dikirim ke nomor WhatsApp pemohon.</p>
            </div>
            <div>
              <label htmlFor="reporter-name" className="mb-1 block text-sm font-medium">Nama pemohon</label>
              <Input id="reporter-name" autoComplete="name" value={form.reporter_name} onChange={(event) => updateForm('reporter_name', event.target.value)} aria-invalid={Boolean(fieldErrors.reporter_name)} aria-describedby="reporter-name-error" />
              <div id="reporter-name-error">{renderError('reporter_name')}</div>
            </div>
            <div>
              <label htmlFor="reporter-phone" className="mb-1 block text-sm font-medium">Nomor WhatsApp</label>
              <Input id="reporter-phone" type="tel" inputMode="tel" autoComplete="tel" value={form.reporter_phone} onChange={(event) => updateForm('reporter_phone', event.target.value)} aria-invalid={Boolean(fieldErrors.reporter_phone)} aria-describedby="reporter-phone-error" />
              <div id="reporter-phone-error">{renderError('reporter_phone')}</div>
            </div>
            <label className="flex min-h-11 items-start gap-3 rounded-lg border border-border p-3 text-sm">
              <input
                type="checkbox"
                className="mt-1 h-4 w-4 accent-emerald-700"
                checked={form.is_on_behalf}
                onChange={(event) => {
                  updateForm('is_on_behalf', event.target.checked);
                  if (!event.target.checked) updateForm('reporter_relationship', '');
                }}
              />
              <span>Saya mengajukan atas nama orang lain</span>
            </label>
            {form.is_on_behalf && (
              <div>
                <label htmlFor="reporter-relationship" className="mb-1 block text-sm font-medium">Hubungan dengan penerima manfaat</label>
                <Input id="reporter-relationship" value={form.reporter_relationship} onChange={(event) => updateForm('reporter_relationship', event.target.value)} aria-invalid={Boolean(fieldErrors.reporter_relationship)} aria-describedby="reporter-relationship-error" />
                <div id="reporter-relationship-error">{renderError('reporter_relationship')}</div>
              </div>
            )}
            <div className="rounded-lg border border-border p-3">
              <div className="flex flex-col gap-3 sm:flex-row sm:items-end">
                <div className="flex-1">
                  <label htmlFor="public-otp" className="mb-1 block text-sm font-medium">Kode OTP 6 digit</label>
                  <Input
                    id="public-otp"
                    inputMode="numeric"
                    autoComplete="one-time-code"
                    maxLength={6}
                    pattern="[0-9]{6}"
                    value={otpCode}
                    onChange={(event) => setOtpCode(event.target.value.replace(/\D/g, '').slice(0, 6))}
                    aria-invalid={Boolean(fieldErrors.otp_code)}
                    aria-describedby="public-otp-error"
                  />
                </div>
                <Button type="button" variant="outline" size="lg" disabled={otpBusy || otpCooldown > 0} onClick={requestOtp}>
                  {otpCooldown > 0 ? `Kirim ulang (${otpCooldown} dtk)` : otpSent ? 'Kirim ulang OTP' : 'Kirim OTP'}
                </Button>
              </div>
              <div id="public-otp-error" aria-live="polite">{renderError('otp_code')}</div>
              {otpMessage && <p className="mt-1 text-sm text-muted-foreground" role="status">{otpMessage}</p>}
            </div>
          </div>
        )}

        {step === 3 && (
          <div className="space-y-4">
            <div>
              <h2 className="text-lg font-bold text-foreground">Data penerima manfaat</h2>
              <p className="mt-1 text-sm text-muted-foreground">Kolom NIK, KK, KTP, dan KK dapat dikosongkan jika pengajuan atas nama orang lain.</p>
            </div>
            <div>
              <label htmlFor="beneficiary-name" className="mb-1 block text-sm font-medium">Nama penerima manfaat</label>
              <Input id="beneficiary-name" autoComplete="off" value={form.beneficiary_name} onChange={(event) => updateForm('beneficiary_name', event.target.value)} aria-invalid={Boolean(fieldErrors.beneficiary_name)} aria-describedby="beneficiary-name-error" />
              <div id="beneficiary-name-error">{renderError('beneficiary_name')}</div>
            </div>
            <div className="grid gap-4 sm:grid-cols-2">
              <div>
                <label htmlFor="beneficiary-nik" className="mb-1 block text-sm font-medium">NIK {form.is_on_behalf ? '(opsional)' : ''}</label>
                <Input id="beneficiary-nik" inputMode="numeric" autoComplete="off" maxLength={16} value={form.nik} onChange={(event) => updateForm('nik', event.target.value.replace(/\D/g, '').slice(0, 16))} aria-invalid={Boolean(fieldErrors.nik)} aria-describedby="beneficiary-nik-error" />
                <div id="beneficiary-nik-error">{renderError('nik')}</div>
              </div>
              <div>
                <label htmlFor="beneficiary-kk" className="mb-1 block text-sm font-medium">Nomor KK {form.is_on_behalf ? '(opsional)' : ''}</label>
                <Input id="beneficiary-kk" inputMode="numeric" autoComplete="off" maxLength={16} value={form.kk_number} onChange={(event) => updateForm('kk_number', event.target.value.replace(/\D/g, '').slice(0, 16))} aria-invalid={Boolean(fieldErrors.kk_number)} aria-describedby="beneficiary-kk-error" />
                <div id="beneficiary-kk-error">{renderError('kk_number')}</div>
              </div>
            </div>
            <div>
              <label htmlFor="beneficiary-hamlet" className="mb-1 block text-sm font-medium">Dusun</label>
              <select
                id="beneficiary-hamlet"
                value={form.hamlet_id}
                onChange={(event) => {
                  setForm((current) => ({ ...current, hamlet_id: event.target.value, rt: '', rw: '' }));
                  setFieldErrors((current) => ({ ...current, hamlet_id: undefined, rt: undefined, rw: undefined }));
                }}
                aria-invalid={Boolean(fieldErrors.hamlet_id)}
                aria-describedby="beneficiary-hamlet-error"
                className="min-h-11 w-full rounded-md border border-input bg-background px-3 text-sm text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                disabled={hamletsLoading}
              >
                <option value="">{hamletsLoading ? 'Memuat dusun...' : 'Pilih dusun'}</option>
                {hamlets.map((hamlet) => <option key={hamlet.id} value={hamlet.id}>{hamlet.name}</option>)}
              </select>
              {hamletsError && <p role="alert" className="mt-1 text-sm text-destructive">{hamletsError}</p>}
              <div id="beneficiary-hamlet-error">{renderError('hamlet_id')}</div>
            </div>
            <div className="grid gap-4 sm:grid-cols-2">
              {['rt', 'rw'].map((key) => {
                const values = selectedHamlet?.[`${key}_values`];
                const options = Array.isArray(values) ? values : [];
                return (
                  <div key={key}>
                    <label htmlFor={`beneficiary-${key}`} className="mb-1 block text-sm font-medium">{key.toUpperCase()}</label>
                    {options.length ? (
                      <select
                        id={`beneficiary-${key}`}
                        value={form[key]}
                        onChange={(event) => updateForm(key, event.target.value)}
                        aria-invalid={Boolean(fieldErrors[key])}
                        aria-describedby={`beneficiary-${key}-error`}
                        className="min-h-11 w-full rounded-md border border-input bg-background px-3 text-sm text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                      >
                        <option value="">Pilih {key.toUpperCase()}</option>
                        {options.map((value) => {
                          const option = typeof value === 'object' ? value.value : value;
                          return <option key={String(option)} value={option}>{typeof value === 'object' ? value.label || option : option}</option>;
                        })}
                      </select>
                    ) : (
                      <Input id={`beneficiary-${key}`} inputMode="numeric" value={form[key]} onChange={(event) => updateForm(key, event.target.value)} aria-invalid={Boolean(fieldErrors[key])} aria-describedby={`beneficiary-${key}-error`} />
                    )}
                    <div id={`beneficiary-${key}-error`}>{renderError(key)}</div>
                  </div>
                );
              })}
            </div>
            <div>
              <label htmlFor="beneficiary-address" className="mb-1 block text-sm font-medium">Alamat</label>
              <textarea id="beneficiary-address" rows={3} value={form.address} onChange={(event) => updateForm('address', event.target.value)} aria-invalid={Boolean(fieldErrors.address)} aria-describedby="beneficiary-address-error" className="w-full rounded-md border border-input bg-background px-3 py-2 text-sm text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring" />
              <div id="beneficiary-address-error">{renderError('address')}</div>
            </div>
            <div>
              <label htmlFor="beneficiary-description" className="mb-1 block text-sm font-medium">Deskripsi kebutuhan</label>
              <textarea id="beneficiary-description" rows={4} value={form.description} onChange={(event) => updateForm('description', event.target.value)} aria-invalid={Boolean(fieldErrors.description)} aria-describedby="beneficiary-description-error" className="w-full rounded-md border border-input bg-background px-3 py-2 text-sm text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring" />
              <div id="beneficiary-description-error">{renderError('description')}</div>
            </div>
            <MapLocationPicker
              coordinates={form.latitude === null ? null : { lat: form.latitude, lng: form.longitude }}
              onChange={(coordinates) => setForm((current) => ({
                ...current,
                latitude: coordinates?.lat ?? null,
                longitude: coordinates?.lng ?? null
              }))}
            />
          </div>
        )}

        {step === 4 && (
          <div className="space-y-4">
            <div>
              <h2 className="text-lg font-bold text-foreground">Unggah dokumen</h2>
              <p className="mt-1 text-sm text-muted-foreground">Format JPG, PNG, atau PDF; maksimal 10 MB per berkas. Foto dikompresi sebelum diunggah.</p>
            </div>
            {groups.map((group, groupIndex) => (
              <fieldset key={group.key} className="space-y-3 rounded-lg border border-border p-3">
                <legend className="px-1 text-sm font-semibold text-foreground">
                  {group.alternative ? 'Unggah salah satu dokumen berikut' : group.items[0].label}
                </legend>
                {group.alternative && <p className="text-xs text-muted-foreground">Pilih minimal satu dokumen dari kelompok ini.</p>}
                {group.items.map((requirement) => {
                  const exempt = form.is_on_behalf && ['KTP', 'KK'].includes(requirement.document_type);
                  const required = Boolean(requirement.is_required && !exempt && !group.alternative);
                  const limit = maxFilesFor(requirement);
                  const files = documents[requirement.document_type] || [];
                  const docError = fieldErrors[`documents.${requirement.document_type}`];
                  return (
                    <div key={requirement.document_type} className="space-y-2 rounded-md bg-muted/30 p-3">
                      <div>
                        <label htmlFor={`document-${requirement.document_type}`} className="block text-sm font-medium text-foreground">
                          {requirement.label}{group.alternative ? '' : required ? ' (wajib)' : ' (opsional)'}
                          {exempt && ' (opsional untuk pengajuan atas nama orang lain)'}
                        </label>
                        <p className="mt-1 text-xs text-muted-foreground">Maksimal {limit} berkas.</p>
                      </div>
                      <input
                        id={`document-${requirement.document_type}`}
                        type="file"
                        accept=".jpg,.jpeg,.png,.pdf,image/jpeg,image/png,application/pdf"
                        multiple
                        onChange={(event) => handleFilesSelected(requirement, event)}
                        aria-invalid={Boolean(docError || fieldErrors[`group:${group.key}`])}
                        aria-describedby={[
                          Array.isArray(docError) ? `document-error-${groupIndex}-${requirement.document_type}` : null,
                          fieldErrors[`group:${group.key}`] ? `document-group-error-${groupIndex}` : null
                        ].filter(Boolean).join(' ') || undefined}
                        className="min-h-11 w-full rounded-md border border-input bg-background p-2 text-sm text-foreground file:mr-3 file:min-h-8 file:rounded-md file:border-0 file:bg-muted file:px-3 file:text-sm"
                      />
                      {Array.isArray(docError) && (
                        <p id={`document-error-${groupIndex}-${requirement.document_type}`} role="alert" className="text-sm text-destructive">
                          {docError[0]}
                        </p>
                      )}
                      {files.map((item, index) => (
                        <div key={`${item.file.name}-${index}`} className="flex items-center gap-3 rounded-md border border-border bg-background p-2">
                          {item.preview ? (
                            item.file.type.startsWith('image/') ? (
                              <img src={item.preview} alt={`Pratinjau ${requirement.label}`} className="h-14 w-14 rounded object-cover" />
                            ) : (
                              <a
                                href={item.preview}
                                target="_blank"
                                rel="noreferrer"
                                className="flex min-h-14 min-w-14 flex-col items-center justify-center rounded border border-border p-1 text-xs text-primary underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                              >
                                <FileText size={22} aria-hidden="true" />
                                Pratinjau PDF
                              </a>
                            )
                          ) : (
                            <FileText size={28} className="shrink-0 text-muted-foreground" aria-hidden="true" />
                          )}
                          <span className="min-w-0 flex-1 break-all text-xs text-foreground">{item.file.name}</span>
                          <Button type="button" variant="outline" size="lg" onClick={() => removeFile(requirement.document_type, index)}>Hapus</Button>
                        </div>
                      ))}
                    </div>
                  );
                })}
                {fieldErrors[`group:${group.key}`] && (
                  <p id={`document-group-error-${groupIndex}`} className="text-sm text-destructive" role="alert">{fieldErrors[`group:${group.key}`]}</p>
                )}
              </fieldset>
            ))}
            {documentMessage && <p className="text-sm text-destructive" role="alert" aria-live="polite">{documentMessage}</p>}
            {renderError('documents')}
          </div>
        )}

        {step === 5 && (
          <div className="space-y-4">
            <div>
              <h2 className="text-lg font-bold text-foreground">Tinjau dan kirim</h2>
              <p className="mt-1 text-sm text-muted-foreground">Periksa kembali ringkasan berikut sebelum mengirim.</p>
            </div>
            <dl className="grid gap-3 rounded-lg bg-muted/30 p-4 sm:grid-cols-2">
              <div><dt className="text-xs text-muted-foreground">Jenis bantuan</dt><dd className="mt-1 text-sm font-medium">{ASSISTANCE_TYPES[assistanceType]?.label}</dd></div>
              <div><dt className="text-xs text-muted-foreground">Pemohon</dt><dd className="mt-1 text-sm font-medium">{form.reporter_name}</dd></div>
              <div><dt className="text-xs text-muted-foreground">Nomor WhatsApp</dt><dd className="mt-1 text-sm font-medium">{form.reporter_phone}</dd></div>
              <div><dt className="text-xs text-muted-foreground">Penerima manfaat</dt><dd className="mt-1 text-sm font-medium">{form.beneficiary_name}</dd></div>
              <div><dt className="text-xs text-muted-foreground">NIK</dt><dd className="mt-1 text-sm font-medium">{maskedIdentity(form.nik)}</dd></div>
              <div><dt className="text-xs text-muted-foreground">Nomor KK</dt><dd className="mt-1 text-sm font-medium">{maskedIdentity(form.kk_number)}</dd></div>
              <div><dt className="text-xs text-muted-foreground">Dusun</dt><dd className="mt-1 text-sm font-medium">{selectedHamlet?.name || 'Belum dipilih'}</dd></div>
              <div><dt className="text-xs text-muted-foreground">Alamat</dt><dd className="mt-1 break-words text-sm font-medium">{form.address}</dd></div>
              <div className="sm:col-span-2"><dt className="text-xs text-muted-foreground">Deskripsi kebutuhan</dt><dd className="mt-1 break-words text-sm font-medium">{form.description}</dd></div>
              <div className="sm:col-span-2">
                <dt className="text-xs text-muted-foreground">Dokumen</dt>
                <dd className="mt-1 text-sm font-medium">
                  {Object.values(documents).flat().length
                    ? Object.values(documents).flat().map((item) => item.file.name).join(', ')
                    : 'Tidak ada berkas dipilih'}
                </dd>
              </div>
            </dl>
            <label className="flex min-h-12 items-start gap-3 rounded-lg border border-border p-3 text-sm">
              <input type="checkbox" className="mt-1 h-4 w-4 accent-emerald-700" checked={consent} onChange={(event) => setConsent(event.target.checked)} />
              <span>Data digunakan untuk memproses pengajuan, dilihat Kasun dan Pemerintah Desa, lalu diteruskan ke dinas terkait.</span>
            </label>
            <p className="text-xs text-muted-foreground">Persetujuan ini menjadi syarat pengiriman pada halaman ini.</p>
            {submitting && (
              <div>
                <label htmlFor="upload-progress" className="mb-1 block text-sm font-medium">Progres unggah: {uploadProgress}%</label>
                <progress id="upload-progress" className="h-3 w-full accent-emerald-700" max="100" value={uploadProgress}>{uploadProgress}%</progress>
              </div>
            )}
          </div>
        )}

        <div className="mt-6 flex flex-col-reverse justify-between gap-2 border-t border-border pt-4 sm:flex-row">
          <Button type="button" variant="outline" size="lg" onClick={goBack} disabled={step === 1 || submitting}>
            <ChevronLeft size={16} className="mr-1" aria-hidden="true" /> Kembali
          </Button>
          {step < STEPS.length ? (
            <Button type="button" size="lg" onClick={goNext} disabled={configLoading}>
              Lanjut <ChevronRight size={16} className="ml-1" aria-hidden="true" />
            </Button>
          ) : (
            <Button type="submit" size="lg" disabled={submitting || !consent}>
              {submitting ? `Mengirim ${uploadProgress}%...` : 'Kirim pengajuan'}
            </Button>
          )}
        </div>
      </form>
    </section>
  );
}
