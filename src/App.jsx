import React, { useEffect } from 'react';
import { AppProvider, useApp } from './context/AppContext';
import { VoiceProvider } from './context/VoiceContext';
import Navbar from './components/layout/Navbar';
import Footer from './components/layout/Footer';
import HomeView from './views/public/HomeView';
import SubmissionWizardView from './views/public/SubmissionWizardView';
import TrackingDetailView from './views/public/TrackingDetailView';
import KasunDashboardView from './views/kasun/KasunDashboardView';
import KasunSurveyView from './views/kasun/KasunSurveyView';
import KasunSurveyResultView from './views/kasun/KasunSurveyResultView';
import DesaDashboardView from './views/desa/DesaDashboardView';
import LoginView from './views/auth/LoginView';
import RegisterView from './views/auth/RegisterView';
import RegisterStaffView from './views/auth/RegisterStaffView';
import WargaDashboardLayout from './views/warga/WargaDashboardLayout';
import { canAccessView, defaultViewForRole } from './routing/roleAccess';

function MainRouter() {
  const { currentView, setCurrentView, currentUser, authLoading } = useApp();

  useEffect(() => {
    if (authLoading || canAccessView(currentView, currentUser?.role)) return;
    setCurrentView(defaultViewForRole(currentUser?.role));
  }, [authLoading, currentView, currentUser?.role, setCurrentView]);

  if (authLoading) {
    return <main className="flex min-h-screen items-center justify-center text-sm text-muted-foreground">Memeriksa sesi...</main>;
  }
  if (!canAccessView(currentView, currentUser?.role)) {
    return <main className="flex min-h-screen items-center justify-center text-sm text-muted-foreground">Mengarahkan ke halaman sesuai peran...</main>;
  }

  const renderView = () => {
    switch (currentView) {
      case 'home':
        return <HomeView />;
      case 'login':
        return <LoginView />;
      case 'register':
        return <RegisterView />;
      case 'register_staff':
        return <RegisterStaffView />;
      case 'ajukan':
        return <SubmissionWizardView />;
      case 'lacak':
        return <TrackingDetailView />;
      case 'kasun_dashboard':
        return <KasunDashboardView />;
      case 'kasun_verifikasi':
        return <KasunSurveyView />;
      case 'kasun_hasil':
        return <KasunSurveyResultView />;
      case 'desa_dashboard':
        return <DesaDashboardView />;
      case 'warga_dashboard':
        return <WargaDashboardLayout />;
      default:
        return <HomeView />;
    }
  };

  return (
    <div className="flex min-h-screen flex-col bg-background text-foreground">
      <Navbar />
      <main className="flex-1">{renderView()}</main>
      <Footer />
    </div>
  );
}

export default function App() {
  return (
    <AppProvider>
      <VoiceProvider>
        <MainRouter />
      </VoiceProvider>
    </AppProvider>
  );
}
