import React, { useEffect, useState } from 'react';
import { useAuth } from '../../context/AuthContext';
import { Button } from '../../components/ui/button';
import { Input } from '../../components/ui/input';

export default function WargaProfilView() {
  const { currentUser, updateProfile, updatePassword } = useAuth();
  const [name, setName] = useState(currentUser?.name || '');
  const [newPhone, setNewPhone] = useState('');
  const [currentPassword, setCurrentPassword] = useState('');
  const [newPassword, setNewPassword] = useState('');
  const [passwordConfirmation, setPasswordConfirmation] = useState('');
  const [profileMessage, setProfileMessage] = useState('');
  const [passwordMessage, setPasswordMessage] = useState('');
  const [profileError, setProfileError] = useState('');
  const [passwordError, setPasswordError] = useState('');
  const [busy, setBusy] = useState(false);

  useEffect(() => setName(currentUser?.name || ''), [currentUser?.name]);

  const saveProfile = async (event) => {
    event.preventDefault();
    setBusy(true);
    setProfileError('');
    setProfileMessage('');
    try {
      const changes = { name: name.trim() };
      if (newPhone.trim()) changes.phone = newPhone.trim();
      const response = await updateProfile(changes);
      setNewPhone('');
      setProfileMessage(response.message || 'Profil berhasil diperbarui.');
    } catch (requestError) {
      setProfileError(requestError.fieldErrors?.name?.[0] || requestError.fieldErrors?.phone?.[0] || requestError.message);
    } finally {
      setBusy(false);
    }
  };

  const savePassword = async (event) => {
    event.preventDefault();
    setBusy(true);
    setPasswordError('');
    setPasswordMessage('');
    try {
      const response = await updatePassword(currentPassword, newPassword);
      setCurrentPassword('');
      setNewPassword('');
      setPasswordConfirmation('');
      setPasswordMessage(response.message || 'Kata sandi berhasil diperbarui.');
    } catch (requestError) {
      setPasswordError(
        requestError.fieldErrors?.current_password?.[0]
        || requestError.fieldErrors?.new_password?.[0]
        || requestError.message
      );
    } finally {
      setBusy(false);
    }
  };

  return (
    <section className="space-y-6 p-4 sm:p-6">
      <header>
        <h1 className="text-xl font-bold text-foreground">Profil</h1>
        <p className="mt-1 text-sm text-muted-foreground">Perbarui nama, nomor WhatsApp, atau kata sandi.</p>
      </header>

      <form className="max-w-xl space-y-4 rounded-lg border border-border p-4" onSubmit={saveProfile}>
        <h2 className="font-semibold text-foreground">Data akun</h2>
        <div>
          <label htmlFor="profile-name" className="mb-1 block text-sm font-medium">Nama</label>
          <Input id="profile-name" value={name} onChange={(event) => setName(event.target.value)} required maxLength={255} aria-invalid={Boolean(profileError)} />
        </div>
        <div>
          <label htmlFor="profile-phone" className="mb-1 block text-sm font-medium">Nomor WhatsApp baru (opsional)</label>
          <Input id="profile-phone" type="tel" inputMode="tel" value={newPhone} onChange={(event) => setNewPhone(event.target.value)} autoComplete="tel" />
          <p className="mt-1 text-xs text-muted-foreground">Jika nomor diubah, verifikasi nomor WhatsApp akan diulang.</p>
        </div>
        <div aria-live="polite">
          {profileError && <p role="alert" className="text-sm text-destructive">{profileError}</p>}
          {profileMessage && <p className="text-sm text-emerald-700 dark:text-emerald-300">{profileMessage}</p>}
        </div>
        <Button type="submit" size="lg" disabled={busy}>Simpan profil</Button>
      </form>

      <form className="max-w-xl space-y-4 rounded-lg border border-border p-4" onSubmit={savePassword}>
        <h2 className="font-semibold text-foreground">Ubah kata sandi</h2>
        <div>
          <label htmlFor="profile-current-password" className="mb-1 block text-sm font-medium">Kata sandi saat ini</label>
          <Input id="profile-current-password" type="password" autoComplete="current-password" value={currentPassword} onChange={(event) => setCurrentPassword(event.target.value)} required />
        </div>
        <div>
          <label htmlFor="profile-new-password" className="mb-1 block text-sm font-medium">Kata sandi baru</label>
          <Input id="profile-new-password" type="password" autoComplete="new-password" value={newPassword} onChange={(event) => setNewPassword(event.target.value)} required />
        </div>
        <div>
          <label htmlFor="profile-password-confirmation" className="mb-1 block text-sm font-medium">Ulangi kata sandi baru</label>
          <Input id="profile-password-confirmation" type="password" autoComplete="new-password" value={passwordConfirmation} onChange={(event) => setPasswordConfirmation(event.target.value)} required />
        </div>
        <div aria-live="polite">
          {passwordError && <p role="alert" className="text-sm text-destructive">{passwordError}</p>}
          {passwordMessage && <p className="text-sm text-emerald-700 dark:text-emerald-300">{passwordMessage}</p>}
        </div>
        <Button type="submit" size="lg" disabled={busy || newPassword !== passwordConfirmation}>Perbarui kata sandi</Button>
      </form>
    </section>
  );
}
