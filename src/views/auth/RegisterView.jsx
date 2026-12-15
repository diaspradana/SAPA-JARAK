import React, { useState } from 'react';
import { ArrowLeft, Users } from 'lucide-react';
import { useApp } from '../../context/AppContext';
import useHamletOptions from '../../hooks/useHamletOptions';
import { Button } from '../../components/ui/button';
import { Input } from '../../components/ui/input';
import { Label } from '../../components/ui/label';

const INITIAL_FORM = {
  name: '',
  phone: '',
  email: '',
  nik: '',
  kkNumber: '',
  hamletId: '',
  rt: '',
  rw: '',
  address: '',
  password: '',
  confirmPassword: ''
};

export default function RegisterView() {
  const { registerWarga, setCurrentView, openLogin } = useApp();
  const { hamlets, loading: hamletsLoading, error: hamletsError } = useHamletOptions();
  const [form, setForm] = useState(INITIAL_FORM);
  const [errorText, setErrorText] = useState('');
  const [fieldErrors, setFieldErrors] = useState({});
  const [isLoading, setIsLoading] = useState(false);

  const update = (field) => (event) => {
    setForm((previous) => ({ ...previous, [field]: event.target.value }));
  };
  const selectedHamlet = hamlets.find((hamlet) => String(hamlet.id) === form.hamletId);

  const submit = async (event) => {
    event.preventDefault();
    setErrorText('');
    setFieldErrors({});
    if (form.password.length < 8) {
      setErrorText('Kata sandi minimal 8 karakter.');
      return;
    }
    if (form.password !== form.confirmPassword) {
      setErrorText('Konfirmasi kata sandi tidak cocok.');
      return;
    }

    setIsLoading(true);
    try {
      await registerWarga(form);
    } catch (error) {
      setErrorText(error.message || 'Pendaftaran belum berhasil.');
      setFieldErrors(error.fieldErrors || {});
    } finally {
      setIsLoading(false);
    }
  };

  const errorFor = (field) => fieldErrors[field]?.join(' ');

  return (
    <main className="mx-auto min-h-[70vh] max-w-2xl px-4 py-10 sm:px-6">
      <Button variant="ghost" size="sm" onClick={() => setCurrentView('home')} className="mb-5 gap-2">
        <ArrowLeft size={16} /> Kembali ke beranda
      </Button>
      <section className="rounded-2xl border border-border bg-card p-6 shadow-sm sm:p-8">
        <div className="mb-6 text-center">
          <Users size={28} className="mx-auto mb-2 text-emerald-700" />
          <h1 className="text-2xl font-bold text-foreground">Daftar akun warga</h1>
          <p className="mt-2 text-sm text-muted-foreground">Lengkapi data untuk membuat akun warga Desa Jarak.</p>
        </div>

        {(errorText || hamletsError) && (
          <p role="alert" className="mb-4 rounded-lg border border-rose-200 bg-rose-50 p-3 text-sm text-rose-800">
            {errorText || hamletsError}
          </p>
        )}

        <form onSubmit={submit} className="grid gap-4 sm:grid-cols-2">
          <div className="sm:col-span-2">
            <Label htmlFor="register-name">Nama lengkap</Label>
            <Input id="register-name" value={form.name} onChange={update('name')} autoComplete="name" required maxLength={255} />
            {errorFor('name') && <p className="mt-1 text-xs text-rose-700">{errorFor('name')}</p>}
          </div>
          <div>
            <Label htmlFor="register-phone">Nomor telepon</Label>
            <Input id="register-phone" value={form.phone} onChange={update('phone')} autoComplete="tel" required />
            {errorFor('phone') && <p className="mt-1 text-xs text-rose-700">{errorFor('phone')}</p>}
          </div>
          <div>
            <Label htmlFor="register-email">Email (opsional)</Label>
            <Input id="register-email" type="email" value={form.email} onChange={update('email')} autoComplete="email" />
            {errorFor('email') && <p className="mt-1 text-xs text-rose-700">{errorFor('email')}</p>}
          </div>
          <div>
            <Label htmlFor="register-nik">NIK</Label>
            <Input id="register-nik" value={form.nik} onChange={update('nik')} inputMode="numeric" maxLength={16} required />
            {errorFor('nik') && <p className="mt-1 text-xs text-rose-700">{errorFor('nik')}</p>}
          </div>
          <div>
            <Label htmlFor="register-kk">Nomor KK</Label>
            <Input id="register-kk" value={form.kkNumber} onChange={update('kkNumber')} inputMode="numeric" maxLength={16} required />
            {errorFor('kk_number') && <p className="mt-1 text-xs text-rose-700">{errorFor('kk_number')}</p>}
          </div>
          <div className="sm:col-span-2">
            <Label htmlFor="register-hamlet">Dusun</Label>
            <select
              id="register-hamlet"
              value={form.hamletId}
              onChange={(event) => setForm((previous) => ({ ...previous, hamletId: event.target.value, rt: '', rw: '' }))}
              required
              disabled={hamletsLoading}
              className="mt-1 h-10 w-full rounded-md border border-input bg-background px-3 text-sm"
            >
              <option value="">Pilih dusun</option>
              {hamlets.map((hamlet) => <option key={hamlet.id} value={hamlet.id}>{hamlet.name}</option>)}
            </select>
            {errorFor('hamlet_id') && <p className="mt-1 text-xs text-rose-700">{errorFor('hamlet_id')}</p>}
          </div>
          <div>
            <Label htmlFor="register-rt">RT</Label>
            <select id="register-rt" value={form.rt} onChange={update('rt')} required disabled={!selectedHamlet} className="mt-1 h-10 w-full rounded-md border border-input bg-background px-3 text-sm">
              <option value="">Pilih RT</option>
              {(selectedHamlet?.rt_values || []).map((value) => <option key={value} value={value}>{value}</option>)}
            </select>
            {errorFor('rt') && <p className="mt-1 text-xs text-rose-700">{errorFor('rt')}</p>}
          </div>
          <div>
            <Label htmlFor="register-rw">RW</Label>
            <select id="register-rw" value={form.rw} onChange={update('rw')} required disabled={!selectedHamlet} className="mt-1 h-10 w-full rounded-md border border-input bg-background px-3 text-sm">
              <option value="">Pilih RW</option>
              {(selectedHamlet?.rw_values || []).map((value) => <option key={value} value={value}>{value}</option>)}
            </select>
            {errorFor('rw') && <p className="mt-1 text-xs text-rose-700">{errorFor('rw')}</p>}
          </div>
          <div className="sm:col-span-2">
            <Label htmlFor="register-address">Alamat</Label>
            <Input id="register-address" value={form.address} onChange={update('address')} autoComplete="street-address" required maxLength={255} />
            {errorFor('address') && <p className="mt-1 text-xs text-rose-700">{errorFor('address')}</p>}
          </div>
          <div>
            <Label htmlFor="register-password">Kata sandi</Label>
            <Input id="register-password" type="password" value={form.password} onChange={update('password')} autoComplete="new-password" minLength={8} required />
            {errorFor('password') && <p className="mt-1 text-xs text-rose-700">{errorFor('password')}</p>}
          </div>
          <div>
            <Label htmlFor="register-confirm">Konfirmasi kata sandi</Label>
            <Input id="register-confirm" type="password" value={form.confirmPassword} onChange={update('confirmPassword')} autoComplete="new-password" required />
          </div>
          <Button type="submit" disabled={isLoading || hamletsLoading} className="sm:col-span-2">
            {isLoading ? 'Mendaftarkan...' : 'Daftar sebagai warga'}
          </Button>
        </form>

        <p className="mt-5 text-center text-sm text-muted-foreground">
          Sudah memiliki akun? <button type="button" className="font-semibold text-emerald-700" onClick={() => openLogin('warga')}>Masuk</button>
        </p>
      </section>
    </main>
  );
}
