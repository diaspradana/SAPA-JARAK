import React, { useState } from 'react';
import { ArrowRight, FileEdit, Search } from 'lucide-react';
import { useApp } from '../../context/AppContext';
import { Button } from '../ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '../ui/card';
import { Input } from '../ui/input';

const PROCESS_STEPS = ['Ajukan', 'Survei Kasun', 'Verifikasi Desa', 'Diteruskan ke Dinas'];

export default function HeroSection() {
  const { setCurrentView, setActiveTicketNumber, showToast, currentUser } = useApp();
  const [ticketInput, setTicketInput] = useState('');

  const handleTrack = (event) => {
    event.preventDefault();
    const ticket = ticketInput.trim().toUpperCase().replace(/^#/, '');
    if (!ticket) {
      showToast('Masukkan nomor tiket untuk melanjutkan.', 'warning');
      return;
    }
    setActiveTicketNumber(ticket);
    setCurrentView('lacak');
  };

  return (
    <section className="border-b border-border bg-gradient-to-b from-emerald-500/10 to-background py-12 sm:py-16">
      <div className="mx-auto grid max-w-7xl items-center gap-8 px-4 sm:px-6 lg:grid-cols-12">
        <div className="space-y-5 lg:col-span-7">
          <p className="inline-flex rounded-full border border-emerald-700/30 bg-background px-3 py-1 text-xs font-semibold text-emerald-800 dark:text-emerald-300">
            Pemerintah Desa Jarak
          </p>
          <div className="space-y-3">
            <h1 className="text-3xl font-bold leading-tight tracking-tight text-foreground sm:text-5xl">
              Sistem Aspirasi &amp; Pengajuan Bantuan Desa Jarak
            </h1>
            <p className="max-w-2xl text-sm leading-relaxed text-muted-foreground sm:text-base">
              Ajukan bantuan RTLH atau Disabilitas. Pengajuan disurvei Kasun, diverifikasi Pemerintah Desa, lalu diteruskan ke dinas terkait.
            </p>
          </div>
          <div className="flex flex-col gap-3 sm:flex-row">
            <Button
              size="lg"
              onClick={() => {
                if (currentUser && currentUser.role !== 'public') {
                  showToast('Pengajuan warga tidak tersedia untuk peran petugas.', 'info');
                  return;
                }
                setCurrentView('ajukan');
              }}
              className="gap-2 bg-emerald-700 text-white hover:bg-emerald-800"
            >
              <FileEdit size={18} /> Ajukan bantuan <ArrowRight size={16} />
            </Button>
          </div>
          <ol className="grid gap-2 text-xs text-muted-foreground sm:grid-cols-4">
            {PROCESS_STEPS.map((step, index) => (
              <li key={step} className="rounded-lg border border-border bg-background/80 p-2">
                <span className="mr-1 font-bold text-emerald-700">{index + 1}.</span>{step}
              </li>
            ))}
          </ol>
        </div>

        <Card className="lg:col-span-5">
          <CardHeader>
            <CardTitle>Lacak nomor tiket</CardTitle>
            <CardDescription>Masukkan nomor tiket untuk membuka status pengajuan.</CardDescription>
          </CardHeader>
          <CardContent>
            <form onSubmit={handleTrack} className="flex flex-col gap-2 sm:flex-row">
              <Input
                value={ticketInput}
                onChange={(event) => setTicketInput(event.target.value)}
                placeholder="Nomor tiket"
                aria-label="Nomor tiket"
                className="font-mono uppercase"
              />
              <Button type="submit" className="gap-2">
                <Search size={16} /> Lacak
              </Button>
            </form>
          </CardContent>
        </Card>
      </div>
    </section>
  );
}
