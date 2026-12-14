import React, { useEffect, useMemo, useRef, useState } from 'react';
import {
  AlertTriangle,
  CheckCircle2,
  Download,
  Mail,
  RefreshCw,
  Send
} from 'lucide-react';
import { apiClient } from '../../api/apiClient';
import { Button } from '../../components/ui/button';
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle
} from '../../components/ui/dialog';
import { Input } from '../../components/ui/input';
import { Label } from '../../components/ui/label';

function openBlobPdf(blob, filename, fallbackSetter) {
  const pdfBlob = blob.type === 'application/pdf'
    ? blob
    : blob.slice(0, blob.size, 'application/pdf');
  const url = URL.createObjectURL(pdfBlob);
  const popup = window.open(url, '_blank', 'noopener,noreferrer');
  if (!popup) {
    fallbackSetter({ url, filename });
  }
  return url;
}

export default function DesaForwardDialog({
  open,
  onOpenChange,
  application,
  onForwarded
}) {
  const isReforward = application?.status === 'FORWARDED';
  const existingForwardings = useMemo(
    () => (Array.isArray(application?.forwardings) ? application.forwardings : []),
    [application?.forwardings]
  );

  const [targets, setTargets] = useState([]);
  const [targetsLoading, setTargetsLoading] = useState(false);
  const [targetsError, setTargetsError] = useState('');

  const [mode, setMode] = useState('master'); // 'master' | 'manual'
  const [forwardTargetId, setForwardTargetId] = useState('');
  const [forwardedToName, setForwardedToName] = useState('');
  const [letterNumber, setLetterNumber] = useState('');
  const [sendEmail, setSendEmail] = useState(true);
  const [emailOverride, setEmailOverride] = useState('');

  const [submitting, setSubmitting] = useState(false);
  const [resending, setResending] = useState(false);
  const [pdfBusy, setPdfBusy] = useState(false);
  const [errorMessage, setErrorMessage] = useState('');
  const [fieldErrors, setFieldErrors] = useState({});
  const [forwardResult, setForwardResult] = useState(null);
  const [pdfFallback, setPdfFallback] = useState(null);

  const blobUrls = useRef(new Set());

  const revokeAllBlobs = () => {
    blobUrls.current.forEach((url) => URL.revokeObjectURL(url));
    blobUrls.current.clear();
    setPdfFallback(null);
  };

  useEffect(() => () => {
    revokeAllBlobs();
  }, []);

  useEffect(() => {
    if (!open) {
      revokeAllBlobs();
      return;
    }

    setErrorMessage('');
    setFieldErrors({});
    setForwardResult(null);
    setLetterNumber('');
    setForwardedToName('');
    setSendEmail(true);
    setEmailOverride('');
    setForwardTargetId('');

    let active = true;
    setTargetsLoading(true);
    setTargetsError('');

    apiClient.get('/desa/forward-targets')
      .then((payload) => {
        if (!active) return;
        const allTargets = Array.isArray(payload.data) ? payload.data : [];
        const eligible = allTargets.filter((target) =>
          target.is_active
          && (target.serves_type === 'BOTH' || target.serves_type === application?.assistance_type)
        );
        setTargets(eligible);
        if (eligible.length === 0) {
          setMode('manual');
        } else {
          setMode('master');
        }
      })
      .catch((error) => {
        if (active) setTargetsError(error.message || 'Daftar dinas tujuan gagal dimuat.');
      })
      .finally(() => {
        if (active) setTargetsLoading(false);
      });

    return () => { active = false; };
  }, [open, application?.id, application?.assistance_type]);

  const isTargetAlreadyUsed = (target) => {
    if (!isReforward) return false;
    const targetNameLower = String(target.name || '').trim().toLowerCase();
    return existingForwardings.some((item) =>
      String(item.forwarded_to_name || '').trim().toLowerCase() === targetNameLower
    );
  };

  const handleSelectTarget = (value) => {
    setForwardTargetId(value);
    setFieldErrors((current) => ({ ...current, forward_target_id: undefined }));
    const chosen = targets.find((item) => String(item.id) === String(value));
    if (chosen) {
      setEmailOverride(chosen.email || '');
    } else {
      setEmailOverride('');
    }
  };

  const handleDownloadPdf = async () => {
    if (!application?.id) return;
    setPdfBusy(true);
    setErrorMessage('');
    setPdfFallback(null);

    try {
      const params = new URLSearchParams();
      if (forwardResult?.forwarding_id) {
        params.set('forwarding_id', String(forwardResult.forwarding_id));
      } else if (application.status === 'VERIFIED' && mode === 'master' && forwardTargetId) {
        params.set('forward_target_id', String(forwardTargetId));
      }
      const query = params.toString();
      const path = `/desa/applications/${application.id}/package.pdf${query ? `?${query}` : ''}`;
      const result = await apiClient.getBlob(path);
      const filename = `${application.ticket_number || 'pengajuan'}-${forwardResult ? 'paket' : 'pratinjau'}.pdf`;
      const url = openBlobPdf(result.blob, filename, setPdfFallback);
      blobUrls.current.add(url);
    } catch (error) {
      setErrorMessage(error.message || 'Paket PDF tidak dapat diunduh.');
    } finally {
      setPdfBusy(false);
    }
  };

  const handleSubmit = async (event) => {
    event.preventDefault();
    if (!application?.id || submitting) return;

    const errors = {};
    if (mode === 'master') {
      if (!forwardTargetId) errors.forward_target_id = ['Pilih dinas tujuan dari daftar.'];
    } else if (!forwardedToName.trim()) {
      errors.forwarded_to_name = ['Masukkan nama dinas tujuan.'];
    }

    if (sendEmail && emailOverride.trim() && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(emailOverride.trim())) {
      errors.email_override = ['Format alamat email tidak valid.'];
    }

    if (Object.keys(errors).length > 0) {
      setFieldErrors(errors);
      return;
    }

    setSubmitting(true);
    setErrorMessage('');
    setFieldErrors({});

    const payload = {
      forward_target_id: mode === 'master' ? Number(forwardTargetId) : null,
      forwarded_to_name: mode === 'manual' ? forwardedToName.trim() : null,
      letter_number: letterNumber.trim() || null,
      send_email: Boolean(sendEmail),
      email_override: sendEmail && emailOverride.trim() ? emailOverride.trim() : null
    };

    try {
      const response = await apiClient.post(`/desa/applications/${application.id}/forward`, payload);
      setForwardResult({
        message: response.message || 'Pengajuan berhasil diteruskan.',
        ...(response.data || {})
      });
      if (onForwarded) {
        onForwarded(response.data);
      }
    } catch (error) {
      setFieldErrors(error.fieldErrors || {});
      setErrorMessage(error.message || 'Pengajuan gagal diteruskan ke dinas.');
    } finally {
      setSubmitting(false);
    }
  };

  const handleResendEmail = async () => {
    if (!application?.id || !forwardResult?.forwarding_id || resending) return;
    setResending(true);
    setErrorMessage('');

    try {
      const response = await apiClient.post(
        `/desa/applications/${application.id}/forwardings/${forwardResult.forwarding_id}/resend-email`,
        {}
      );
      const data = response.data || {};
      setForwardResult((current) => ({
        ...current,
        message: response.message || current.message,
        email_status: data.email_status,
        email_attempts: data.email_attempts,
        email_error: data.email_error
      }));
      if (onForwarded) {
        onForwarded(data);
      }
    } catch (error) {
      setErrorMessage(error.message || 'Email gagal dikirim ulang.');
    } finally {
      setResending(false);
    }
  };

  const fieldError = (key) => {
    const messages = fieldErrors[key];
    return Array.isArray(messages) ? messages[0] : messages;
  };

  const imagesSkipped = Boolean(forwardResult?.images_skipped)
    || Number(forwardResult?.images_skipped) > 0;
  const manualSendRequired = Boolean(forwardResult?.manual_send_required)
    || forwardResult?.sent_via === 'MANUAL';
  const canResendEmail = forwardResult?.sent_via === 'EMAIL'
    && (forwardResult?.email_status === 'FAILED' || forwardResult?.email_status === 'PENDING');

  return (
    <Dialog open={open} onOpenChange={onOpenChange}>
      <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-xl">
        <DialogHeader>
          <DialogTitle>
            {isReforward ? 'Teruskan ke Dinas Lain' : 'Teruskan ke Dinas'}
          </DialogTitle>
          <DialogDescription>
            Tiket {application?.ticket_number} · {application?.assistance_type_label || application?.assistance_type}
          </DialogDescription>
        </DialogHeader>

        {errorMessage && (
          <div className="rounded-lg border border-destructive/50 bg-destructive/10 p-3 text-sm text-destructive" role="alert">
            {errorMessage}
          </div>
        )}

        {forwardResult ? (
          <div className="space-y-4">
            <div className="rounded-lg border border-emerald-500/40 bg-emerald-50 p-4 text-emerald-950 dark:bg-emerald-950/30 dark:text-emerald-100">
              <div className="flex items-start gap-2.5">
                <CheckCircle2 size={18} className="mt-0.5 shrink-0 text-emerald-700 dark:text-emerald-300" />
                <div className="space-y-1 text-sm">
                  <p className="font-bold">Penerusan ke dinas tercatat</p>
                  <p>{forwardResult.message}</p>
                </div>
              </div>
              <dl className="mt-3 grid gap-2 border-t border-emerald-500/20 pt-3 text-xs sm:grid-cols-2">
                <div>
                  <dt className="text-muted-foreground">Dinas Tujuan</dt>
                  <dd className="font-semibold">{forwardResult.forwarded_to_name}</dd>
                </div>
                <div>
                  <dt className="text-muted-foreground">Nomor Surat</dt>
                  <dd className="font-mono font-semibold">{forwardResult.letter_number || '-'}</dd>
                </div>
                <div>
                  <dt className="text-muted-foreground">Kanal Pengiriman</dt>
                  <dd className="font-semibold">{forwardResult.sent_via || '-'}</dd>
                </div>
                {forwardResult.email_status && (
                  <div>
                    <dt className="text-muted-foreground">Status Email</dt>
                    <dd className="font-semibold">{forwardResult.email_status}</dd>
                  </div>
                )}
              </dl>
            </div>

            {manualSendRequired && (
              <div className="rounded-lg border border-amber-500/40 bg-amber-50 p-3 text-sm text-amber-950 dark:bg-amber-950/30 dark:text-amber-100" role="status">
                <div className="flex items-start gap-2">
                  <AlertTriangle size={16} className="mt-0.5 shrink-0" />
                  <div>
                    <p className="font-semibold">Pengiriman manual diperlukan</p>
                    <p className="mt-0.5 text-xs">
                      Unduh paket berkas PDF di bawah ini, lalu kirimkan ke dinas tujuan secara manual.
                    </p>
                  </div>
                </div>
              </div>
            )}

            {imagesSkipped && (
              <div className="rounded-lg border border-amber-500/40 bg-amber-50 p-3 text-sm text-amber-950 dark:bg-amber-950/30 dark:text-amber-100" role="status">
                <div className="flex items-start gap-2">
                  <AlertTriangle size={16} className="mt-0.5 shrink-0" />
                  <div>
                    <p className="font-semibold">Sebagian gambar tidak disertakan di PDF</p>
                    <p className="mt-0.5 text-xs">
                      Penerusan tetap berhasil, namun sebagian lampiran gambar dilewati saat pembuatan PDF paket berkas.
                    </p>
                  </div>
                </div>
              </div>
            )}

            {forwardResult.sent_via === 'EMAIL' && forwardResult.email_status === 'FAILED' && (
              <div className="rounded-lg border border-amber-500/50 bg-amber-50 p-3 text-sm text-amber-950 dark:bg-amber-950/30 dark:text-amber-100" role="alert">
                <p className="font-semibold">Pengiriman email gagal (penerusan tetap tersimpan)</p>
                <p className="mt-1 text-xs">
                  Status: {forwardResult.email_status}
                  {forwardResult.email_error ? ` — ${forwardResult.email_error}` : ''}
                </p>
              </div>
            )}

            {forwardResult.sent_via === 'EMAIL' && forwardResult.email_status === 'PENDING' && (
              <div className="rounded-lg border border-sky-500/40 bg-sky-50 p-3 text-xs text-sky-950 dark:bg-sky-950/30 dark:text-sky-100" role="status">
                Email sedang diproses (status: PENDING). Anda dapat mencoba kirim ulang jika belum terkirim.
              </div>
            )}

            <div className="flex flex-wrap gap-2">
              <Button type="button" variant="outline" onClick={handleDownloadPdf} disabled={pdfBusy}>
                <Download size={15} className="mr-2" />
                {pdfBusy ? 'Menyiapkan PDF...' : 'Unduh PDF Paket Berkas'}
              </Button>
              {canResendEmail && (
                <Button type="button" variant="secondary" onClick={handleResendEmail} disabled={resending}>
                  <RefreshCw size={15} className="mr-2" />
                  {resending ? 'Mengirim ulang...' : 'Kirim Ulang Email'}
                </Button>
              )}
            </div>

            {pdfFallback && (
              <a
                href={pdfFallback.url}
                target="_blank"
                rel="noreferrer"
                className="inline-flex text-xs font-semibold text-primary underline"
              >
                Buka {pdfFallback.filename} di tab baru
              </a>
            )}

            <DialogFooter>
              <Button type="button" onClick={() => onOpenChange(false)}>Selesai &amp; Tutup</Button>
            </DialogFooter>
          </div>
        ) : (
          <form onSubmit={handleSubmit} className="space-y-4">
            <div className="space-y-2">
              <Label className="text-sm font-semibold">Metode pilihan dinas</Label>
              <div className="grid grid-cols-2 gap-2">
                <button
                  type="button"
                  onClick={() => setMode('master')}
                  disabled={targets.length === 0}
                  className={`min-h-10 rounded-lg border px-3 text-xs font-semibold transition-colors ${
                    mode === 'master'
                      ? 'border-emerald-700 bg-emerald-50 text-emerald-950 dark:bg-emerald-950/30 dark:text-emerald-100'
                      : 'border-border bg-background text-muted-foreground'
                  } disabled:cursor-not-allowed disabled:opacity-50`}
                >
                  Pilih dari daftar dinas
                </button>
                <button
                  type="button"
                  onClick={() => setMode('manual')}
                  className={`min-h-10 rounded-lg border px-3 text-xs font-semibold transition-colors ${
                    mode === 'manual'
                      ? 'border-emerald-700 bg-emerald-50 text-emerald-950 dark:bg-emerald-950/30 dark:text-emerald-100'
                      : 'border-border bg-background text-muted-foreground'
                  }`}
                >
                  Ketik nama dinas manual
                </button>
              </div>
            </div>

            {mode === 'master' ? (
              <div className="space-y-1.5">
                <Label htmlFor="forward-target-select">Dinas tujuan</Label>
                {targetsLoading ? (
                  <p className="text-xs text-muted-foreground">Memuat daftar dinas...</p>
                ) : targetsError ? (
                  <p className="text-xs text-destructive">{targetsError}</p>
                ) : (
                  <select
                    id="forward-target-select"
                    value={forwardTargetId}
                    onChange={(event) => handleSelectTarget(event.target.value)}
                    aria-invalid={Boolean(fieldError('forward_target_id'))}
                    className="min-h-11 w-full rounded-md border border-input bg-background px-3 text-sm text-foreground focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring"
                  >
                    <option value="">Pilih dinas tujuan</option>
                    {targets.map((target) => {
                      const alreadyUsed = isTargetAlreadyUsed(target);
                      return (
                        <option key={target.id} value={target.id} disabled={alreadyUsed}>
                          {target.name}{target.email ? ` (${target.email})` : ' (tanpa email)'}{alreadyUsed ? ' — Sudah diteruskan' : ''}
                        </option>
                      );
                    })}
                  </select>
                )}
                {fieldError('forward_target_id') && (
                  <p className="text-xs text-destructive" role="alert">{fieldError('forward_target_id')}</p>
                )}
              </div>
            ) : (
              <div className="space-y-1.5">
                <Label htmlFor="forward-manual-name">Nama dinas tujuan</Label>
                <Input
                  id="forward-manual-name"
                  value={forwardedToName}
                  maxLength={255}
                  placeholder="Contoh: Dinas Sosial Kabupaten Kediri"
                  onChange={(event) => {
                    setForwardedToName(event.target.value);
                    setFieldErrors((current) => ({ ...current, forwarded_to_name: undefined }));
                  }}
                  aria-invalid={Boolean(fieldError('forwarded_to_name'))}
                />
                {fieldError('forwarded_to_name') && (
                  <p className="text-xs text-destructive" role="alert">{fieldError('forwarded_to_name')}</p>
                )}
              </div>
            )}

            <div className="space-y-1.5">
              <Label htmlFor="forward-letter-number">Nomor surat (opsional)</Label>
              <Input
                id="forward-letter-number"
                value={letterNumber}
                maxLength={255}
                placeholder="Kosongkan untuk nomor surat otomatis"
                onChange={(event) => {
                  setLetterNumber(event.target.value);
                  setFieldErrors((current) => ({ ...current, letter_number: undefined }));
                }}
                aria-invalid={Boolean(fieldError('letter_number'))}
              />
              {fieldError('letter_number') && (
                <p className="text-xs text-destructive" role="alert">{fieldError('letter_number')}</p>
              )}
            </div>

            <div className="space-y-3 rounded-lg border border-border p-3">
              <label className="flex cursor-pointer items-center gap-2.5 text-sm font-medium text-foreground">
                <input
                  type="checkbox"
                  checked={sendEmail}
                  onChange={(event) => {
                    setSendEmail(event.target.checked);
                    if (!event.target.checked) {
                      setFieldErrors((current) => ({ ...current, email_override: undefined }));
                    }
                  }}
                  className="h-4 w-4 accent-emerald-700"
                />
                <Mail size={15} className="text-muted-foreground" />
                Kirim paket berkas melalui email
              </label>

              {sendEmail && (
                <div className="space-y-1.5">
                  <Label htmlFor="forward-email-override" className="text-xs">
                    Alamat email tujuan (dapat diubah)
                  </Label>
                  <Input
                    id="forward-email-override"
                    type="email"
                    maxLength={191}
                    value={emailOverride}
                    placeholder="dinas@contoh.go.id (kosongkan untuk mode manual)"
                    onChange={(event) => {
                      setEmailOverride(event.target.value);
                      setFieldErrors((current) => ({ ...current, email_override: undefined }));
                    }}
                    aria-invalid={Boolean(fieldError('email_override'))}
                  />
                  {!emailOverride.trim() && (
                    <p className="text-[11px] text-muted-foreground">
                      Jika email tujuan kosong, penerusan akan dicatat sebagai pengiriman manual.
                    </p>
                  )}
                  {fieldError('email_override') && (
                    <p className="text-xs text-destructive" role="alert">{fieldError('email_override')}</p>
                  )}
                </div>
              )}
            </div>

            {application?.status === 'VERIFIED' && (
              <div className="space-y-2">
                <Button type="button" variant="outline" size="sm" onClick={handleDownloadPdf} disabled={pdfBusy}>
                  <Download size={14} className="mr-2" />
                  {pdfBusy ? 'Menyiapkan PDF...' : 'Unduh Pratinjau PDF Paket Berkas'}
                </Button>
                {pdfFallback && (
                  <a
                    href={pdfFallback.url}
                    target="_blank"
                    rel="noreferrer"
                    className="block text-xs font-semibold text-primary underline"
                  >
                    Buka {pdfFallback.filename} di tab baru
                  </a>
                )}
              </div>
            )}

            <DialogFooter className="gap-2">
              <Button type="button" variant="outline" onClick={() => onOpenChange(false)} disabled={submitting}>
                Batal
              </Button>
              <Button type="submit" disabled={submitting || targetsLoading}>
                <Send size={15} className="mr-2" />
                {submitting ? 'Mengirim...' : 'Kirim & Teruskan'}
              </Button>
            </DialogFooter>
          </form>
        )}
      </DialogContent>
    </Dialog>
  );
}
