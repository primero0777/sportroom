import { useEffect, useState } from 'react';
import { api, date, fcfa } from '../api';
import { Ico } from '../App';

/** Espace NT & Co : salles clientes, essais, abonnements */
export default function Admin() {
  const [d, setD] = useState(null);
  const [f, setF] = useState({ nom: '', adresse: '', gerant_nom: '', gerant_telephone: '', gerant_password: '', jours_essai: 30, prix_saas_mensuel: 15000 });
  const [pro, setPro] = useState(null);
  const [msg, setMsg] = useState('');
  const charger = () => api('/admin/salles').then(setD);
  useEffect(() => { charger(); }, []);

  async function creer(e) {
    e.preventDefault(); setMsg('');
    try { await api('/admin/salles', { method: 'POST', body: f }); setMsg('Salle créée.'); charger(); } catch (x) { setMsg(x.message); }
  }
  async function prolonger(e) {
    e.preventDefault();
    await api(`/admin/salles/${pro.id}/prolonger`, { method: 'POST', body: { mois: Number(pro.mois), montant: Number(pro.montant), moyen: pro.moyen } });
    setPro(null); charger();
  }
  const champ = (k, l, p = {}) => <><label htmlFor={k}>{l}</label><input id={k} value={f[k]} onChange={(e) => setF({ ...f, [k]: e.target.value })} {...p} /></>;
  if (!d) return null;

  return (
    <>
      <div className="kpis">
        <div className="kpi"><Ico n="building" /><b>{d.salles.length}</b><span>Salles clientes</span></div>
        <div className="kpi"><Ico n="circle-check" /><b>{d.actives}</b><span>Actives</span></div>
        <div className="kpi"><Ico n="coins" /><b>{fcfa(d.revenu_mois)}</b><span>Encaissé ce mois</span></div>
      </div>
      <div className="grid">
        <div className="card">
          <h2><Ico n="building" />Salles</h2>
          <div className="scroll"><table><thead><tr><th>Salle</th><th>Adhérents</th><th>Abonnement</th><th></th></tr></thead>
            <tbody>{d.salles.map((s) => <tr key={s.id}><td>{s.nom}<br /><span className="hint">{fcfa(s.prix_saas_mensuel)}/mois</span></td><td>{s.adherents_count}</td>
              <td>{s.statut_saas}{s.saas_fin ? `, fin ${date(s.saas_fin)}` : ''}</td>
              <td><button className="main" onClick={() => setPro({ id: s.id, nom: s.nom, mois: 1, montant: s.prix_saas_mensuel, moyen: 'flooz' })}>Encaisser</button>
                {s.statut_saas === 'suspendu' ? <button onClick={() => api(`/admin/salles/${s.id}`, { method: 'PATCH', body: { statut_saas: 'actif' } }).then(charger)}>Réactiver</button>
                  : <button onClick={() => api(`/admin/salles/${s.id}`, { method: 'PATCH', body: { statut_saas: 'suspendu' } }).then(charger)}>Suspendre</button>}</td></tr>)}</tbody></table></div>
          {pro && <form onSubmit={prolonger} style={{ marginTop: 14 }}>
            <b>Abonnement de {pro.nom}</b>
            <div className="row"><div><label htmlFor="pm">Mois</label><input id="pm" inputMode="numeric" value={pro.mois} onChange={(e) => setPro({ ...pro, mois: e.target.value })} /></div>
              <div><label htmlFor="pa">Montant (F)</label><input id="pa" inputMode="numeric" value={pro.montant} onChange={(e) => setPro({ ...pro, montant: e.target.value })} /></div>
              <div><label htmlFor="po">Moyen</label><select id="po" value={pro.moyen} onChange={(e) => setPro({ ...pro, moyen: e.target.value })}><option value="flooz">Flooz</option><option value="tmoney">T-Money</option><option value="especes">Espèces</option></select></div></div>
            <button className="main" style={{ marginTop: 10 }}><Ico n="calendar-plus" />Enregistrer et prolonger</button></form>}
        </div>
        <form className="card" onSubmit={creer}>
          <h2><Ico n="plus" />Nouvelle salle</h2>
          {champ('nom', 'Nom de la salle', { required: true })}
          {champ('adresse', 'Adresse')}
          {champ('gerant_nom', 'Nom du gérant', { required: true })}
          {champ('gerant_telephone', 'Téléphone du gérant (identifiant)', { required: true, inputMode: 'tel' })}
          {champ('gerant_password', 'Mot de passe provisoire', { required: true, minLength: 6 })}
          <div className="row"><div>{champ('jours_essai', "Jours d'essai", { inputMode: 'numeric' })}</div><div>{champ('prix_saas_mensuel', 'Prix mensuel (F)', { inputMode: 'numeric' })}</div></div>
          <button className="main" style={{ width: '100%', marginTop: 14 }}><Ico n="plus" />Créer la salle</button>
          {msg && <p className="hint">{msg}</p>}
        </form>
      </div>
    </>
  );
}
