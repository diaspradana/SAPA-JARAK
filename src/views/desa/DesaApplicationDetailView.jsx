import React, { useCallback, useEffect, useRef, useState } from 'react';
import {
  ArrowLeft,
  CheckCircle2,
  Download,
  ExternalLink,
  FileText,
  MapPin,
  RefreshCw,
  RotateCcw,
  Send,
  XCircle
} from 'lucide-react';
import { apiClient } from '../../api/apiClient';
import { ASSISTANCE_TYPES, DINAS_STATUSES } from '../../data/applicationConstants';
import { showConfirm } from '../../utils/sweetalert';
import { Button } from '../../components/ui/button';
import StatusBadge from '../../components/common/StatusBadge';
import DesaForwardDialog from './DesaForwardDialog';

function formatDate(value) {
  if (!value) return 'Tanggal tidak tersedia';
  const date = new Date(value);
  return Number.isNaN(date.getTime())
    ? 'Tanggal tidak tersedia'
    : date.toLocaleString('id-ID', { dateStyle: 'medium', timeStyle: 'short' });
}

function formatFileSize(value) {
  const bytes = Number(value);
  if (!Number.isFinite(bytes) || bytes < 0) return 'Ukuran tidak tersedia';
  if (bytes < 1024) return `${bytes} B`;
  if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(1)} KB`;
  return `${(bytes / (1024 * 1024)).toFixed(1)} MB`;
}

function formatAnswerValue(answer) {
  if (answer.input_type === 'boolean') {
    if (answer.value === true || answer.value === '1' || answer.value === 1 || answer.value === 'true') {
      return 'Ya';
    }
    if (answer.value === false || answer.value === '0' || answer.value === 0 || answer.value === 'false') {
      return 'Tidak';
    }
  }
  if (answer.value === null || answer.value === undefined || answer.value === '') {
    return '-';
  }
  return String(answer.value);
}

function mapLink(latitude, longitude) {
  return `https://www.openstreetmap.org/?mlat=${encodeURIComponent(latitude)}&mlon=${encodeURIComponent(longitude)}#map=17/${encodeURIComponent(latitude)}/${encodeURIComponent(longitude)}`;
}

function LocationCard({ title, latitude, longitude }) {
  if (latitude === null || latitude === undefined || longitude === null || longitude === undefined) {
    return null;
  }

  return (
    <div className="rounded-lg border border-border p-3">
      <h3 className="text-sm font-semibold text-foreground">{title}</h3>
      <p className="mt-1 break-all font-mono text-xs text-muted-foreground">{latitude}, {longitude}</p>
      <a
        href={mapLink(latitude, longitude)}
        target="_blank"
        rel="noreferrer"
        className="mt-2 inline-flex min-h-10 items-center gap-2 rounded-md text-sm font-medium text-primary underline underline-offset-2 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
      >
        <MapPin size={16} aria-hidden="true" />
        Buka di OpenStreetMap
        <ExternalLink size={14} aria-hidden="true" />
      </a>
    </div>
  );
}

export default function DesaApplicationDetailView({ applicationId, onBack, onNotify }) {
  const [application, setApplication] = useState(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');

  const [previewImage, setPreviewImage] = useState(null);
  const [documentLoading, setDocumentLoading] = useState(null);
  const [documentErrors, setDocumentErrors] = useState({});
  const [pdfFallbackUrl, setPdfFallbackUrl] = useState('');

  const [verifyNote, setVerifyNote] = useState('');
  const [verifyBusy, setVerifyBusy] = useState(false);
  const [verifyError, setVerifyError] = useState('');

  const [forwardDialogOpen, setForwardDialogOpen] = useState(false);
  const [packageLoadingId, setPackageLoadingId] = useState(null);
  const [resendingId, setResendingId] = useState(null);

  const [selectedForwardingId, setSelectedForwardingId] = useState('');
  const [dinasStatus, setDinasStatus] = useState('RECEIVED');
  const [dinasNote, setDinasNote] = useState('');
  const [dinasBusy, setDinasBusy] = useState(false);
  const [dinasError, setDinasError] = useState('');

  const objectUrls = useRef(new Set());
  const requestSeq = useRef(0);

  const loadDetail = useCallback(() => {
    const currentSeq = ++requestSeq.current;
    setLoading(true);
    setError('');

    apiClient.get(`/desa/applications/${applicationId}`)
      .then((payload) => {
        if (requestSeq.current !== currentSeq) return;
        const data = payload.data || null;
        setApplication(data);
        if (Array.isArray(data?.forwardings) && data.forwardings.length > 0) {
          setSelectedForwardingId((prev) =>
            prev && data.forwardings.some((item) => String(item.id) === String(prev))
              ? prev
              : String(data.forwardings[0].id)
          );
          setDinasStatus(data.forwardings[0].dinas_status || 'RECEIVED');
        }
      })
      .catch((requestError) => {
        if (requestSeq.current !== currentSeq) return;
        setError(requestError.message || 'Detail pengajuan tidak dapat dimuat.');
      })
      .finally(() => {
        if (requestSeq.current === currentSeq) setLoading(false);
      });
  }, [applicationId]);

  useEffect(() => {
    loadDetail();
  }, [loadDetail]);

  useEffect(() => () => {
    objectUrls.current.forEach((url) => URL.revokeObjectURL(url));
    objectUrls.current.clear();
  }, []);

  const closeImagePreview = () => {
    if (previewImage?.url) {
      URL.revokeObjectURL(previewImage.url);
      objectUrls.current.delete(previewImage.url);
    }
    setPreviewImage(null);
  };

  const previewDocument = async (document) => {
    setPdfFallbackUrl('');
    const popup = document.mime_type === 'application/pdf'
      ? window.open('about:blank', '_blank')
      : null;
    if (popup) {
      popup.opener = null;
      popup.document.title = 'Memuat dokumen';
      popup.document.body.textContent = 'Memuat dokumen...';
    }

    setDocumentLoading(document.id);
    setDocumentErrors((current) => ({ ...current, [document.id]: '' }));

    try {
      const result = await apiClient.getBlob(`/desa/documents/${document.id}`);
      const blob = result.blob.type && result.blob.type !== 'application/octet-stream'
        ? result.blob
        : result.blob.slice(0, result.blob.size, document.mime_type);
      const url = URL.createObjectURL(blob);
      objectUrls.current.add(url);

      if (document.mime_type === 'application/pdf') {
        if (popup && !popup.closed) {
          popup.location.href = url;
        } else {
          setPdfFallbackUrl(url);
          setDocumentErrors((current) => ({
            ...current,
            [document.id]: 'Tab baru diblokir browser. Buka dokumen melalui tautan di bawah.'
          }));
        }
      } else if (document.mime_type === 'image/jpeg' || document.mime_type === 'image/png') {
        if (popup && !popup.closed) popup.close();
        if (previewImage?.url) {
          URL.revokeObjectURL(previewImage.url);
          objectUrls.current.delete(previewImage.url);
        }
        setPreviewImage({
          url,
          label: `${document.document_type} (${formatDate(document.uploaded_at)})`
        });
      } else {
        if (popup && !popup.closed) popup.close();
        URL.revokeObjectURL(url);
        objectUrls.current.delete(url);
        setDocumentErrors((current) => ({
          ...current,
          [document.id]: 'Pratinjau hanya tersedia untuk gambar JPG/PNG dan PDF.'
        }));
      }
    } catch (requestError) {
      if (popup && !popup.closed) popup.close();
      setDocumentErrors((current) => ({
        ...current,
        [document.id]: requestError.message || 'Dokumen tidak dapat dibuka.'
      }));
    } finally {
      setDocumentLoading(null);
    }
  };

  const downloadForwardingPdf = async (forwardingId) => {
    if (!application?.id) return;
    setPackageLoadingId(forwardingId);
    setPdfFallbackUrl('');
    const popup = window.open('about:blank', '_blank');
    if (popup) {
      popup.opener = null;
      popup.document.title = 'Memuat paket PDF';
      popup.document.body.textContent = 'Memuat paket PDF...';
    }

    try {
      const result = await apiClient.getBlob(
        `/desa/applications/${application.id}/package.pdf?forwarding_id=${forwardingId}`
      );
      const blob = result.blob.type === 'application/pdf'
        ? result.blob
        : result.blob.slice(0, result.blob.size, 'application/pdf');
      const url = URL.createObjectURL(blob);
      objectUrls.current.add(url);
      if (popup && !popup.closed) {
        popup.location.href = url;
      } else {
        setPdfFallbackUrl(url);
      }
    } catch (requestError) {
      if (popup && !popup.closed) popup.close();
      onNotify?.(requestError.message || 'Paket PDF tidak dapat diunduh.', 'error');
    } finally {
      setPackageLoadingId(null);
    }
  };

  const handleResendForwardingEmail = async (forwardingId) => {
    if (!application?.id || resendingId) return;
    setResendingId(forwardingId);
    try {
      const response = await apiClient.post(
        `/desa/applications/${application.id}/forwardings/${forwardingId}/resend-email`,
        {}
      );
      onNotify?.(response.message || 'Permintaan kirim ulang email diproses.', response.data?.email_status === 'FAILED' ? 'warning' : 'success');
      loadDetail();
    } catch (requestError) {
      onNotify?.(requestError.message || 'Email gagal dikirim ulang.', 'error');
    } finally {
      setResendingId(null);
    }
  };

  const handleVerify = async (decision) => {
    if (!application || verifyBusy) return;
    const latestSurvey = Array.isArray(application.surveys) ? application.surveys[0] : null;
    const requiresNoteForApprove = decision === 'approve' && latestSurvey?.recommendation === 'TIDAK_LAYAK';

    if ((decision === 'return' || decision === 'reject' || requiresNoteForApprove) && !verifyNote.trim()) {
      setVerifyError(
        requiresNoteForApprove
          ? 'Catatan alasan wajib diisi jika menyetujui pengajuan dengan rekomendasi Kasun Tidak Layak.'
          : 'Catatan wajib diisi untuk mengembalikan atau menolak pengajuan.'
      );
      return;
    }

    const config = {
      approve: {
        title: 'Setujui pengajuan ini?',
        text: 'Status pengajuan akan berubah menjadi Terverifikasi dan siap diteruskan ke dinas.',
        confirmButtonText: 'Ya, Setujui',
        confirmColorClass: 'bg-emerald-700 hover:bg-emerald-800'
      },
      return: {
        title: 'Kembalikan ke Kasun?',
        text: 'Status pengajuan akan berubah menjadi Perlu Dilengkapi.',
        confirmButtonText: 'Ya, Kembalikan',
        confirmColorClass: 'bg-amber-600 hover:bg-amber-700'
      },
      reject: {
        title: 'Tolak pengajuan ini?',
        text: 'Pengajuan yang ditolak tidak dapat diteruskan ke dinas.',
        confirmButtonText: 'Ya, Tolak',
        confirmColorClass: 'bg-rose-700 hover:bg-rose-800'
      }
    }[decision];

    const result = await showConfirm({
      title: config.title,
      text: config.text,
      icon: decision === 'reject' ? 'warning' : 'question',
      confirmButtonText: config.confirmButtonText,
      confirmColorClass: config.confirmColorClass
    });

    if (!result.isConfirmed) return;

    setVerifyBusy(true);
    setVerifyError('');
    try {
      const response = await apiClient.post(`/desa/applications/${application.id}/verify`, {
        decision,
        note: verifyNote.trim() || null
      });
      setVerifyNote('');
      onNotify?.(response.message || 'Verifikasi pengajuan berhasil disimpan.', 'success');
      loadDetail();
    } catch (requestError) {
      const noteErr = requestError.fieldErrors?.note?.[0] || requestError.fieldErrors?.status?.[0];
      setVerifyError(noteErr || requestError.message || 'Verifikasi gagal disimpan.');
    } finally {
      setVerifyBusy(false);
    }
  };

  const handleUpdateDinasStatus = async (event) => {
    event.preventDefault();
    if (!application || !selectedForwardingId || dinasBusy) return;

    setDinasBusy(true);
    setDinasError('');
    try {
      const response = await apiClient.post(`/desa/applications/${application.id}/dinas-status`, {
        forwarding_id: Number(selectedForwardingId),
        dinas_status: dinasStatus,
        note: dinasNote.trim() || null
      });
      setDinasNote('');
      onNotify?.(response.message || 'Status tanggapan dinas berhasil dicatat.', 'success');
      loadDetail();
    } catch (requestError) {
      const errMsg = requestError.fieldErrors?.dinas_status?.[0]
        || requestError.fieldErrors?.forwarding_id?.[0]
        || requestError.fieldErrors?.note?.[0]
        || requestError.message;
      setDinasError(errMsg || 'Status dinas gagal disimpan.');
    } finally {
      setDinasBusy(false);
    }
  };

  if (loading) {
    return <p className="p-6 text-sm text-muted-foreground" role="status">Memuat detail pengajuan...</p>;
  }

  if (error || !application) {
    return (
      <section className="space-y-4 p-4 sm:p-6">
        <Button type="button" variant="outline" size="lg" onClick={onBack}>
          <ArrowLeft size={16} className="mr-2" aria-hidden="true" /> Kembali ke antrean
        </Button>
        <p role="alert" className="rounded-lg border border-destructive/50 p-3 text-sm text-destructive">
          {error || 'Detail pengajuan tidak tersedia.'}
        </p>
      </section>
    );
  }

  const applicationLocation = application.application_location || {};
  const documents = Array.isArray(application.documents) ? application.documents : [];
  const surveys = Array.isArray(application.surveys) ? application.surveys : [];
  const statusHistory = Array.isArray(application.status_history) ? application.status_history : [];
  const forwardings = Array.isArray(application.forwardings) ? application.forwardings : [];
  const canVerify = application.status === 'SURVEYED' || application.status === 'NEEDS_COMPLETION';
  const canForward = application.status === 'VERIFIED' || application.status === 'FORWARDED';

  return (
    <section className="space-y-6 p-4 sm:p-6">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <Button type="button" variant="outline" size="lg" onClick={onBack}>
          <ArrowLeft size={16} className="mr-2" aria-hidden="true" /> Kembali ke antrean
        </Button>
        <div className="flex flex-wrap items-center gap-2">
          <StatusBadge status={application.status} label={application.status_label} />
          {canForward && (
            <Button type="button" size="lg" onClick={() => setForwardDialogOpen(true)}>
              <Send size={15} className="mr-2" />
              {application.status === 'FORWARDED' ? 'Teruskan ke Dinas Lain' : 'Teruskan ke Dinas'}
            </Button>
          )}
        </div>
      </div>

      <header className="space-y-2 border-b border-border pb-4">
        <p className="text-xs font-semibold uppercase tracking-wide text-muted-foreground">Nomor tiket</p>
        <h1 className="break-all text-2xl font-bold text-foreground">{application.ticket_number}</h1>
        <p className="text-sm text-muted-foreground">
          {ASSISTANCE_TYPES[application.assistance_type]?.label || application.assistance_type_label}
          {' · '}Diajukan {formatDate(application.submitted_at)}
        </p>
        {application.status_note && (
          <div className="rounded-lg bg-amber-50 p-3 text-sm text-amber-950 dark:bg-amber-950/30 dark:text-amber-100">
            <p className="font-semibold">Catatan pengajuan:</p>
            <p className="mt-1 whitespace-pre-wrap">{application.status_note}</p>
          </div>
        )}
      </header>

      <div className="grid gap-4 md:grid-cols-2">
        <section className="rounded-lg border border-border p-4">
          <h2 className="mb-3 font-bold text-foreground">Data pemohon</h2>
          <dl className="space-y-2 text-sm">
            <div><dt className="text-xs text-muted-foreground">Nama</dt><dd className="break-words">{application.reporter?.name || 'Tidak tersedia'}</dd></div>
            <div><dt className="text-xs text-muted-foreground">Nomor WhatsApp</dt><dd>{application.reporter?.phone || 'Tidak tersedia'}</dd></div>
            <div><dt className="text-xs text-muted-foreground">Hubungan</dt><dd>{application.reporter?.relationship || 'Tidak tersedia'}</dd></div>
          </dl>
        </section>

        <section className="rounded-lg border border-border p-4">
          <h2 className="mb-3 font-bold text-foreground">Penerima manfaat</h2>
          <dl className="space-y-2 text-sm">
            <div><dt className="text-xs text-muted-foreground">Nama</dt><dd className="break-words">{application.beneficiary?.name || 'Tidak tersedia'}</dd></div>
            <div><dt className="text-xs text-muted-foreground">NIK</dt><dd className="font-mono">{application.beneficiary?.nik || 'Belum diisi'}</dd></div>
            <div><dt className="text-xs text-muted-foreground">Nomor KK</dt><dd className="font-mono">{application.beneficiary?.kk_number || 'Belum diisi'}</dd></div>
            <div><dt className="text-xs text-muted-foreground">Nomor WhatsApp</dt><dd>{application.beneficiary?.phone || 'Belum diisi'}</dd></div>
            <div><dt className="text-xs text-muted-foreground">Dusun</dt><dd>{application.hamlet?.name || 'Tidak tersedia'}</dd></div>
            <div><dt className="text-xs text-muted-foreground">RT/RW</dt><dd>{[application.beneficiary?.rt, application.beneficiary?.rw].filter(Boolean).join('/') || 'Tidak tersedia'}</dd></div>
            <div><dt className="text-xs text-muted-foreground">Alamat</dt><dd className="break-words">{application.beneficiary?.address || 'Tidak tersedia'}</dd></div>
          </dl>
        </section>
      </div>

      <section className="rounded-lg border border-border p-4 space-y-2">
        <h2 className="font-bold text-foreground">Deskripsi kebutuhan</h2>
        <p className="whitespace-pre-wrap break-words text-sm text-foreground">{application.description || 'Tidak ada deskripsi.'}</p>
        {application.needs_description && (
          <p className="whitespace-pre-wrap break-words text-sm text-muted-foreground">{application.needs_description}</p>
        )}
      </section>

      <section className="space-y-3">
        <h2 className="font-bold text-foreground">Lokasi</h2>
        <div className="grid gap-3 md:grid-cols-2">
          <LocationCard
            title="Lokasi pengajuan"
            latitude={applicationLocation.latitude}
            longitude={applicationLocation.longitude}
          />
          {surveys.map((survey) => (
            <LocationCard
              key={`survey-location-${survey.id}`}
              title={`Lokasi survei — ${formatDate(survey.surveyed_at)}`}
              latitude={survey.latitude}
              longitude={survey.longitude}
            />
          ))}
          {applicationLocation.latitude == null && applicationLocation.longitude == null && !surveys.some((survey) => survey.latitude != null && survey.longitude != null) && (
            <p className="text-sm text-muted-foreground">Koordinat belum tersedia.</p>
          )}
        </div>
      </section>

      <section className="space-y-3">
        <h2 className="font-bold text-foreground">Galeri dokumen</h2>
        {documents.length === 0 ? (
          <p className="text-sm text-muted-foreground">Belum ada dokumen.</p>
        ) : (
          <ul className="space-y-2">
            {documents.map((document) => (
              <li key={document.id} className="flex flex-col gap-2 rounded-lg border border-border p-3 sm:flex-row sm:items-center">
                <FileText size={20} className="shrink-0 text-muted-foreground" aria-hidden="true" />
                <div className="min-w-0 flex-1">
                  <p className="break-all text-sm font-semibold text-foreground">{document.document_type}</p>
                  <p className="text-xs text-muted-foreground">
                    {formatFileSize(document.file_size)} · {formatDate(document.uploaded_at)}
                  </p>
                </div>
                <Button type="button" variant="outline" size="lg" onClick={() => previewDocument(document)} disabled={documentLoading === document.id}>
                  {documentLoading === document.id ? 'Memuat...' : 'Pratinjau'}
                </Button>
                {documentErrors[document.id] && (
                  <p className="text-sm text-destructive" role="alert">{documentErrors[document.id]}</p>
                )}
              </li>
            ))}
          </ul>
        )}
        {pdfFallbackUrl && (
          <a
            href={pdfFallbackUrl}
            target="_blank"
            rel="noreferrer"
            className="inline-flex min-h-10 items-center text-sm font-semibold text-primary underline"
          >
            Buka PDF di tab baru
          </a>
        )}
      </section>

      <section className="space-y-3">
        <h2 className="font-bold text-foreground">Hasil survei Kasun</h2>
        {surveys.length === 0 ? (
          <p className="text-sm text-muted-foreground">Belum ada hasil survei.</p>
        ) : (
          <ol className="space-y-3">
            {surveys.map((survey) => (
              <li key={survey.id} className="rounded-lg border border-border p-4 space-y-3">
                <div className="flex flex-wrap items-center justify-between gap-2">
                  <p className="font-semibold text-foreground">{survey.recommendation_label || survey.recommendation}</p>
                  <time className="text-xs text-muted-foreground">{formatDate(survey.surveyed_at)}</time>
                </div>
                {survey.verifier_name && <p className="text-xs text-muted-foreground">Kasun: {survey.verifier_name}</p>}
                {Array.isArray(survey.answers) && survey.answers.length > 0 && (
                  <dl className="grid gap-2 rounded-md bg-muted/40 p-3 text-xs sm:grid-cols-2">
                    {survey.answers.map((answer) => (
                      <div key={answer.criterion_id}>
                        <dt className="text-muted-foreground">{answer.label}</dt>
                        <dd className="font-semibold text-foreground">{formatAnswerValue(answer)}</dd>
                      </div>
                    ))}
                  </dl>
                )}
                <p className="whitespace-pre-wrap break-words text-sm text-foreground">{survey.notes || 'Tidak ada catatan survei.'}</p>
                {Array.isArray(survey.photos) && survey.photos.length > 0 && (
                  <div className="flex flex-wrap gap-2">
                    {survey.photos.map((photo, index) => (
                      <Button
                        key={photo.id}
                        type="button"
                        variant="outline"
                        size="sm"
                        onClick={() => previewDocument(photo)}
                        disabled={documentLoading === photo.id}
                      >
                        {documentLoading === photo.id ? 'Memuat...' : `Lihat Foto Survei #${index + 1}`}
                      </Button>
                    ))}
                  </div>
                )}
              </li>
            ))}
          </ol>
        )}
      </section>

      {canVerify && (
        <section className="space-y-4 rounded-xl border-2 border-emerald-700/30 bg-emerald-50/40 p-4 dark:bg-emerald-950/10">
          <div>
            <h2 className="font-bold text-foreground">Panel Verifikasi Desa</h2>
            <p className="mt-1 text-xs text-muted-foreground">
              Catatan wajib diisi jika mengembalikan atau menolak pengajuan, atau jika menyetujui rekomendasi Tidak Layak.
            </p>
          </div>
          {verifyError && (
            <p className="rounded-lg border border-destructive/50 bg-destructive/10 p-3 text-sm text-destructive" role="alert">
              {verifyError}
            </p>
          )}
          <div>
            <label htmlFor="desa-verify-note" className="mb-1 block text-sm font-medium text-foreground">
              Catatan verifikasi
            </label>
            <textarea
              id="desa-verify-note"
              rows={3}
              maxLength={5000}
              value={verifyNote}
              onChange={(event) => {
                setVerifyNote(event.target.value);
                setVerifyError('');
              }}
              placeholder="Tulis catatan verifikasi atau alasan pengembalian/penolakan..."
              className="w-full rounded-md border border-input bg-background px-3 py-2 text-sm text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
            />
          </div>
          <div className="flex flex-wrap gap-2">
            {application.status === 'SURVEYED' && (
              <>
                <Button type="button" size="lg" onClick={() => handleVerify('approve')} disabled={verifyBusy}>
                  <CheckCircle2 size={16} className="mr-2" /> Setujui
                </Button>
                <Button type="button" variant="outline" size="lg" onClick={() => handleVerify('return')} disabled={verifyBusy}>
                  <RotateCcw size={16} className="mr-2" /> Kembalikan
                </Button>
              </>
            )}
            <Button type="button" variant="destructive" size="lg" onClick={() => handleVerify('reject')} disabled={verifyBusy}>
              <XCircle size={16} className="mr-2" /> Tolak
            </Button>
          </div>
        </section>
      )}

      <section className="space-y-4 rounded-lg border border-border p-4">
        <div className="flex flex-wrap items-center justify-between gap-2">
          <h2 className="font-bold text-foreground">Riwayat penerusan ke dinas</h2>
          {canForward && (
            <Button type="button" variant="outline" size="sm" onClick={() => setForwardDialogOpen(true)}>
              <Send size={14} className="mr-2" />
              {application.status === 'FORWARDED' ? 'Teruskan ke Dinas Lain' : 'Teruskan ke Dinas'}
            </Button>
          )}
        </div>

        {forwardings.length === 0 ? (
          <p className="text-sm text-muted-foreground">Belum pernah diteruskan ke dinas.</p>
        ) : (
          <ul className="space-y-3">
            {forwardings.map((item) => (
              <li key={item.id} className="rounded-lg border border-border p-3 space-y-2">
                <div className="flex flex-wrap items-start justify-between gap-2">
                  <div>
                    <p className="font-semibold text-foreground">{item.forwarded_to_name}</p>
                    <p className="text-xs text-muted-foreground">
                      No. Surat: <span className="font-mono">{item.letter_number || '-'}</span> · Kanal: {item.sent_via || '-'} · {formatDate(item.sent_at)}
                    </p>
                    {item.sender_name && (
                      <p className="text-xs text-muted-foreground">Petugas: {item.sender_name}</p>
                    )}
                  </div>
                  <span className="rounded-md bg-muted px-2.5 py-1 text-xs font-semibold text-foreground">
                    {DINAS_STATUSES[item.dinas_status] || item.dinas_status || 'Belum ada tanggapan'}
                  </span>
                </div>

                {item.email_status && (
                  <p className="text-xs text-muted-foreground">
                    Status email: <span className="font-semibold">{item.email_status}</span>
                  </p>
                )}

                {item.dinas_status_note && (
                  <p className="whitespace-pre-wrap rounded-md bg-muted/40 p-2 text-xs text-foreground">
                    {item.dinas_status_note}
                  </p>
                )}

                <div className="flex flex-wrap gap-2">
                  <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    onClick={() => downloadForwardingPdf(item.id)}
                    disabled={packageLoadingId === item.id}
                  >
                    <Download size={14} className="mr-1.5" />
                    {packageLoadingId === item.id ? 'Menyiapkan PDF...' : 'Unduh PDF'}
                  </Button>
                  {item.sent_via === 'EMAIL' && (item.email_status === 'FAILED' || item.email_status === 'PENDING') && (
                    <Button
                      type="button"
                      variant="secondary"
                      size="sm"
                      onClick={() => handleResendForwardingEmail(item.id)}
                      disabled={resendingId === item.id}
                    >
                      <RefreshCw size={14} className="mr-1.5" />
                      {resendingId === item.id ? 'Mengirim ulang...' : 'Kirim Ulang Email'}
                    </Button>
                  )}
                </div>
              </li>
            ))}
          </ul>
        )}

        {forwardings.length > 0 && (
          <form onSubmit={handleUpdateDinasStatus} className="space-y-3 border-t border-border pt-4">
            <h3 className="text-sm font-bold text-foreground">Catat perkembangan dinas</h3>
            {dinasError && (
              <p className="rounded-lg border border-destructive/50 bg-destructive/10 p-2 text-xs text-destructive" role="alert">
                {dinasError}
              </p>
            )}
            <div className="grid gap-3 sm:grid-cols-2">
              <div>
                <label htmlFor="dinas-forwarding-id" className="mb-1 block text-xs font-medium">Penerusan tujuan</label>
                <select
                  id="dinas-forwarding-id"
                  value={selectedForwardingId}
                  onChange={(event) => {
                    const id = event.target.value;
                    setSelectedForwardingId(id);
                    const matched = forwardings.find((item) => String(item.id) === id);
                    if (matched?.dinas_status) setDinasStatus(matched.dinas_status);
                  }}
                  className="min-h-10 w-full rounded-md border border-input bg-background px-3 text-sm text-foreground"
                >
                  {forwardings.map((item) => (
                    <option key={item.id} value={item.id}>
                      {item.forwarded_to_name} ({item.letter_number || '-'})
                    </option>
                  ))}
                </select>
              </div>
              <div>
                <label htmlFor="dinas-status-select" className="mb-1 block text-xs font-medium">Status tanggapan dinas</label>
                <select
                  id="dinas-status-select"
                  value={dinasStatus}
                  onChange={(event) => setDinasStatus(event.target.value)}
                  className="min-h-10 w-full rounded-md border border-input bg-background px-3 text-sm text-foreground"
                >
                  {Object.entries(DINAS_STATUSES).map(([value, label]) => (
                    <option key={value} value={value}>{label}</option>
                  ))}
                </select>
              </div>
            </div>
            <div>
              <label htmlFor="dinas-status-note" className="mb-1 block text-xs font-medium">Catatan perkembangan (opsional)</label>
              <textarea
                id="dinas-status-note"
                rows={2}
                maxLength={500}
                value={dinasNote}
                onChange={(event) => setDinasNote(event.target.value)}
                placeholder="Catat hasil koordinasi atau tindak lanjut dari dinas..."
                className="w-full rounded-md border border-input bg-background px-3 py-2 text-sm text-foreground"
              />
            </div>
            <Button type="submit" size="sm" disabled={dinasBusy}>
              {dinasBusy ? 'Menyimpan...' : 'Simpan Perkembangan Dinas'}
            </Button>
          </form>
        )}
      </section>

      {statusHistory.length > 0 && (
        <section className="space-y-2">
          <h2 className="font-bold text-foreground">Riwayat status</h2>
          <ol className="space-y-2 text-xs">
            {statusHistory.map((item, index) => (
              <li key={`${item.status}-${index}`} className="flex flex-wrap items-center justify-between gap-2 rounded-md border border-border px-3 py-2">
                <span className="font-semibold text-foreground">{item.label || item.status}</span>
                <span className="text-muted-foreground">{item.actor || 'Sistem'} · {formatDate(item.date)}</span>
              </li>
            ))}
          </ol>
        </section>
      )}

      <DesaForwardDialog
        open={forwardDialogOpen}
        onOpenChange={setForwardDialogOpen}
        application={application}
        onForwarded={() => {
          loadDetail();
        }}
      />

      {previewImage && (
        <div
          className="fixed inset-0 z-50 flex items-center justify-center bg-black/80 p-4"
          role="dialog"
          aria-modal="true"
          aria-label={`Pratinjau ${previewImage.label}`}
          onClick={closeImagePreview}
        >
          <div className="max-h-full max-w-full space-y-3" onClick={(event) => event.stopPropagation()}>
            <div className="flex items-center justify-between gap-4 text-white">
              <p className="break-all text-sm font-semibold">{previewImage.label}</p>
              <Button type="button" variant="outline" size="lg" onClick={closeImagePreview}>Tutup</Button>
            </div>
            <img src={previewImage.url} alt={`Pratinjau ${previewImage.label}`} className="max-h-[80vh] max-w-full rounded-lg object-contain" />
          </div>
        </div>
      )}
    </section>
  );
}
