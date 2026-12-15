import React from 'react';
import sapaJarakLogo from '../../assets/sapa-jarak-logo.png';
import { DESA_CONFIG } from '../../data/desaConfig';

export default function Footer() {
  return (
    <footer className="mt-auto border-t border-border bg-card py-6 text-card-foreground">
      <div className="mx-auto flex max-w-7xl flex-col gap-4 px-4 sm:flex-row sm:items-center sm:justify-between sm:px-6">
        <div className="flex items-center gap-3">
          <img src={sapaJarakLogo} alt="Logo SAPA-JARAK" className="h-10 w-10 rounded-xl bg-white object-contain" />
          <div>
            <p className="font-bold text-foreground">Pemerintah Desa Jarak</p>
            <p className="text-xs text-muted-foreground">
              {DESA_CONFIG.kecamatan}, {DESA_CONFIG.kabupaten}
            </p>
          </div>
        </div>
        <p className="text-xs text-muted-foreground">
          © {new Date().getFullYear()} {DESA_CONFIG.namaDesa}
        </p>
      </div>
    </footer>
  );
}
