import React, { useEffect, useState } from 'react';
import { useApp } from '../../context/AppContext';
import StatusBadge from '../../components/common/StatusBadge';
import { ASSISTANCE_TYPES } from '../../data/desaConfig';
import { Button } from '../../components/ui/button';
import { Card, CardHeader, CardTitle, CardContent } from '../../components/ui/card';
import { Input } from '../../components/ui/input';
import { Label } from '../../components/ui/label';
import { Badge } from '../../components/ui/badge';
import { Progress } from '../../components/ui/progress';
import { 
  Table, 
  TableHeader, 
  TableBody, 
  TableHead, 
  TableRow, 
  TableCell 
} from '../../components/ui/table';
import { 
  ArrowLeft, 
  Plus, 
  Trash2, 
  Save,
  Search,
  Hammer,
  Building2,
  CheckCircle2
} from 'lucide-react';

export default function DesaProcurementView({ onBack }) {
  const { 
    applications, 
    updateProcurementProgress,
    showToast
  } = useApp();

  const [selectedTicketNumber, setSelectedTicketNumber] = useState(null);
  const [searchQuery, setSearchQuery] = useState('');

  const eligibleApplications = applications.filter(a => (
    ['FUNDING_APPROVED', 'PROCUREMENT'].includes(a.status)
  ));
  const filteredApplications = eligibleApplications.filter((item) => {
    const q = searchQuery.trim().toLowerCase();
    if (!q) return true;
    return [item.ticketNumber, item.beneficiaryName, item.dusun, item.assistanceType]
      .some((field) => String(field || '').toLowerCase().includes(q));
  });
  const app = selectedTicketNumber
    ? eligibleApplications.find(a => a.ticketNumber === selectedTicketNumber) || null
    : null;

  const initialMaterials = app?.procurement?.rabMaterials?.length > 0 
    ? app.procurement.rabMaterials 
    : ASSISTANCE_TYPES.RTLH.materialDefaults.map(m => ({
        item: m.item,
        qty: m.qty,
        unit: m.unit,
        price: m.pricePerUnit * m.qty
      }));

  const [rabList, setRabList] = useState(initialMaterials);
  const [progress, setProgress] = useState(app?.procurement?.progress ?? 0);
  const [contractor, setContractor] = useState(app?.procurement?.contractor || '');
  const [statusText, setStatusText] = useState(app?.procurement?.statusText || '');
  const photo50 = app?.photos?.progress50?.[0] || '';
  const photo100 = app?.photos?.progress100?.[0] || '';

  useEffect(() => {
    setRabList(app?.procurement?.rabMaterials?.length > 0
      ? app.procurement.rabMaterials
      : ASSISTANCE_TYPES.RTLH.materialDefaults.map(m => ({
          item: m.item,
          qty: m.qty,
          unit: m.unit,
          price: m.pricePerUnit * m.qty
        })));
    setProgress(app?.procurement?.progress ?? 0);
    setContractor(app?.procurement?.contractor || '');
    setStatusText(app?.procurement?.statusText || '');
  }, [app?.ticketNumber, app?.procurement]);

  const calculateTotalRAB = () => {
    return rabList.reduce((acc, curr) => acc + (Number(curr.price) || 0), 0);
  };

  const handleAddMaterial = () => {
    setRabList([
      ...rabList,
      { item: "Material Tambahan", qty: 1, unit: "unit", price: 150000 }
    ]);
  };

  const handleRemoveMaterial = (index) => {
    setRabList(rabList.filter((_, i) => i !== index));
  };

  const handleSaveProgress = async () => {
    if (!app) return;

    const data = {
      contractor,
      rabMaterials: rabList,
      totalCost: calculateTotalRAB(),
      progress: Number(progress),
      statusText
    };

    try {
      await updateProcurementProgress(app.ticketNumber, data);
      setSelectedTicketNumber(null);
    } catch (error) {
      showToast(error.message || 'Pembaruan pengadaan gagal disimpan ke server.', 'error');
    }
  };

  if (eligibleApplications.length === 0) {
    return (
      <Card className="p-8 text-center border-border/80">
        <CardContent>
          <p className="font-semibold text-foreground">Belum ada bantuan yang dapat dilaksanakan.</p>
          <p className="mt-2 text-sm text-muted-foreground">
            RAB dan progres baru tersedia setelah Admin Desa menyetujui bantuan dan menetapkan anggarannya. Pengajuan yang ditolak tidak ditampilkan pada tahap ini.
          </p>
          <Button onClick={onBack} variant="outline" size="sm" className="mt-3 font-bold">
            Kembali ke Ringkasan
          </Button>
        </CardContent>
      </Card>
    );
  }

  if (!app) {
    return (
      <div className="space-y-4 animate-in fade-in-0 duration-200 text-sm">
        <Card className="border-border/80 shadow-sm rounded-2xl">
          <CardHeader className="p-4 sm:p-5 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
            <div>
              <CardTitle className="text-base font-bold flex items-center gap-2">
                <Hammer size={18} className="text-emerald-700" />
                Daftar Tiket Pelaksanaan & RAB
              </CardTitle>
              <p className="mt-1 text-xs text-muted-foreground">
                Pilih nomor tiket untuk membuka form pengadaan RAB dan pembaruan progres fisik.
              </p>
            </div>
            <div className="relative w-full sm:w-72">
              <Search size={15} className="absolute left-3 top-1/2 -translate-y-1/2 text-muted-foreground" />
              <Input
                value={searchQuery}
                onChange={(e) => setSearchQuery(e.target.value)}
                placeholder="Cari nomor tiket / nama penerima..."
                className="pl-9 h-9 rounded-xl text-xs"
              />
            </div>
          </CardHeader>
          <CardContent className="p-0">
            {filteredApplications.length === 0 ? (
              <p className="p-8 text-center text-sm text-muted-foreground">
                Tidak ada tiket yang sesuai dengan pencarian.
              </p>
            ) : (
              <div className="overflow-x-auto">
                <Table>
                  <TableHeader>
                    <TableRow className="bg-muted/50 text-xs font-bold">
                      <TableHead>No. Tiket</TableHead>
                      <TableHead>Nama Penerima</TableHead>
                      <TableHead>Dusun</TableHead>
                      <TableHead>Jenis Bantuan</TableHead>
                      <TableHead>Progres</TableHead>
                      <TableHead>Status</TableHead>
                      <TableHead className="text-right">Aksi</TableHead>
                    </TableRow>
                  </TableHeader>
                  <TableBody>
                    {filteredApplications.map((item) => (
                      <TableRow
                        key={item.ticketNumber}
                        onClick={() => setSelectedTicketNumber(item.ticketNumber)}
                        className="cursor-pointer hover:bg-muted/40 transition-colors"
                      >
                        <TableCell className="font-mono font-bold text-xs">#{item.ticketNumber}</TableCell>
                        <TableCell className="font-medium">{item.beneficiaryName || '-'}</TableCell>
                        <TableCell className="text-xs text-muted-foreground">{item.dusun || '-'}</TableCell>
                        <TableCell className="text-xs font-semibold">{item.assistanceType || '-'}</TableCell>
                        <TableCell className="text-xs font-bold tabular-nums">
                          {item.procurement?.progress ?? 0}%
                        </TableCell>
                        <TableCell><StatusBadge status={item.status} size="sm" /></TableCell>
                        <TableCell className="text-right">
                          <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            onClick={(e) => {
                              e.stopPropagation();
                              setSelectedTicketNumber(item.ticketNumber);
                            }}
                            className="h-8 rounded-lg text-xs font-semibold"
                          >
                            Kelola RAB
                          </Button>
                        </TableCell>
                      </TableRow>
                    ))}
                  </TableBody>
                </Table>
              </div>
            )}
          </CardContent>
        </Card>
      </div>
    );
  }

  return (
    <div className="space-y-6 animate-in fade-in-0 duration-200 text-sm">
      
      {/* Header */}
      <Card className="border-border/80 shadow-sm rounded-2xl">
        <CardContent className="p-4 sm:p-5 flex items-center justify-between">
          <div className="flex items-center gap-3.5">
            <Button
              variant="outline"
              size="icon"
              onClick={() => setSelectedTicketNumber(null)}
              title="Kembali ke Daftar Tiket"
              className="h-9 w-9 rounded-xl border-border shadow-xs hover:bg-muted"
            >
              <ArrowLeft size={16} />
            </Button>
            <div>
              <div className="flex items-center gap-2">
                <Badge variant="outline" className="font-mono font-bold text-xs border-border bg-muted/40">
                  #{app.ticketNumber}
                </Badge>
                <StatusBadge status={app.status} size="sm" />
              </div>
              <h2 className="text-base sm:text-lg font-bold text-foreground mt-0.5">
                Pengadaan RAB & Pelaksanaan Pengerjaan Fisik
              </h2>
            </div>
          </div>

          <div className="flex items-center gap-2">
            <Button
              size="sm"
              onClick={handleSaveProgress}
              className="gap-2 font-bold shadow-xs text-xs sm:text-sm h-9 px-4 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white"
            >
              <Save size={15} />
              <span>Simpan Pembaruan Progres</span>
            </Button>
          </div>
        </CardContent>
      </Card>

      <div className="grid grid-cols-1 lg:grid-cols-12 gap-6">
        
        {/* Left: RAB Material Table */}
        <div className="lg:col-span-7 space-y-4">
          <Card className="border-border/80 shadow-xs overflow-hidden">
            <CardHeader className="p-4 border-b border-border/60 flex flex-row items-center justify-between">
              <div>
                <CardTitle className="text-xs font-bold text-foreground">
                  Rencana Anggaran Biaya (RAB) Rinci
                </CardTitle>
                <p className="text-[11px] text-muted-foreground">Material stimulan mitra toko bangunan desa</p>
              </div>

              <Button
                variant="outline"
                size="sm"
                onClick={handleAddMaterial}
                className="h-7 text-xs font-bold gap-1 border-border shadow-2xs"
              >
                <Plus size={12} />
                <span>Tambah Baris</span>
              </Button>
            </CardHeader>

            <div className="overflow-x-auto">
              <Table>
                <TableHeader>
                  <TableRow className="bg-muted/50">
                    <TableHead>Nama Komponen Material</TableHead>
                    <TableHead className="w-20">Volume</TableHead>
                    <TableHead className="w-20">Satuan</TableHead>
                    <TableHead className="w-32">Harga (Rp)</TableHead>
                    <TableHead className="w-10 text-center"></TableHead>
                  </TableRow>
                </TableHeader>

                <TableBody>
                  {rabList.map((item, idx) => (
                    <TableRow key={idx}>
                      <TableCell>
                        <Input
                          type="text"
                          value={item.item}
                          onChange={(e) => {
                            const updated = [...rabList];
                            updated[idx].item = e.target.value;
                            setRabList(updated);
                          }}
                          className="h-7 text-xs"
                        />
                      </TableCell>
                      <TableCell>
                        <Input
                          type="number"
                          value={item.qty}
                          onChange={(e) => {
                            const updated = [...rabList];
                            updated[idx].qty = Number(e.target.value);
                            setRabList(updated);
                          }}
                          className="h-7 text-xs font-mono"
                        />
                      </TableCell>
                      <TableCell>
                        <Input
                          type="text"
                          value={item.unit}
                          onChange={(e) => {
                            const updated = [...rabList];
                            updated[idx].unit = e.target.value;
                            setRabList(updated);
                          }}
                          className="h-7 text-xs"
                        />
                      </TableCell>
                      <TableCell>
                        <Input
                          type="number"
                          value={item.price}
                          onChange={(e) => {
                            const updated = [...rabList];
                            updated[idx].price = Number(e.target.value);
                            setRabList(updated);
                          }}
                          className="h-7 text-xs font-mono font-bold"
                        />
                      </TableCell>
                      <TableCell className="text-center">
                        <Button
                          variant="ghost"
                          size="icon"
                          onClick={() => handleRemoveMaterial(idx)}
                          className="h-7 w-7 text-muted-foreground hover:text-destructive"
                        >
                          <Trash2 size={13} />
                        </Button>
                      </TableCell>
                    </TableRow>
                  ))}
                </TableBody>
              </Table>
            </div>

            <div className="p-3.5 bg-muted/40 border-t border-border/60 flex items-center justify-between font-bold text-xs">
              <span className="text-foreground">Total Realisasi RAB:</span>
              <span className="font-mono text-sm text-primary dark:text-emerald-400">
                Rp {calculateTotalRAB().toLocaleString('id-ID')}
              </span>
            </div>
          </Card>
        </div>

        {/* Right: Progress Tracker & Execution */}
        <div className="lg:col-span-5 space-y-4">
          <Card className="border-border/80 shadow-xs">
            <CardHeader className="p-4 pb-2 border-b border-border/60">
              <span className="text-[10px] font-bold uppercase tracking-wider text-primary block">Pelaksanaan Lapangan</span>
              <CardTitle className="text-xs font-bold text-foreground">Progres Fisik & Pelaksana</CardTitle>
            </CardHeader>

            <CardContent className="p-4 space-y-4">
              
              <div className="space-y-1.5">
                <Label htmlFor="contractor">Pelaksana Pekerjaan / Vendor:</Label>
                <Input
                  id="contractor"
                  type="text"
                  value={contractor}
                  onChange={(e) => setContractor(e.target.value)}
                  placeholder="Belum ditentukan"
                />
              </div>

              <div className="space-y-2">
                <div className="flex justify-between font-bold">
                  <Label>Persentase Kemajuan Fisik:</Label>
                  <span className="font-mono text-primary dark:text-emerald-400 font-black text-sm">{progress}%</span>
                </div>

                <Progress value={progress} className="h-2 bg-muted" />

                <div className="flex justify-between gap-1.5 pt-1">
                  {[0, 25, 50, 75, 100].map((val) => (
                    <Button
                      key={val}
                      type="button"
                      variant={progress === val ? "default" : "outline"}
                      size="sm"
                      onClick={() => setProgress(val)}
                      className="h-6 text-[10px] px-2 font-mono flex-1 border-border"
                    >
                      {val}%
                    </Button>
                  ))}
                </div>
              </div>

              <div className="space-y-1.5">
                <Label htmlFor="statusText">Status Catatan Pengerjaan:</Label>
                <Input
                  id="statusText"
                  type="text"
                  value={statusText}
                  onChange={(e) => setStatusText(e.target.value)}
                  placeholder="Catatan pelaksanaan (opsional)"
                />
              </div>

              <div className="space-y-2 pt-2 border-t border-border/60">
                <Label>Dokumentasi Progres Lapangan:</Label>
                {photo50 || photo100 ? (
                  <div className="grid grid-cols-2 gap-2">
                    {photo50 && (
                      <div className="space-y-1">
                        <span className="text-[10px] text-muted-foreground block font-semibold">Foto 50%</span>
                        <div className="rounded-lg border border-border overflow-hidden aspect-video">
                          <img src={photo50} alt="Dokumentasi progres 50%" className="w-full h-full object-cover" />
                        </div>
                      </div>
                    )}
                    {photo100 && (
                      <div className="space-y-1">
                        <span className="text-[10px] text-muted-foreground block font-semibold">Foto 100% (Selesai)</span>
                        <div className="rounded-lg border border-border overflow-hidden aspect-video">
                          <img src={photo100} alt="Dokumentasi progres 100%" className="w-full h-full object-cover" />
                        </div>
                      </div>
                    )}
                  </div>
                ) : (
                  <p className="rounded-lg border border-dashed border-border p-3 text-xs text-muted-foreground">
                    Dokumentasi progres belum tersedia.
                  </p>
                )}
              </div>

            </CardContent>
          </Card>
        </div>

      </div>

    </div>
  );
}
