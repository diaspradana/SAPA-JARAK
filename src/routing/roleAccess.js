const PUBLIC_VIEWS = new Set([
  'home',
  'lacak'
]);

const ROLE_VIEWS = {
  public: new Set(['warga_dashboard', 'ajukan', 'lacak']),
  kasun: new Set(['kasun_dashboard', 'kasun_verifikasi', 'kasun_hasil']),
  admin: new Set(['desa_dashboard'])
};

export function canAccessView(view, role) {
  if (view === 'login' || view === 'register' || view === 'register_staff') return !role;
  if (view === 'home') return true;
  if (view === 'lacak') return !role || role === 'public';
  if (view === 'ajukan') return !role || role === 'public';
  if (PUBLIC_VIEWS.has(view)) return true;
  return Boolean(role && ROLE_VIEWS[role]?.has(view));
}

export function defaultViewForRole(role) {
  if (role === 'public') return 'warga_dashboard';
  if (role === 'kasun') return 'kasun_dashboard';
  if (role === 'admin') return 'desa_dashboard';
  return 'home';
}
