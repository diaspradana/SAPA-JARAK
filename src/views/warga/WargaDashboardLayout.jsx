import React from 'react';
import {
  Bell,
  FileText,
  HelpCircle,
  Home,
  Info,
  PlusCircle,
  UserRound
} from 'lucide-react';
import { useApp } from '../../context/AppContext';
import PlaceholderView from '../../components/common/PlaceholderView';
import WargaBerandaView from './WargaBerandaView';
import WargaStatusPengajuanView from './WargaStatusPengajuanView';
import WargaRiwayatView from './WargaRiwayatView';
import WargaNotifikasiView from './WargaNotifikasiView';
import WargaInformasiBantuanView from './WargaInformasiBantuanView';
import WargaPengaduanView from './WargaPengaduanView';
import WargaProfilView from './WargaProfilView';

const NAV_ITEMS = [
  { id: 'beranda', label: 'Beranda', icon: Home },
  { id: 'ajukan', label: 'Form pengajuan', icon: PlusCircle },
  { id: 'status', label: 'Status pengajuan', icon: FileText },
  { id: 'riwayat', label: 'Riwayat', icon: FileText },
  { id: 'notifikasi', label: 'Notifikasi', icon: Bell },
  { id: 'informasi', label: 'Informasi', icon: Info },
  { id: 'pengaduan', label: 'Bantuan', icon: HelpCircle },
  { id: 'profil', label: 'Profil', icon: UserRound }
];

export default function WargaDashboardLayout() {
  const { currentUser, wargaView, setWargaView, setCurrentView } = useApp();

  const navigate = (view) => {
    setWargaView(view === 'ajukan' ? 'beranda' : view);
    setCurrentView(view === 'ajukan' ? 'ajukan' : 'warga_dashboard');
  };

  const renderContent = () => {
    switch (wargaView) {
      case 'ajukan': return <PlaceholderView title="Form pengajuan bantuan" step={12} />;
      case 'status': return <WargaStatusPengajuanView />;
      case 'riwayat': return <WargaRiwayatView />;
      case 'notifikasi': return <WargaNotifikasiView />;
      case 'informasi': return <WargaInformasiBantuanView />;
      case 'pengaduan': return <WargaPengaduanView />;
      case 'profil': return <WargaProfilView />;
      default: return <WargaBerandaView />;
    }
  };

  return (
    <div className="mx-auto grid min-h-[65vh] max-w-7xl gap-5 px-4 py-6 sm:px-6 lg:grid-cols-[230px_1fr]">
      <aside className="rounded-xl border border-border bg-card p-3">
        <p className="mb-3 px-2 text-sm font-bold text-foreground">
          {currentUser?.name || 'Portal warga'}
        </p>
        <nav className="grid gap-1" aria-label="Menu warga">
          {NAV_ITEMS.map(({ id, label, icon: Icon }) => (
            <button
              key={id}
              type="button"
              onClick={() => navigate(id)}
              className={`flex items-center gap-2 rounded-lg px-3 py-2 text-left text-sm font-medium ${wargaView === id ? 'bg-emerald-100 text-emerald-900' : 'text-muted-foreground hover:bg-muted'}`}
            >
              <Icon size={16} /> {label}
            </button>
          ))}
        </nav>
      </aside>
      <div className="min-w-0 rounded-xl border border-border bg-card">
        {renderContent()}
      </div>
    </div>
  );
}
