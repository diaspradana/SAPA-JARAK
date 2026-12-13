import React, { useState } from 'react';
import { LogIn, LogOut, Menu, Moon, ShieldCheck, Sun, X } from 'lucide-react';
import { useApp } from '../../context/AppContext';
import sapaJarakLogo from '../../assets/sapa-jarak-logo.png';
import { Button } from '../ui/button';

export default function Navbar() {
  const {
    theme,
    toggleTheme,
    currentView,
    setCurrentView,
    currentUser,
    logout,
    logoutAll,
    openLogin,
    openRegisterAccount
  } = useApp();
  const [mobileMenuOpen, setMobileMenuOpen] = useState(false);

  const homeView = currentUser?.role === 'admin'
    ? 'desa_dashboard'
    : currentUser?.role === 'kasun'
      ? 'kasun_dashboard'
      : currentUser?.role === 'public'
        ? 'warga_dashboard'
        : 'home';
  const navItems = currentUser?.role === 'admin'
    ? [{ id: 'desa_dashboard', label: 'Pemerintah Desa' }]
    : currentUser?.role === 'kasun'
      ? [{ id: 'kasun_dashboard', label: 'Ruang Kerja Kasun' }]
      : currentUser?.role === 'public'
        ? [{ id: 'warga_dashboard', label: 'Portal Warga' }, { id: 'lacak', label: 'Lacak Tiket' }]
        : [{ id: 'home', label: 'Beranda' }, { id: 'lacak', label: 'Lacak Tiket' }];

  const navigate = (view) => {
    setCurrentView(view);
    setMobileMenuOpen(false);
    window.scrollTo({ top: 0, behavior: 'smooth' });
  };

  return (
    <header className="sticky top-0 z-40 border-b border-border bg-background/95 shadow-xs">
      <div className="mx-auto flex min-h-16 max-w-7xl items-center justify-between gap-3 px-4 sm:px-6">
        <button
          type="button"
          onClick={() => navigate(homeView)}
          className="flex min-w-0 items-center gap-2.5 text-left"
          aria-label="Kembali ke beranda"
        >
          <img src={sapaJarakLogo} alt="Logo SAPA-JARAK" className="h-10 w-10 rounded-xl bg-white object-contain" />
          <span className="min-w-0">
            <span className="block whitespace-nowrap font-black tracking-tight text-foreground">SAPA-JARAK</span>
            <span className="hidden text-[11px] text-muted-foreground sm:block">
              Sistem Aspirasi &amp; Pengajuan Bantuan Desa Jarak
            </span>
          </span>
        </button>

        <nav className="hidden items-center gap-1 md:flex" aria-label="Navigasi utama">
          {navItems.map((item) => (
            <button
              key={item.id}
              type="button"
              onClick={() => navigate(item.id)}
              aria-current={currentView === item.id ? 'page' : undefined}
              className="rounded-lg px-3 py-2 text-sm font-semibold text-muted-foreground hover:bg-muted hover:text-foreground"
            >
              {item.label}
            </button>
          ))}
        </nav>

        <div className="flex shrink-0 items-center gap-2">
          <Button
            variant="outline"
            size="icon"
            onClick={toggleTheme}
            title={theme === 'dark' ? 'Ganti ke mode terang' : 'Ganti ke mode gelap'}
            aria-label="Ganti tema"
          >
            {theme === 'dark' ? <Sun size={17} /> : <Moon size={17} />}
          </Button>

          {currentUser ? (
            <div className="hidden items-center gap-2 sm:flex">
              <span className="max-w-40 truncate text-xs font-semibold text-muted-foreground">
                {currentUser.name} · {currentUser.roleLabel}
              </span>
              <Button variant="outline" size="sm" onClick={logout} className="gap-1.5">
                <LogOut size={14} /> Keluar
              </Button>
              <Button variant="outline" size="sm" onClick={logoutAll} className="gap-1.5">
                <ShieldCheck size={14} /> Keluar semua sesi
              </Button>
            </div>
          ) : (
            <div className="hidden items-center gap-2 sm:flex">
              <Button variant="outline" size="sm" onClick={() => openLogin('warga')} className="gap-1.5">
                <LogIn size={14} /> Masuk
              </Button>
              <Button size="sm" onClick={openRegisterAccount}>Daftar warga</Button>
              <Button variant="ghost" size="sm" onClick={() => navigate('register_staff')}>
                Daftar petugas
              </Button>
            </div>
          )}

          <Button
            variant="outline"
            size="icon"
            className="md:hidden"
            onClick={() => setMobileMenuOpen((open) => !open)}
            aria-label={mobileMenuOpen ? 'Tutup menu' : 'Buka menu'}
            aria-expanded={mobileMenuOpen}
          >
            {mobileMenuOpen ? <X size={18} /> : <Menu size={18} />}
          </Button>
        </div>
      </div>

      {mobileMenuOpen && (
        <nav className="grid gap-1 border-t border-border p-3 md:hidden" aria-label="Navigasi seluler">
          {navItems.map((item) => (
            <button
              key={item.id}
              type="button"
              onClick={() => navigate(item.id)}
              className="rounded-lg px-3 py-2 text-left text-sm font-semibold hover:bg-muted"
            >
              {item.label}
            </button>
          ))}
          {currentUser ? (
            <>
              <button type="button" onClick={logout} className="rounded-lg px-3 py-2 text-left text-sm font-semibold hover:bg-muted">Keluar</button>
              <button type="button" onClick={logoutAll} className="rounded-lg px-3 py-2 text-left text-sm font-semibold hover:bg-muted">Keluar semua sesi</button>
            </>
          ) : (
            <>
              <button type="button" onClick={() => openLogin('warga')} className="rounded-lg px-3 py-2 text-left text-sm font-semibold hover:bg-muted">Masuk</button>
              <button type="button" onClick={openRegisterAccount} className="rounded-lg px-3 py-2 text-left text-sm font-semibold hover:bg-muted">Daftar warga</button>
              <button type="button" onClick={() => navigate('register_staff')} className="rounded-lg px-3 py-2 text-left text-sm font-semibold hover:bg-muted">Daftar petugas</button>
            </>
          )}
        </nav>
      )}
    </header>
  );
}
