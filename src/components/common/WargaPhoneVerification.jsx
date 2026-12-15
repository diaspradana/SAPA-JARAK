import React, { useEffect, useState } from 'react';
import { apiClient } from '../../api/apiClient';
import { useAuth } from '../../context/AuthContext';
import { Button } from '../ui/button';
import { Input } from '../ui/input';

function retrySeconds(value) {
  if (!value) return 0;
  const seconds = Number(value);
  if (Number.isFinite(seconds)) return Math.max(0, Math.ceil(seconds));
  const dateSeconds = Math.ceil((Date.parse(value) - Date.now()) / 1000);
  return Number.isFinite(dateSeconds) ? Math.max(0, dateSeconds) : 0;
}

export default function WargaPhoneVerification() {
  const { currentUser, refreshCurrentUser } = useAuth();
  const [otpCode, setOtpCode] = useState('');
  const [cooldown, setCooldown] = useState(0);
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState('');
  const [error, setError] = useState('');

  useEffect(() => {
    if (cooldown <= 0) return undefined;
    const timer = window.setInterval(() => setCooldown((value) => Math.max(0, value - 1)), 1000);
    return () => window.clearInterval(timer);
  }, [cooldown]);

  if (currentUser?.phoneVerified) return null;

  const requestOtp = async () => {
    setBusy(true);
    setError('');
    setMessage('');
    try {
      const payload = await apiClient.post('/warga/phone/otp/request', {});
      setCooldown(60);
      setMessage(payload.message || 'Kode verifikasi telah diminta.');
      if (import.meta.env.DEV && payload.simulation_otp) {
        setOtpCode(String(payload.simulation_otp));
      }
    } catch (requestError) {
      setError(requestError.message || 'Kode verifikasi tidak dapat diminta.');
      setCooldown(retrySeconds(requestError.retryAfter));
    } finally {
      setBusy(false);
    }
  };

  const verifyPhone = async (event) => {
    event.preventDefault();
    setBusy(true);
    setError('');
    setMessage('');
    try {
      await apiClient.post('/warga/phone/verify', { otp_code: otpCode });
      const user = await refreshCurrentUser();
      if (!user.phoneVerified) {
        setError('Verifikasi belum dapat dipastikan. Muat ulang halaman atau coba kembali.');
        return;
      }
      setMessage('Nomor WhatsApp berhasil diverifikasi.');
      setOtpCode('');
    } catch (requestError) {
      setError(requestError.fieldErrors?.otp_code?.[0] || requestError.message || 'Kode verifikasi tidak dapat diproses.');
    } finally {
      setBusy(false);
    }
  };

  return (
    <section className="rounded-xl border border-amber-500/60 bg-amber-50 p-4 text-amber-950 dark:bg-amber-950/30 dark:text-amber-100" aria-labelledby="phone-verification-title">
      <h2 id="phone-verification-title" className="font-bold">Verifikasi nomor WhatsApp Anda</h2>
      <p className="mt-1 text-sm">
        Daftar pengajuan dan notifikasi belum dapat ditampilkan sampai nomor WhatsApp diverifikasi.
      </p>
      <div className="mt-3 flex flex-col gap-3 sm:flex-row sm:items-end">
        <div className="w-full sm:max-w-xs">
          <label htmlFor="warga-phone-otp" className="mb-1 block text-sm font-medium">Kode OTP 6 digit</label>
          <Input
            id="warga-phone-otp"
            inputMode="numeric"
            autoComplete="one-time-code"
            maxLength={6}
            pattern="[0-9]{6}"
            value={otpCode}
            onChange={(event) => setOtpCode(event.target.value.replace(/\D/g, '').slice(0, 6))}
            aria-describedby="warga-phone-otp-message"
          />
        </div>
        <div className="flex flex-wrap gap-2">
          <Button type="button" variant="outline" size="lg" onClick={requestOtp} disabled={busy || cooldown > 0}>
            {cooldown > 0 ? `Kirim ulang (${cooldown} dtk)` : 'Kirim kode OTP'}
          </Button>
          <Button type="button" size="lg" onClick={verifyPhone} disabled={busy || otpCode.length !== 6}>
            Verifikasi
          </Button>
        </div>
      </div>
      <div id="warga-phone-otp-message" className="mt-2 text-sm" aria-live="polite">
        {error && <p role="alert">{error}</p>}
        {!error && message && <p>{message}</p>}
        {import.meta.env.DEV && message && otpCode && <p className="text-xs">Kode simulasi terisi untuk pengujian lokal.</p>}
      </div>
    </section>
  );
}
