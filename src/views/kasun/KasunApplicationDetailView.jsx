import React, { useEffect, useRef, useState } from 'react';
import { ArrowLeft, ExternalLink, FileText, MapPin } from 'lucide-react';
import { apiClient } from '../../api/apiClient';
import { ASSISTANCE_TYPES } from '../../data/applicationConstants';
import { Button } from '../../components/ui/button';
import StatusBadge from '../../components/common/StatusBadge';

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
        className="mt-2 inline-flex min-h-11 items-center gap-2 rounded-md text-sm font-medium text-primary underline underline-offset-2 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
      >
        <MapPin size={16} aria-hidden="true" />
        Buka di OpenStreetMap
        <ExternalLink size={14} aria-hidden="true" />
      </a>
      <p className="mt-1 text-xs text-muted-foreground">
        Koordinat akan dibagikan ke OpenStreetMap hanya jika tautan dibuka.
      </p>
    </div>
  );
}

export default function KasunApplicationDetailView({
  applicationId,
  onBack,
  onSurvey,
  onCompleteData
}) {
  const [application, setApplication] = useState(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [previewImage, setPreviewImage] = useState(null);
  const [documentLoading, setDocumentLoading] = useState(null);
  const [documentErrors, setDocumentErrors] = useState({});
  const [pdfFallbackUrl, setPdfFallbackUrl] = useState('');
  const objectUrls = useRef(new Set());
  const requestId = useRef(0);

  useEffect(() => {
    let active = true;
    const currentRequestId = ++requestId.current;
    setLoading(true);
    setError('');
    setApplication(null);

    apiClient.get(`/kasun/applications/${applicationId}`)
      .then((payload) => {
        if (active && requestId.current === currentRequestId) setApplication(payload.data);
      })
      .catch((requestError) => {
        if (!active || requestId.current !== currentRequestId) return;
        const message = requestError.status === 403
          ? 'Pengajuan ini berada di luar wilayah dusun Anda.'
          : requestError.status === 404
            ? 'Pengajuan tidak ditemukan.'
            : requestError.message || 'Detail pengajuan tidak dapat dimuat.';
        setError(message);
      })
      .finally(() => {
        if (active && requestId.current === currentRequestId) setLoading(false);
      });

    return () => { active = false; };
  }, [applicationId]);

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
      const result = await apiClient.getBlob(`/kasun/documents/${document.id}`);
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
            [document.id]: 'Tab baru diblokir browser. Buka dokumen melalui tautan yang tersedia.'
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
          filename: document.original_filename || 'Pratinjau dokumen'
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
      const message = requestError.status === 403
        ? 'Anda tidak memiliki izin untuk membuka dokumen ini.'
        : requestError.status === 404
          ? 'Dokumen tidak ditemukan.'
          : requestError.message || 'Dokumen tidak dapat dibuka.';
      setDocumentErrors((current) => ({ ...current, [document.id]: message }));
    } finally {
      setDocumentLoading(null);
    }
  };

  if (loading) {
    return <p className="p-5 text-sm text-muted-foreground" role="status">Memuat detail pengajuan...</p>;
  }

  if (error || !application) {
    return (
      <section className="space-y-4 p-4 sm:p-6">
        <Button type="button" variant="outline" size="lg" onClick={onBack}>
          <ArrowLeft size={16} className="mr-2" aria-hidden="true" /> Kembali ke antrean
        </Button>
        <p role="alert" className="rounded-lg border border-destructive/50 p-3 text-sm">{error || 'Detail pengajuan tidak tersedia.'}</p>
      </section>
    );
  }

  const applicationLocation = application.application_location || {};
  const documents = Array.isArray(application.documents) ? application.documents : [];
  const surveys = Array.isArray(application.surveys) ? application.surveys : [];

  return (
    <section className="space-y-5 p-4 sm:p-6">
      <div className="flex flex-wrap items-center justify-between gap-3">
        <Button type="button" variant="outline" size="lg" onClick={onBack}>
          <ArrowLeft size={16} className="mr-2" aria-hidden="true" /> Kembali ke antrean
        </Button>
        <StatusBadge status={application.status} label={application.status_label} />
      </div>

      <header className="space-y-2 border-b border-border pb-4">
        <p className="text-xs font-semibold uppercase tracking-wide text-muted-foreground">Nomor tiket</p>
        <h1 className="break-all text-2xl font-bold text-foreground">{application.ticket_number}</h1>
        <p className="text-sm text-muted-foreground">
          {ASSISTANCE_TYPES[application.assistance_type]?.label || application.assistance_type_label}
          {' · '}Diajukan {formatDate(application.submitted_at)}
        </p>
        {application.status_note && (
          <p className="rounded-lg bg-amber-50 p-3 text-sm text-amber-950 dark:bg-amber-950/30 dark:text-amber-100">
            Catatan pengajuan: {application.status_note}
          </p>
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
            <div><dt className="text-xs text-muted-foreground">NIK</dt><dd>{application.beneficiary?.nik || 'Belum diisi'}</dd></div>
            <div><dt className="text-xs text-muted-foreground">Nomor KK</dt><dd>{application.beneficiary?.kk_number || 'Belum diisi'}</dd></div>
            <div><dt className="text-xs text-muted-foreground">Nomor WhatsApp</dt><dd>{application.beneficiary?.phone || 'Belum diisi'}</dd></div>
            <div><dt className="text-xs text-muted-foreground">Dusun</dt><dd>{application.hamlet?.name || 'Tidak tersedia'}</dd></div>
            <div><dt className="text-xs text-muted-foreground">RT/RW</dt><dd>{[application.beneficiary?.rt, application.beneficiary?.rw].filter(Boolean).join('/') || 'Tidak tersedia'}</dd></div>
            <div><dt className="text-xs text-muted-foreground">Alamat</dt><dd className="break-words">{application.beneficiary?.address || 'Tidak tersedia'}</dd></div>
          </dl>
        </section>
      </div>

      <section className="rounded-lg border border-border p-4">
        <h2 className="mb-2 font-bold text-foreground">Deskripsi kebutuhan</h2>
        <p className="whitespace-pre-wrap break-words text-sm text-foreground">{application.description || 'Tidak ada deskripsi.'}</p>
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
        <h2 className="font-bold text-foreground">Dokumen</h2>
        {documents.length === 0 ? (
          <p className="text-sm text-muted-foreground">Belum ada dokumen.</p>
        ) : (
          <ul className="space-y-2">
            {documents.map((document) => (
              <li key={document.id} className="flex flex-col gap-2 rounded-lg border border-border p-3 sm:flex-row sm:items-center">
                <FileText size={20} className="shrink-0 text-muted-foreground" aria-hidden="true" />
                <div className="min-w-0 flex-1">
                  <p className="break-all text-sm font-semibold text-foreground">{document.original_filename || document.document_type}</p>
                  <p className="text-xs text-muted-foreground">
                    {document.document_type} · {formatFileSize(document.file_size)} · {formatDate(document.uploaded_at)}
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
            className="inline-flex min-h-11 items-center text-sm font-semibold text-primary underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
          >
            Buka PDF di tab baru
          </a>
        )}
      </section>

      <section className="space-y-3">
        <h2 className="font-bold text-foreground">Riwayat survei</h2>
        {surveys.length === 0 ? (
          <p className="text-sm text-muted-foreground">Belum ada hasil survei.</p>
        ) : (
          <ol className="space-y-3">
            {surveys.map((survey) => (
              <li key={survey.id} className="rounded-lg border border-border p-4">
                <div className="flex flex-wrap items-center justify-between gap-2">
                  <p className="font-semibold text-foreground">{survey.recommendation_label || survey.recommendation}</p>
                  <time className="text-xs text-muted-foreground">{formatDate(survey.surveyed_at)}</time>
                </div>
                {survey.verifier_name && <p className="mt-1 text-xs text-muted-foreground">Kasun: {survey.verifier_name}</p>}
                <p className="mt-2 whitespace-pre-wrap break-words text-sm text-foreground">{survey.notes || 'Tidak ada catatan.'}</p>
              </li>
            ))}
          </ol>
        )}
      </section>

      <div className="flex flex-col gap-2 border-t border-border pt-4 sm:flex-row">
        {application.status === 'SUBMITTED' && (
          <Button type="button" size="lg" onClick={() => onSurvey(application.assistance_type)}>
            Isi hasil survei
          </Button>
        )}
        {application.status === 'NEEDS_COMPLETION' && (
          <Button type="button" size="lg" onClick={onCompleteData}>
            Lengkapi data
          </Button>
        )}
      </div>

      {previewImage && (
        <div
          className="fixed inset-0 z-50 flex items-center justify-center bg-black/80 p-4"
          role="dialog"
          aria-modal="true"
          aria-label={`Pratinjau ${previewImage.filename}`}
          onClick={closeImagePreview}
        >
          <div className="max-h-full max-w-full space-y-3" onClick={(event) => event.stopPropagation()}>
            <div className="flex items-center justify-between gap-4 text-white">
              <p className="break-all text-sm font-semibold">{previewImage.filename}</p>
              <Button type="button" variant="outline" size="lg" onClick={closeImagePreview}>Tutup</Button>
            </div>
            <img src={previewImage.url} alt={`Pratinjau ${previewImage.filename}`} className="max-h-[80vh] max-w-full rounded-lg object-contain" />
          </div>
        </div>
      )}
    </section>
  );
}
