import React from 'react';
import { FileText, PlusCircle, UserRound } from 'lucide-react';
import { useApp } from '../../context/AppContext';
import { Button } from '../../components/ui/button';

export default function WargaBerandaView() {
  const { currentUser, setCurrentView, setWargaView } = useApp();

  const openPortalView = (view) => {
    setWargaView(view);
    setCurrentView('warga_dashboard');
  };

  return (
    <section className="space-y-5 p-4 sm:p-6">
      <header>
        <p className="text-sm text-muted-foreground">Portal warga</p>
        <h1 className="mt-1 text-2xl font-bold text-foreground">Selamat datang, {currentUser?.name || 'Warga'}</h1>
        <p className="mt-2 max-w-2xl text-sm text-muted-foreground">
          Ajukan bantuan, pantau status, dan perbarui profil Anda melalui portal ini.
        </p>
      </header>
      <div className="grid gap-3 sm:grid-cols-3">
        <Button type="button" size="lg" className="min-h-12 justify-start" onClick={() => setCurrentView('ajukan')}>
          <PlusCircle size={17} className="mr-2" aria-hidden="true" /> Buat pengajuan
        </Button>
        <Button type="button" variant="outline" size="lg" className="min-h-12 justify-start" onClick={() => openPortalView('status')}>
          <FileText size={17} className="mr-2" aria-hidden="true" /> Status pengajuan
        </Button>
        <Button type="button" variant="outline" size="lg" className="min-h-12 justify-start" onClick={() => openPortalView('profil')}>
          <UserRound size={17} className="mr-2" aria-hidden="true" /> Profil
        </Button>
      </div>
    </section>
  );
}
