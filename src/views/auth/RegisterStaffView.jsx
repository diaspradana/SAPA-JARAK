import React, { useState } from 'react';
import { ArrowLeft, ShieldCheck } from 'lucide-react';
import { useApp } from '../../context/AppContext';
import useHamletOptions from '../../hooks/useHamletOptions';
import { Button } from '../../components/ui/button';
import { Input } from '../../components/ui/input';
import { Label } from '../../components/ui/label';

const INITIAL_FORM = {
  name: '',
  phone: '',
  email: '',
  password: '',
  role: 'kasun',
  hamletId: '',
  invitationCode: ''
};

export default function RegisterStaffView() {
  const { registerStaff, setCurrentView, openLogin } = useApp();
  const { hamlets, loading: hamletsLoading } = useHamletOptions();
  const [form, setForm] = useState(INITIAL_FORM);
  const [errorText, setErrorText] = useState('');
  const [successText, setSuccessText] = useState('');
  const [isLoading, setIsLoading] = useState(false);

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
          <h1 className="text-2xl font-bold text-foreground">Pendaftaran petugas</h1>
          <p className="mt-2 text-sm text-muted-foreground">Gunakan kode undangan resmi untuk mendaftar.</p>
        </div>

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
            <Label htmlFor="staff-role">Peran</Label>
            <select id="staff-role" value={form.role} onChange={(event) => setForm((previous) => ({ ...previous, role: event.target.value, hamletId: '' }))} className="mt-1 h-10 w-full rounded-md border border-input bg-background px-3 text-sm">
              <option value="kasun">Kepala Dusun</option>
              <option value="admin">Pemerintah Desa</option>
            </select>
          </div>
          {form.role === 'kasun' && (
            <div>
              <Label htmlFor="staff-hamlet">Dusun</Label>
              <select id="staff-hamlet" value={form.hamletId} onChange={update('hamletId')} required disabled={hamletsLoading} className="mt-1 h-10 w-full rounded-md border border-input bg-background px-3 text-sm">
                <option value="">Pilih dusun</option>
                {hamlets.map((hamlet) => <option key={hamlet.id} value={hamlet.id}>{hamlet.name}</option>)}
              </select>
            </div>
          )}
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
          <div>
            <Label htmlFor="staff-invitation">Kode undangan</Label>
            <Input id="staff-invitation" value={form.invitationCode} onChange={update('invitationCode')} autoComplete="off" maxLength={64} />
          </div>
          <Button type="submit" disabled={isLoading || hamletsLoading} className="w-full">
            {isLoading ? 'Mengirim pendaftaran...' : 'Daftar petugas'}
          </Button>
        </form>

        <p className="mt-5 text-center text-sm text-muted-foreground">
          Sudah memiliki akun? <button type="button" className="font-semibold text-emerald-700" onClick={() => openLogin('admin')}>Masuk</button>
        </p>
      </section>
    </main>
  );
}
