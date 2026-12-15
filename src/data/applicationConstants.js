export const APPLICATION_STATUSES = {
  SUBMITTED: { label: 'Diajukan', color: 'neutral' },
  SURVEYED: { label: 'Disurvei Kasun', color: 'info' },
  NEEDS_COMPLETION: { label: 'Perlu Dilengkapi', color: 'warning' },
  VERIFIED: { label: 'Diverifikasi Desa', color: 'success' },
  FORWARDED: { label: 'Diteruskan ke Dinas', color: 'success' },
  REJECTED: { label: 'Ditolak', color: 'destructive' }
};

export const ASSISTANCE_TYPES = {
  RTLH: { label: 'Rehabilitasi Rumah Tidak Layak Huni (RTLH)' },
  DISABILITAS: { label: 'Bantuan Disabilitas' }
};

export const SURVEY_RECOMMENDATIONS = {
  LAYAK_DITERUSKAN: 'Layak diteruskan',
  PERLU_DILENGKAPI: 'Perlu dilengkapi',
  TIDAK_LAYAK: 'Tidak layak'
};

export const DINAS_STATUSES = {
  NONE: 'Belum ada tanggapan',
  RECEIVED: 'Diterima',
  IN_PROCESS: 'Sedang diproses',
  APPROVED: 'Disetujui',
  REJECTED: 'Ditolak'
};

export const SERVES_TYPES = {
  RTLH: 'RTLH',
  DISABILITAS: 'Disabilitas',
  BOTH: 'RTLH & Disabilitas'
};

export const SURVEY_CRITERIA_TYPES = ['boolean', 'select', 'text'];
