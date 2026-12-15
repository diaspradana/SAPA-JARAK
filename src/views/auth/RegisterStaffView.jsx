import React, { useEffect, useState } from 'react';
import { ArrowLeft, ShieldCheck } from 'lucide-react';
import { useApp } from '../../context/AppContext';
import { apiClient } from '../../api/apiClient';
import { Button } from '../../components/ui/button';
import { Input } from '../../components/ui/input';
import { Label } from '../../components/ui/label';

const INITIAL_FORM = {
  name: '',
  phone: '',
  email: '',
  password: '',
  invitationCode: ''
};

export default function RegisterStaffView() {
  const { registerStaff, setCurrentView, openLogin } = useApp();
  const [form, setForm] = useState(INITIAL_FORM);
  const [registrationStatus, setRegistrationStatus] = useState(null);
  const [statusError, setStatusError] = useState('');
  const [statusLoading, setStatusLoading] = useState(true);
  const [errorText, setErrorText] = useState('');
  const [successText, setSuccessText] = useState('');
  const [isLoading, setIsLoading] = useState(false);
  const requiresInvitationCode = Boolean(registrationStatus?.requires_invitation_code);

  useEffect(() => {
    let active = true;
    apiClient.get('/auth/admin-registration-status', { auth: false })
      .then((payload) => {
        if (active) setRegistrationStatus(payload.data);
      })
      .catch((requestError) => {
        if (active) setStatusError(requestError.message || 'Status pendaftaran petugas gagal dimuat.');
      })
      .finally(() => {
        if (active) setStatusLoading(false);
      });
    return () => { active = false; };
  }, []);

  const update = (field) => (event) => {
    setForm((previous) => ({ ...previous, [field]: event.target.value }));
  };

  const submit = async (event) => {
    event.preventDefault();
    setErrorText('');
    setSuccessText('');
    setIsLoading(true);
    try {
      const result = await registerStaff(form);
      setSuccessText(result.message || 'Pendaftaran petugas diterima.');
      if (!result.user) setForm(INITIAL_FORM);
    } catch (error) {
      setErrorText(error.message || 'Pendaftaran petugas tidak dapat diproses dengan data tersebut.');
    } finally {
      setIsLoading(false);
    }
  };

  return (
    <main className="mx-auto min-h-[70vh] max-w-xl px-4 py-10 sm:px-6">
      <Button variant="ghost" size="sm" onClick={() => setCurrentView('home')} className="mb-5 gap-2">
        <ArrowLeft size={16} /> Kembali ke beranda
      </Button>
      <section className="rounded-2xl border border-border bg-card p-6 shadow-sm sm:p-8">
        <div className="mb-6 text-center">
          <ShieldCheck size={28} className="mx-auto mb-2 text-emerald-700" />
          <h1 className="text-2xl font-bold text-foreground">Pendaftaran petugas desa</h1>
          <p className="mt-2 text-sm text-muted-foreground">
            {registrationStatus?.bootstrap_admin_available
              ? 'Pendaftaran administrator pertama tidak memerlukan kode undangan.'
              : 'Pendaftaran petugas desa berikutnya memerlukan kode undangan dari administrator.'}
          </p>
        </div>

        {statusLoading && <p className="mb-4 text-sm text-muted-foreground" role="status">Memeriksa status pendaftaran...</p>}
        {statusError && <p className="mb-4 text-sm text-destructive" role="alert">{statusError}</p>}
        {(errorText || successText) && (
          <p role={errorText ? 'alert' : 'status'} className={`mb-4 rounded-lg border p-3 text-sm ${errorText ? 'border-rose-200 bg-rose-50 text-rose-800' : 'border-emerald-200 bg-emerald-50 text-emerald-800'}`}>
            {errorText || successText}
          </p>
        )}

        <form onSubmit={submit} className="space-y-4">
          <div>
            <Label htmlFor="staff-name">Nama lengkap</Label>
            <Input id="staff-name" value={form.name} onChange={update('name')} autoComplete="name" required maxLength={255} />
          </div>
          <div>
            <Label htmlFor="staff-phone">Nomor telepon</Label>
            <Input id="staff-phone" value={form.phone} onChange={update('phone')} autoComplete="tel" required maxLength={30} />
          </div>
          <div>
            <Label htmlFor="staff-email">Email (opsional)</Label>
            <Input id="staff-email" type="email" value={form.email} onChange={update('email')} autoComplete="email" />
          </div>
          <div>
            <Label htmlFor="staff-password">Kata sandi</Label>
            <Input id="staff-password" type="password" value={form.password} onChange={update('password')} autoComplete="new-password" minLength={8} required />
          </div>
          {requiresInvitationCode && (
            <div>
              <Label htmlFor="staff-invitation">Kode undangan</Label>
              <Input id="staff-invitation" value={form.invitationCode} onChange={update('invitationCode')} autoComplete="off" maxLength={64} required />
            </div>
          )}
          <Button type="submit" disabled={isLoading || statusLoading || Boolean(statusError) || !registrationStatus} className="w-full">
            {isLoading ? 'Mengirim pendaftaran...' : 'Daftar petugas desa'}
          </Button>
        </form>

        <p className="mt-5 text-center text-sm text-muted-foreground">
          Sudah memiliki akun? <button type="button" className="font-semibold text-emerald-700" onClick={() => openLogin('admin')}>Masuk</button>
        </p>
      </section>
    </main>
  );
}
