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
  super_admin: [['/admin', 'Salles', 'building']],
  gerant: [['/gerant', 'Gérant', 'chart-line'], ['/caisse', 'Caisse', 'cash-register'], ['/scan', 'Scan', 'qrcode'], ['/inscription', 'Inscription', 'user-plus'], ['/adherents', 'Adhérents', 'users']],
  caissier: [['/caisse', 'Caisse', 'cash-register'], ['/inscription', 'Inscription', 'user-plus'], ['/adherents', 'Adhérents', 'users']],
  controleur: [['/scan', 'Scan', 'qrcode']],
};

const TITRES = { '/admin': 'Salles clientes', '/scan': "Scan à l'entrée", '/caisse': 'Caisse', '/inscription': 'Inscription', '/gerant': 'Tableau du gérant', '/adherents': 'Adhérents' };

/** Icône Font Awesome décorative */
export const Ico = ({ n, b }) => <i className={`fa-${b ? 'brands' : 'solid'} fa-${n}`} aria-hidden="true" />;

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
  const titre = TITRES['/' + loc.pathname.split('/')[1]] || '';
  return (
    <Auth.Provider value={{ user }}>
      <div className={`shell${menu.length > 1 ? '' : ' seul'}`}>
        <aside className="side">
          <div className="logo"><Ico n="dumbbell" />SportRoom</div>
          <nav aria-label="Écrans">{menu.map(([to, l, i]) => <NavLink key={to} to={to}><Ico n={i} />{l}</NavLink>)}</nav>
          <button className="sortie" onClick={deconnexion}><Ico n="right-from-bracket" />Déconnexion</button>
        </aside>
        <div>
          <div className="mlogo"><Ico n="dumbbell" />SportRoom<button onClick={deconnexion} aria-label="Déconnexion"><Ico n="right-from-bracket" /></button></div>
          <header className="top">
            <div><h1>{titre}</h1><div className="salle">{user.salle?.nom || 'NT & Co'}</div></div>
            <span className="who"><Ico n="circle-user" />{user.name}, {libelleRole[user.role].toLowerCase()}</span>
          </header>
          <main>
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
        </div>
      </div>
    </Auth.Provider>
  );
}

const libelleRole = { super_admin: 'Super admin', gerant: 'Gérant', caissier: 'Caisse', controleur: 'Contrôleur' };
