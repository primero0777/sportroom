import { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import { api, date } from '../api';
import { Ico } from '../App';

export default function Adherents() {
  const [q, setQ] = useState('');
  const [statut, setStatut] = useState('');
  const [liste, setListe] = useState([]);
  useEffect(() => {
    const t = setTimeout(() => api(`/adherents?q=${encodeURIComponent(q)}&statut=${statut}`).then(setListe).catch(() => {}), 250);
    return () => clearTimeout(t);
  }, [q, statut]);
  return (
    <div className="card">
      <h2><Ico n="users" />Adhérents</h2>
      <div className="row" style={{ marginTop: 10 }}>
        <input placeholder="Nom ou téléphone" value={q} onChange={(e) => setQ(e.target.value)} aria-label="Rechercher" />
        <select value={statut} onChange={(e) => setStatut(e.target.value)} aria-label="Statut"><option value="">Tous</option><option value="en_attente">En attente de validation</option><option value="valide">Validés</option></select>
      </div>
      <div style={{ display: 'grid', gap: 8, marginTop: 12 }}>
        {liste.map((a) => {
          const t = a.tickets?.[0];
          const actif = t && new Date(t.fin) > new Date();
          return (
            <Link key={a.id} to={`/adherents/${a.id}`} className="person" style={{ color: 'inherit', textDecoration: 'none', gridTemplateColumns: '56px minmax(0,1fr) auto', marginTop: 0 }}>
              <img src={a.photo_url} alt="" style={{ width: 56, height: 56 }} />
              <div><b>{a.nom}</b><br /><span className="hint">{a.telephone}{t ? ` · ${t.formule.nom} jusqu'au ${date(t.fin)}` : ''}</span></div>
              <span className="pill" style={{ background: a.statut === 'en_attente' ? 'var(--warn)' : actif ? 'var(--ok)' : 'var(--soft)' }}>
                <Ico n={a.statut === 'en_attente' ? 'hourglass-half' : actif ? 'check' : 'moon'} />{a.statut === 'en_attente' ? 'En attente' : actif ? 'Actif' : 'Inactif'}</span>
            </Link>);
        })}
      </div>
    </div>
  );
}
