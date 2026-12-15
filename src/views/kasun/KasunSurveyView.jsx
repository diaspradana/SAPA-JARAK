import React, { useEffect, useRef, useState } from 'react';
import { ArrowLeft, MapPin, X } from 'lucide-react';
import { apiClient } from '../../api/apiClient';
import compressImage from '../../lib/compressImage';
import { Button } from '../../components/ui/button';
import { Input } from '../../components/ui/input';

const RECOMMENDATIONS = [
  {
    value: 'LAYAK_DITERUSKAN',
    label: 'Layak diteruskan',
    description: 'Hasil survei lengkap dan dapat diteruskan untuk pemeriksaan berikutnya.'
  },
  {
    value: 'PERLU_DILENGKAPI',
    label: 'Perlu dilengkapi',
    description: 'Masih ada data atau dokumen penerima yang perlu dilengkapi.'
  },
  {
    value: 'TIDAK_LAYAK',
    label: 'Tidak layak',
    description: 'Hasil survei menunjukkan pengajuan tidak dapat diteruskan.'
  }
];
const MAX_FILE_BYTES = 10 * 1024 * 1024;
const MAX_PHOTOS = 5;

function isAllowedPhoto(file) {
  const extension = file.name.split('.').pop().toLowerCase();
  return ['image/jpeg', 'image/png'].includes(file.type) || ['jpg', 'jpeg', 'png'].includes(extension);
}

function retrySeconds(value) {
  if (!value) return 0;
  const seconds = Number(value);
  if (Number.isFinite(seconds)) return Math.max(0, Math.ceil(seconds));
  const parsed = Math.ceil((Date.parse(value) - Date.now()) / 1000);
  return Number.isFinite(parsed) ? Math.max(0, parsed) : 0;
}

export default function KasunSurveyView({ applicationId, assistanceType, onBack, onComplete }) {
  const formRef = useRef(null);
  const photosRef = useRef([]);
  const submitLock = useRef(false);
  const [criteria, setCriteria] = useState([]);
  const [criteriaLoading, setCriteriaLoading] = useState(true);
  const [criteriaError, setCriteriaError] = useState('');
  const [criteriaReloadKey, setCriteriaReloadKey] = useState(0);
  const [answers, setAnswers] = useState({});
  const [notes, setNotes] = useState('');
  const [recommendation, setRecommendation] = useState('');
  const [statusNote, setStatusNote] = useState('');
  const [latitude, setLatitude] = useState('');
  const [longitude, setLongitude] = useState('');
  const [gpsAccuracy, setGpsAccuracy] = useState(null);
  const [gpsStatus, setGpsStatus] = useState('');
  const [gpsBusy, setGpsBusy] = useState(false);
  const [photos, setPhotos] = useState([]);
  const [photoError, setPhotoError] = useState('');
  const [fieldErrors, setFieldErrors] = useState({});
  const [errorMessage, setErrorMessage] = useState('');
  const [cooldown, setCooldown] = useState(0);
  const [submitting, setSubmitting] = useState(false);
  const [uploadProgress, setUploadProgress] = useState(0);
  const errorSummary = useRef(null);

  useEffect(() => {
    photosRef.current = photos;
  }, [photos]);

  useEffect(() => () => {
    photosRef.current.forEach((photo) => URL.revokeObjectURL(photo.preview));
  }, []);

  useEffect(() => {
    if (cooldown <= 0) return undefined;
    const timer = window.setInterval(() => setCooldown((value) => Math.max(0, value - 1)), 1000);
    return () => window.clearInterval(timer);
  }, [cooldown]);

  useEffect(() => {
    let active = true;
    setCriteriaLoading(true);
    setCriteriaError('');
    setCriteria([]);
    setAnswers({});

    apiClient.get(`/kasun/survey-criteria?type=${encodeURIComponent(assistanceType)}`)
      .then((payload) => {
        if (active) setCriteria(Array.isArray(payload.data) ? payload.data : []);
      })
      .catch((requestError) => {
        if (active) setCriteriaError(requestError.message || 'Kriteria survei tidak dapat dimuat.');
      })
      .finally(() => {
        if (active) setCriteriaLoading(false);
      });

    return () => { active = false; };
  }, [assistanceType, criteriaReloadKey]);

  const focusFirstError = () => {
    window.setTimeout(() => {
      const field = formRef.current?.querySelector('[aria-invalid="true"]');
      if (field) field.focus();
      else errorSummary.current?.focus();
    }, 0);
  };

  const locateCurrentPosition = () => {
    if (!navigator.geolocation) {
      setGpsAccuracy(null);
      setGpsStatus('Perangkat atau browser ini tidak mendukung lokasi GPS. Masukkan koordinat secara manual.');
      return;
    }

    setGpsBusy(true);
    setGpsStatus('Mengambil lokasi GPS...');
    navigator.geolocation.getCurrentPosition(
      (position) => {
        setLatitude(String(Number(position.coords.latitude.toFixed(6))));
        setLongitude(String(Number(position.coords.longitude.toFixed(6))));
        setGpsAccuracy(Math.round(position.coords.accuracy));
        setGpsStatus(position.coords.accuracy > 100
          ? 'Akurasi lokasi kurang baik. Periksa kembali koordinat sebelum mengirim.'
          : 'Lokasi GPS berhasil diambil.');
        setGpsBusy(false);
      },
      (error) => {
        const message = error.code === error.PERMISSION_DENIED
          ? 'Izin lokasi ditolak. Izinkan lokasi pada browser atau masukkan koordinat secara manual.'
          : error.code === error.POSITION_UNAVAILABLE
            ? 'Lokasi tidak tersedia. Periksa GPS atau masukkan koordinat secara manual.'
            : 'Pengambilan lokasi melewati batas waktu. Coba lagi atau masukkan koordinat secara manual.';
        setGpsAccuracy(null);
        setGpsStatus(message);
        setGpsBusy(false);
      },
      { enableHighAccuracy: true, timeout: 15000, maximumAge: 0 }
    );
  };

  const addPhotos = async (event) => {
    const selected = Array.from(event.target.files || []);
    event.target.value = '';
    setPhotoError('');
    if (!selected.length) return;

    const available = Math.max(0, MAX_PHOTOS - photos.length);
    if (available === 0) {
      setPhotoError('Maksimal lima foto survei.');
      return;
    }

    const added = [];
    for (const file of selected.slice(0, available)) {
      if (!isAllowedPhoto(file)) {
        setPhotoError('Foto harus berformat JPG atau PNG.');
        continue;
      }
      if (file.size > MAX_FILE_BYTES) {
        setPhotoError('Ukuran setiap foto maksimal 10 MB sebelum dikompresi.');
        continue;
      }
      try {
        const compressed = await compressImage(file);
        if (compressed.size > MAX_FILE_BYTES) {
          setPhotoError('Ukuran foto setelah dikompresi melebihi 10 MB.');
          continue;
        }
        added.push({
          file: compressed,
          preview: URL.createObjectURL(compressed)
        });
      } catch (requestError) {
        setPhotoError(requestError.message || 'Foto tidak dapat diproses.');
      }
    }

    if (selected.length > available) setPhotoError('Maksimal lima foto survei.');
    if (added.length) setPhotos((current) => [...current, ...added]);
  };

  const removePhoto = (index) => {
    const removed = photos[index];
    if (removed) URL.revokeObjectURL(removed.preview);
    setPhotos((current) => current.filter((_, itemIndex) => itemIndex !== index));
  };

  const validate = () => {
    const errors = {};
    if (!recommendation) errors.recommendation = ['Pilih rekomendasi survei.'];
    if (recommendation === 'PERLU_DILENGKAPI' && !statusNote.trim()) {
      errors.status_note = ['Catatan wajib diisi bila pengajuan perlu dilengkapi.'];
    }
    if (recommendation === 'LAYAK_DITERUSKAN' && photos.length === 0) {
      errors.photos = ['Unggah minimal satu foto lapangan untuk rekomendasi layak diteruskan.'];
    }
    if (latitude.trim() && (!Number.isFinite(Number(latitude)) || Number(latitude) < -11 || Number(latitude) > 6)) {
      errors.latitude = ['Latitude harus berada dalam rentang Indonesia (-11 sampai 6).'];
    }
    if (longitude.trim() && (!Number.isFinite(Number(longitude)) || Number(longitude) < 95 || Number(longitude) > 141)) {
      errors.longitude = ['Longitude harus berada dalam rentang Indonesia (95 sampai 141).'];
    }
    criteria.forEach((criterion) => {
      const answer = answers[String(criterion.id)];
      if (answer === undefined || answer === '') return;
      if (criterion.input_type === 'text' && String(answer).length > 1000) {
        errors[`answers.${criterion.id}`] = ['Jawaban teks maksimal 1000 karakter.'];
      }
      if (criterion.input_type === 'select' && !criterion.options?.includes(answer)) {
        errors[`answers.${criterion.id}`] = ['Pilih salah satu opsi yang tersedia.'];
      }
    });
    setFieldErrors(errors);
    setErrorMessage('');
    if (Object.keys(errors).length) {
      focusFirstError();
      return false;
    }
    return true;
  };

  const submitSurvey = async (event) => {
    event.preventDefault();
    if (submitLock.current || !validate()) return;

    submitLock.current = true;
    setSubmitting(true);
    setUploadProgress(0);
    setErrorMessage('');

    const body = new FormData();
    body.append('recommendation', recommendation);
    if (notes.trim()) body.append('notes', notes.trim());
    if (recommendation === 'PERLU_DILENGKAPI') body.append('status_note', statusNote.trim());
    if (latitude.trim()) body.append('latitude', latitude.trim());
    if (longitude.trim()) body.append('longitude', longitude.trim());
    Object.entries(answers).forEach(([criterionId, answer]) => {
      if (answer === undefined || answer === '') return;
      const value = typeof answer === 'boolean' ? (answer ? '1' : '0') : String(answer);
      body.append(`answers[${criterionId}]`, value);
    });
    photos.forEach(({ file }) => body.append('photos[]', file));

    try {
      const payload = await apiClient.post(`/kasun/applications/${applicationId}/survey`, body, {
        onUploadProgress: setUploadProgress
      });
      let successMessage = payload.message || 'Hasil survei berhasil disimpan.';
      try {
        const refreshed = await apiClient.get(`/kasun/applications/${applicationId}`);
        const latestSurvey = Array.isArray(refreshed.data?.surveys)
          ? refreshed.data.surveys[refreshed.data.surveys.length - 1]
          : null;
        if (latestSurvey?.notes?.includes('Peringatan: lokasi survei berjarak sekitar')) {
          successMessage += ` ${latestSurvey.notes.split('\n').find((note) => note.includes('Peringatan: lokasi survei berjarak sekitar'))}`;
        }
      } catch (refreshError) {
        const detailMessage = refreshError.status === 403 || refreshError.status === 404
          ? 'Detail tidak dapat dibuka untuk memeriksa catatan peringatan lokasi.'
          : 'Catatan peringatan lokasi belum dapat diperiksa. Buka kembali detail pengajuan.';
        successMessage += ` Hasil tersimpan. ${detailMessage}`;
      }
      onComplete(successMessage);
    } catch (requestError) {
      const errors = { ...(requestError.fieldErrors || {}) };
      Object.entries(requestError.fieldErrors || {}).forEach(([key, messages]) => {
        if (!key.startsWith('photos.')) return;
        errors.photos = [...(errors.photos || []), ...messages];
      });
      setFieldErrors(errors);
      setErrorMessage(requestError.message || 'Hasil survei tidak dapat disimpan.');
      setCooldown(retrySeconds(requestError.retryAfter));
      focusFirstError();
    } finally {
      submitLock.current = false;
      setSubmitting(false);
    }
  };

  const fieldError = (key) => {
    const values = fieldErrors[key];
    return Array.isArray(values) ? values[0] : values;
  };

  return (
    <form ref={formRef} onSubmit={submitSurvey} noValidate className="space-y-5 p-4 sm:p-6">
      <header className="flex flex-wrap items-start justify-between gap-3">
        <div>
          <p className="text-sm font-semibold text-emerald-800 dark:text-emerald-300">Survei lapangan</p>
          <h1 className="mt-1 text-xl font-bold text-foreground">Form hasil survei Kasun</h1>
          <p className="mt-1 text-sm text-muted-foreground">Isi jawaban berdasarkan kondisi yang diperiksa di lapangan.</p>
        </div>
        <Button type="button" variant="outline" size="lg" onClick={onBack} disabled={submitting}>
          <ArrowLeft size={16} className="mr-2" aria-hidden="true" /> Kembali ke detail
        </Button>
      </header>

      {errorMessage && (
        <div tabIndex={-1} ref={errorSummary} className="rounded-lg border border-destructive/50 p-3 text-sm focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring" role="alert" aria-live="assertive">
          {errorMessage}
        </div>
      )}
      {criteriaLoading && <p role="status" className="text-sm text-muted-foreground">Memuat kriteria survei...</p>}
      {criteriaError && (
        <div className="rounded-lg border border-destructive/50 p-3 text-sm" role="alert">
          <p>{criteriaError}</p>
          <Button type="button" variant="outline" size="lg" className="mt-2" onClick={() => setCriteriaReloadKey((value) => value + 1)}>Coba lagi</Button>
        </div>
      )}

      {!criteriaLoading && !criteriaError && (
        <>
          <section className="space-y-4">
            <h2 className="font-bold text-foreground">Kriteria survei</h2>
            {criteria.length === 0 && <p className="text-sm text-muted-foreground">Belum ada kriteria aktif untuk jenis bantuan ini.</p>}
            {criteria.map((criterion) => {
              const answerKey = String(criterion.id);
              const errorKey = `answers.${criterion.id}`;
              return (
                <fieldset key={criterion.id} className="rounded-lg border border-border p-3">
                  <legend className="px-1 text-sm font-semibold text-foreground">{criterion.label}</legend>
                  {criterion.input_type === 'boolean' && (
                    <div className="mt-2 grid grid-cols-2 gap-2">
                      {[true, false].map((value) => (
                        <label key={String(value)} className={`flex min-h-11 cursor-pointer items-center justify-center rounded-md border p-2 text-sm font-medium focus-within:ring-2 focus-within:ring-ring ${answers[answerKey] === value ? 'border-emerald-700 bg-emerald-50 text-emerald-950 dark:bg-emerald-950/30 dark:text-emerald-100' : 'border-border'}`}>
                          <input
                            type="radio"
                            name={`criterion-${criterion.id}`}
                            value={String(value)}
                            checked={answers[answerKey] === value}
                            onChange={() => setAnswers((current) => ({ ...current, [answerKey]: value }))}
                            className="sr-only"
                            aria-label={`${criterion.label}: ${value ? 'Ya' : 'Tidak'}`}
                            aria-invalid={Boolean(fieldError(errorKey))}
                          />
                          {value ? 'Ya' : 'Tidak'}
                        </label>
                      ))}
                    </div>
                  )}
                  {criterion.input_type === 'select' && (
                    <select
                      id={`criterion-${criterion.id}`}
                      value={answers[answerKey] ?? ''}
                      onChange={(event) => setAnswers((current) => ({ ...current, [answerKey]: event.target.value }))}
                      aria-invalid={Boolean(fieldError(errorKey))}
                      aria-describedby={`criterion-${criterion.id}-error`}
                      className="mt-2 min-h-11 w-full rounded-md border border-input bg-background px-3 text-sm text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                    >
                      <option value="">Pilih jawaban</option>
                      {(Array.isArray(criterion.options) ? criterion.options : []).map((option) => (
                        <option key={option} value={option}>{option}</option>
                      ))}
                    </select>
                  )}
                  {criterion.input_type === 'text' && (
                    <div className="mt-2">
                      <label htmlFor={`criterion-${criterion.id}`} className="sr-only">{criterion.label}</label>
                      <textarea
                        id={`criterion-${criterion.id}`}
                        rows={3}
                        maxLength={1000}
                        value={answers[answerKey] ?? ''}
                        onChange={(event) => setAnswers((current) => ({ ...current, [answerKey]: event.target.value }))}
                        aria-invalid={Boolean(fieldError(errorKey))}
                        aria-describedby={`criterion-${criterion.id}-count criterion-${criterion.id}-error`}
                        className="w-full rounded-md border border-input bg-background px-3 py-2 text-sm text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                      />
                      <p id={`criterion-${criterion.id}-count`} className="mt-1 text-right text-xs text-muted-foreground">
                        {String(answers[answerKey] || '').length}/1000 karakter
                      </p>
                    </div>
                  )}
                  {fieldError(errorKey) && (
                    <p id={`criterion-${criterion.id}-error`} className="mt-2 text-sm text-destructive" role="alert" aria-live="polite">
                      {fieldError(errorKey)}
                    </p>
                  )}
                </fieldset>
              );
            })}
          </section>

          <section className="space-y-3 rounded-lg border border-border p-4">
            <h2 className="font-bold text-foreground">Lokasi survei (opsional)</h2>
            <Button type="button" variant="outline" size="lg" onClick={locateCurrentPosition} disabled={gpsBusy}>
              <MapPin size={16} className="mr-2" aria-hidden="true" />
              {gpsBusy ? 'Mengambil lokasi...' : 'Ambil lokasi GPS saat ini'}
            </Button>
            {gpsStatus && (
              <p className="text-sm text-muted-foreground" role="status" aria-live="polite">
                {gpsStatus}{gpsAccuracy !== null ? ` Akurasi: ±${gpsAccuracy} meter.` : ''}
              </p>
            )}
            {gpsAccuracy > 100 && (
              <p className="rounded-md bg-amber-50 p-3 text-sm text-amber-950 dark:bg-amber-950/30 dark:text-amber-100">
                Akurasi GPS kurang baik. Pastikan koordinat benar atau masukkan secara manual.
              </p>
            )}
            <div className="grid gap-3 sm:grid-cols-2">
              <div>
                <label htmlFor="survey-latitude" className="mb-1 block text-sm font-medium">Latitude</label>
                <Input
                  id="survey-latitude"
                  inputMode="decimal"
                  value={latitude}
                  onChange={(event) => {
                    setLatitude(event.target.value);
                    setGpsAccuracy(null);
                    setGpsStatus('Koordinat diperbarui manual.');
                  }}
                  aria-invalid={Boolean(fieldError('latitude'))}
                />
                {fieldError('latitude') && <p className="mt-1 text-sm text-destructive" role="alert">{fieldError('latitude')}</p>}
              </div>
              <div>
                <label htmlFor="survey-longitude" className="mb-1 block text-sm font-medium">Longitude</label>
                <Input
                  id="survey-longitude"
                  inputMode="decimal"
                  value={longitude}
                  onChange={(event) => {
                    setLongitude(event.target.value);
                    setGpsAccuracy(null);
                    setGpsStatus('Koordinat diperbarui manual.');
                  }}
                  aria-invalid={Boolean(fieldError('longitude'))}
                />
                {fieldError('longitude') && <p className="mt-1 text-sm text-destructive" role="alert">{fieldError('longitude')}</p>}
              </div>
            </div>
          </section>

          <div>
            <label htmlFor="survey-notes" className="mb-1 block text-sm font-semibold text-foreground">Catatan umum</label>
            <textarea
              id="survey-notes"
              rows={4}
              maxLength={5000}
              value={notes}
              onChange={(event) => setNotes(event.target.value)}
              aria-invalid={Boolean(fieldError('notes'))}
              className="w-full rounded-md border border-input bg-background px-3 py-2 text-sm text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
            />
            <p className="mt-1 text-right text-xs text-muted-foreground">{notes.length}/5000 karakter</p>
            {fieldError('notes') && <p className="mt-1 text-sm text-destructive" role="alert">{fieldError('notes')}</p>}
          </div>

          <section className="space-y-3">
            <div>
              <h2 className="font-bold text-foreground">Foto lapangan</h2>
              <p className="mt-1 text-sm text-muted-foreground">Unggah maksimal lima foto JPG/PNG. Foto dikompresi sebelum dikirim.</p>
            </div>
            <label htmlFor="survey-photos" className="block text-sm font-medium">Pilih foto</label>
            <input
              id="survey-photos"
              type="file"
              accept=".jpg,.jpeg,.png,image/jpeg,image/png"
              multiple
              onChange={addPhotos}
              aria-invalid={Boolean(fieldError('photos') || photoError)}
              aria-describedby="survey-photos-error"
              className="min-h-11 w-full rounded-md border border-input bg-background p-2 text-sm text-foreground file:mr-3 file:min-h-8 file:rounded-md file:border-0 file:bg-muted file:px-3"
            />
            <div id="survey-photos-error" aria-live="polite">
              {(fieldError('photos') || photoError) && <p className="text-sm text-destructive" role="alert">{fieldError('photos') || photoError}</p>}
            </div>
            <ul className="grid gap-3 sm:grid-cols-2">
              {photos.map((photo, index) => (
                <li key={`${photo.file.name}-${index}`} className="flex items-center gap-3 rounded-lg border border-border p-2">
                  <img src={photo.preview} alt={`Pratinjau foto survei ${index + 1}`} className="h-16 w-16 rounded object-cover" />
                  <span className="min-w-0 flex-1 break-all text-xs text-foreground">{photo.file.name}</span>
                  <Button type="button" variant="outline" size="lg" onClick={() => removePhoto(index)} aria-label={`Hapus foto ${index + 1}`}>
                    <X size={15} aria-hidden="true" /> Hapus
                  </Button>
                </li>
              ))}
            </ul>
          </section>

          <fieldset className="space-y-3">
            <legend className="font-bold text-foreground">Rekomendasi survei</legend>
            {RECOMMENDATIONS.map((option) => (
              <label key={option.value} className={`flex min-h-16 cursor-pointer gap-3 rounded-lg border p-3 focus-within:ring-2 focus-within:ring-ring ${recommendation === option.value ? 'border-emerald-700 bg-emerald-50 dark:bg-emerald-950/30' : 'border-border'}`}>
                <input
                  type="radio"
                  name="survey-recommendation"
                  value={option.value}
                  checked={recommendation === option.value}
                  onChange={() => {
                    setRecommendation(option.value);
                    setFieldErrors((current) => ({ ...current, recommendation: undefined }));
                  }}
                  className="mt-1 h-4 w-4 accent-emerald-700"
                  aria-invalid={Boolean(fieldError('recommendation'))}
                />
                <span>
                  <span className="block text-sm font-semibold text-foreground">{option.label}</span>
                  <span className="mt-1 block text-xs text-muted-foreground">{option.description}</span>
                </span>
              </label>
            ))}
            {fieldError('recommendation') && <p className="text-sm text-destructive" role="alert">{fieldError('recommendation')}</p>}
          </fieldset>

          {recommendation === 'PERLU_DILENGKAPI' && (
            <div>
              <label htmlFor="survey-status-note" className="mb-1 block text-sm font-semibold text-foreground">Catatan untuk dilengkapi</label>
              <textarea
                id="survey-status-note"
                rows={4}
                maxLength={5000}
                value={statusNote}
                onChange={(event) => setStatusNote(event.target.value)}
                aria-invalid={Boolean(fieldError('status_note'))}
                aria-describedby="survey-status-note-count survey-status-note-error"
                className="w-full rounded-md border border-input bg-background px-3 py-2 text-sm text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
              />
              <p id="survey-status-note-count" className="mt-1 text-right text-xs text-muted-foreground">{statusNote.length}/5000 karakter</p>
              {fieldError('status_note') && <p id="survey-status-note-error" className="text-sm text-destructive" role="alert">{fieldError('status_note')}</p>}
            </div>
          )}

          {submitting && (
            <div>
              <label htmlFor="survey-upload-progress" className="mb-1 block text-sm font-medium">Progres unggah: {uploadProgress}%</label>
              <progress id="survey-upload-progress" className="h-3 w-full accent-emerald-700" max="100" value={uploadProgress}>{uploadProgress}%</progress>
            </div>
          )}

          {cooldown > 0 && <p className="text-sm text-muted-foreground" role="status">Coba lagi dalam {cooldown} detik.</p>}
          <div className="flex flex-col-reverse justify-between gap-2 border-t border-border pt-4 sm:flex-row">
            <Button type="button" variant="outline" size="lg" onClick={onBack} disabled={submitting}>Kembali ke detail</Button>
            <Button type="submit" size="lg" disabled={submitting || criteriaLoading || Boolean(criteriaError) || cooldown > 0}>
              {submitting ? `Mengirim ${uploadProgress}%...` : 'Simpan hasil survei'}
            </Button>
          </div>
        </>
      )}
    </form>
  );
}
