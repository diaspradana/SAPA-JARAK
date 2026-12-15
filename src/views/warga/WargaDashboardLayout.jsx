import React from 'react';
import {
  Bell,
  FileText,
  Home,
  PlusCircle,
  UserRound
} from 'lucide-react';
import { useApp } from '../../context/AppContext';
import WargaPhoneVerification from '../../components/common/WargaPhoneVerification';
import WargaBerandaView from './WargaBerandaView';
import WargaStatusPengajuanView from './WargaStatusPengajuanView';
import WargaRiwayatView from './WargaRiwayatView';
import WargaNotifikasiView from './WargaNotifikasiView';
import WargaProfilView from './WargaProfilView';
import SubmissionWizardView from '../public/SubmissionWizardView';

const NAV_ITEMS = [
  { id: 'beranda', label: 'Beranda', icon: Home },
  { id: 'ajukan', label: 'Form pengajuan', icon: PlusCircle },
  { id: 'status', label: 'Status pengajuan', icon: FileText },
  { id: 'riwayat', label: 'Riwayat', icon: FileText },
  { id: 'notifikasi', label: 'Notifikasi', icon: Bell },
  { id: 'profil', label: 'Profil', icon: UserRound }
];

export default function WargaDashboardLayout() {
  const { currentUser, wargaView, setWargaView, setCurrentView } = useApp();

  const navigate = (view) => {
    setWargaView(view);
    setCurrentView('warga_dashboard');
  };

  const renderContent = () => {
    if (!currentUser?.phoneVerified && ['status', 'riwayat', 'notifikasi'].includes(wargaView)) {
      return (
        <p className="m-4 rounded-lg bg-muted/50 p-4 text-sm text-muted-foreground" role="status">
          Daftar pengajuan dan notifikasi tidak dapat ditampilkan sebelum nomor WhatsApp diverifikasi.
        </p>
      );
    }

    switch (wargaView) {
      case 'ajukan': return <SubmissionWizardView />;
      case 'status': return <WargaStatusPengajuanView />;
      case 'riwayat': return <WargaRiwayatView />;
      case 'notifikasi': return <WargaNotifikasiView />;
      case 'profil': return <WargaProfilView />;
      default: return <WargaBerandaView />;
    }
  };

  return (
    <div className="mx-auto grid min-h-[65vh] max-w-7xl gap-5 px-4 py-6 sm:px-6 lg:grid-cols-[230px_1fr]">
      <aside className="rounded-xl border border-border bg-card p-3">
        <p className="mb-3 px-2 text-sm font-bold text-foreground">{currentUser?.name || 'Portal warga'}</p>
        <nav className="grid gap-1" aria-label="Menu warga">
          {NAV_ITEMS.map(({ id, label, icon: Icon }) => (
            <button
              key={id}
              type="button"
              onClick={() => navigate(id)}
              aria-current={wargaView === id ? 'page' : undefined}
              className={`flex min-h-11 items-center gap-2 rounded-lg px-3 py-2 text-left text-sm font-medium focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring ${wargaView === id ? 'bg-emerald-100 text-emerald-900 dark:bg-emerald-900 dark:text-emerald-50' : 'text-muted-foreground hover:bg-muted'}`}
            >
              <Icon size={16} aria-hidden="true" /> {label}
            </button>
          ))}
        </nav>
      </aside>
      <div className="min-w-0 space-y-4">
        {!currentUser?.phoneVerified && <WargaPhoneVerification />}
        <div className="min-h-72 rounded-xl border border-border bg-card">{renderContent()}</div>
      </div>
    </div>
  );
}
