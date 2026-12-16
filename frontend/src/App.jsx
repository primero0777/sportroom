import { createContext, useContext, useEffect, useState } from 'react';
import { Navigate, NavLink, Route, Routes, useLocation } from 'react-router-dom';
import { api, token } from './api';
import Login from './pages/Login';
import Inscription from './pages/Inscription';
import Caisse from './pages/Caisse';
import Scan from './pages/Scan';
import Gerant from './pages/Gerant';
import AutoInscription from './pages/AutoInscription';
import Admin from './pages/Admin';
import Adherents from './pages/Adherents';
import Fiche from './pages/Fiche';
import EspaceClient from './pages/EspaceClient';

const Auth = createContext(null);
export const useAuth = () => useContext(Auth);

// Écrans visibles selon le rôle (le gérant voit tout dans sa salle)
const MENUS = {
  super_admin: [['/admin', 'Salles']],
  gerant: [['/gerant', 'Gérant'], ['/caisse', 'Caisse'], ['/scan', 'Scan'], ['/inscription', 'Inscription'], ['/adherents', 'Adhérents']],
  caissier: [['/caisse', 'Caisse'], ['/inscription', 'Inscription'], ['/adherents', 'Adhérents']],
  controleur: [['/scan', 'Scan']],
};

export default function App() {
  const [user, setUser] = useState(null);
  const [pret, setPret] = useState(!token.get());
  const loc = useLocation();

  useEffect(() => {
    if (!token.get()) return;
    api('/moi').then(setUser).catch(() => token.set(null)).finally(() => setPret(true));
  }, []);

  const deconnexion = async () => { try { await api('/logout', { method: 'POST' }); } catch { /* hors ligne */ } token.set(null); setUser(null); };

  // Pages publiques : auto-inscription /s/:slug et espace adhérent /t/:token
  if (loc.pathname.startsWith('/s/') || loc.pathname.startsWith('/t/'))
    return <Routes><Route path="/s/:slug" element={<AutoInscription />} /><Route path="/t/:token" element={<EspaceClient />} /></Routes>;
  if (!pret) return null;
  if (!user) return <Login onLogin={(u) => setUser(u)} />;

  const menu = MENUS[user.role] || [];
  return (
    <Auth.Provider value={{ user }}>
      <header className="top"><div className="wrap">
        <div><b>{user.salle?.nom || 'NT & Co'}</b><small>{user.name} · {libelleRole[user.role]}</small></div>
        <button onClick={deconnexion} style={{ background: 'transparent', color: 'inherit', borderColor: '#555' }}>Déconnexion</button>
      </div></header>
      {menu.length > 1 && <nav className="tabs"><div className="wrap">{menu.map(([to, l]) => <NavLink key={to} to={to}>{l}</NavLink>)}</div></nav>}
      <main className="wrap">
        <Routes>
          <Route path="/admin" element={<Admin />} />
          <Route path="/scan" element={<Scan />} />
          <Route path="/caisse" element={<Caisse />} />
          <Route path="/inscription" element={<Inscription />} />
          <Route path="/gerant" element={<Gerant />} />
          <Route path="/adherents" element={<Adherents />} />
          <Route path="/adherents/:id" element={<Fiche />} />
          <Route path="*" element={<Navigate to={menu[0]?.[0] || '/'} replace />} />
        </Routes>
      </main>
    </Auth.Provider>
  );
}

const libelleRole = { super_admin: 'Super admin', gerant: 'Gérant', caissier: 'Caisse', controleur: 'Contrôle' };
