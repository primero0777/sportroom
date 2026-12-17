import { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import { api, date, dateHeure, fcfa, heure, moyens } from '../api';
import Barres from '../components/Barres';
import { Ico } from '../App';

const ONGLETS = ['Aujourd\'hui', 'Statistiques', 'Relances', 'Ventes', 'Formules', 'Équipe', 'Réglages', 'Journal'];
const ICONES = ['sun', 'chart-column', 'bell', 'receipt', 'tags', 'people-group', 'sliders', 'list-ul'];
const Kpi = ({ i, v, l }) => <div className="kpi"><Ico n={i} /><b>{v}</b><span>{l}</span></div>;
const JOURS = ['Lun', 'Mar', 'Mer', 'Jeu', 'Ven', 'Sam', 'Dim'];

export default function Gerant() {
  const [onglet, setOnglet] = useState(0);
  return (
    <>
      <div className="tabs2" role="tablist">{ONGLETS.map((o, i) => <button key={o} aria-pressed={onglet === i} onClick={() => setOnglet(i)}><Ico n={ICONES[i]} />{o}</button>)}</div>
      {[<Jour key="j" />, <Stats key="s" />, <Relances key="r" />, <Ventes key="v" />, <Formules key="f" />, <Equipe key="e" />, <Reglages key="g" />, <Journal key="l" />][onglet]}
    </>
  );
}

function Jour() {
  const [t, setT] = useState(null);
  const [declare, setDeclare] = useState({});
  const charger = () => api('/gerant/tableau').then(setT);
  useEffect(() => { charger(); }, []);
  if (!t) return <p className="sub">Chargement...</p>;
  return (
    <>
      <div className="kpis">
        <Kpi i="coins" v={fcfa(t.recettes)} l="Recettes du jour" />
        <Kpi i="door-open" v={t.entrees} l={`Entrées, dont ${t.refus} refus et ${t.alertes_acceptees} après alerte`} />
        <Kpi i="user-check" v={t.invites} l="Invités" />
        <Kpi i="bell" v={t.a_renouveler} l="À renouveler sous 3 jours" />
      </div>
      <div className="grid">
        <div className="card">
          <h2><Ico n="vault" />Clôture de caisse</h2>
          <p className="sub">Espèces attendues par employé. Mobile Money : déjà sur le compte PayGate.</p>
          {Object.entries(t.par_moyen).map(([m, v]) => <p key={m} style={{ margin: '6px 0 0' }}>{moyens[m]} : <b>{fcfa(v)}</b></p>)}
          {t.caisse.length === 0 && <p className="hint">Aucun encaissement en espèces aujourd'hui.</p>}
          {t.caisse.map((c) => (
            <div key={c.employe_id} style={{ borderTop: '1px solid var(--line)', paddingTop: 10, marginTop: 10 }}>
              <b>{c.nom}</b> : attendu <b>{fcfa(c.especes_attendues)}</b>
              {c.cloture ? <p style={{ fontSize: 20, fontWeight: 700, color: c.cloture.ecart === 0 ? 'var(--ok)' : 'var(--bad)', margin: '6px 0 0' }}>
                {c.cloture.ecart === 0 ? 'Caisse juste' : (c.cloture.ecart < 0 ? 'Manque ' : 'Surplus ') + fcfa(Math.abs(c.cloture.ecart))}</p>
                : <div className="row" style={{ marginTop: 8 }}><input inputMode="numeric" aria-label="Montant compté" placeholder="Montant compté" value={declare[c.employe_id] || ''} onChange={(e) => setDeclare({ ...declare, [c.employe_id]: e.target.value.replace(/\D/g, '') })} />
                  <button className="main" onClick={async () => { await api('/gerant/cloture', { method: 'POST', body: { employe_id: c.employe_id, montant_declare: Number(declare[c.employe_id] || 0) } }); charger(); }}>Clôturer</button></div>}
            </div>))}
        </div>
        <div className="card">
          <h2><Ico n="moon" />Résumé du soir</h2>
          <pre style={{ whiteSpace: 'pre-wrap', font: 'inherit', background: 'var(--fill)', padding: 12, borderRadius: 10 }}>{t.resume.texte}</pre>
          {t.resume.lien ? <a href={t.resume.lien} target="_blank" rel="noreferrer"><button className="main" style={{ width: '100%' }}><Ico n="whatsapp" b />M'envoyer sur WhatsApp</button></a>
            : <p className="hint">Renseignez votre numéro WhatsApp dans Réglages pour le recevoir.</p>}
        </div>
        <div className="card">
          <h2><Ico n="hourglass-half" />Soldes à encaisser</h2>
          <p className="sub">Paiements en plusieurs fois pas encore finis.</p>
          {t.soldes_dus.length === 0 ? <p className="hint">Aucun.</p> : <table><tbody>{t.soldes_dus.map((s) => <tr key={s.paiement_id}>
            <td><Link to={`/adherents/${s.adherent.id}`}>{s.adherent.nom}</Link></td><td><b>{fcfa(s.solde)}</b></td>
            <td style={{ color: new Date(s.limite) < new Date() ? 'var(--bad)' : 'inherit' }}>avant le {date(s.limite)}</td></tr>)}</tbody></table>}
        </div>
      </div>
    </>
  );
}

function Stats() {
  const [jours, setJours] = useState(30);
  const [s, setS] = useState(null);
  useEffect(() => { api('/gerant/stats?jours=' + jours).then(setS); }, [jours]);
  if (!s) return <p className="sub">Chargement...</p>;
  const heures = s.par_heure.map((v, h) => ({ label: `${h} h`, valeur: v })).filter((x, h) => h >= 5 && h <= 22);
  const pointe = heures.reduce((a, b) => (b.valeur > a.valeur ? b : a), heures[0]);
  const taux = s.renouvellement.finis ? Math.round((100 * s.renouvellement.renouveles) / s.renouvellement.finis) : null;
  const recettes = Object.entries(s.recettes);
  return (
    <>
      <div className="row" style={{ marginBottom: 14 }}>{[7, 30, 90].map((j) => <button key={j} className={j === jours ? 'main' : ''} onClick={() => setJours(j)}><Ico n="calendar" />{j} jours</button>)}</div>
      <div className="kpis">
        <Kpi i="door-open" v={s.entrees} l={`Entrées sur ${s.jours} jours`} />
        <Kpi i="clock" v={pointe?.valeur ? pointe.label : '-'} l="Heure de pointe" />
        <Kpi i="rotate" v={taux == null ? '-' : taux + ' %'} l={`Renouvellement, ${s.renouvellement.renouveles} sur ${s.renouvellement.finis}`} />
        <Kpi i="user-plus" v={s.nouveaux} l={`Nouveaux inscrits, dont ${s.parrainages} parrainés`} />
      </div>
      <div className="grid">
        <div className="card"><h2><Ico n="clock" />Entrées par heure</h2><p className="sub">Pour placer le personnel aux heures de pointe.</p><div style={{ marginTop: 12 }}><Barres donnees={heures} accent /></div></div>
        <div className="card"><h2><Ico n="calendar-week" />Entrées par jour</h2><div style={{ marginTop: 12 }}><Barres donnees={s.par_jour.map((v, i) => ({ label: JOURS[i], valeur: v }))} accent /></div>
          <h2 style={{ marginTop: 24 }}><Ico n="coins" />Recettes par jour</h2>
          <div style={{ marginTop: 12 }}><Barres donnees={recettes.slice(-14).map(([j, v]) => ({ label: j.slice(8, 10) + '/' + j.slice(5, 7), valeur: Number(v) }))} format={fcfa} /></div></div>
        <div className="card"><h2><Ico n="user-clock" />Abonnés absents depuis 10 jours</h2><p className="sub">Ils paient mais ne viennent plus : un message peut les retenir.</p>
          {s.inactifs.length === 0 ? <p className="hint">Personne.</p> : <table><tbody>{s.inactifs.map((x, i) => <tr key={i}>
            <td><Link to={`/adherents/${x.adherent.id}`}>{x.adherent.nom}</Link><br /><span className="hint">{x.formule}, fin {date(x.fin)}</span></td>
            <td><a href={x.lien} target="_blank" rel="noreferrer"><Ico n="whatsapp" b /> Message</a></td></tr>)}</tbody></table>}</div>
      </div>
    </>
  );
}

function Relances() {
  const [l, setL] = useState(null);
  const charger = () => api('/gerant/relances').then(setL);
  useEffect(() => { charger(); }, []);
  if (!l) return <p className="sub">Chargement...</p>;
  return (
    <div className="card">
      <h2><Ico n="bell" />Relances de renouvellement</h2>
      <p className="sub">Abonnements qui finissent sous 2 jours ou finis depuis moins de 5 jours. Si l'API WhatsApp est configurée, l'envoi est automatique chaque matin.</p>
      {l.length === 0 && <p className="hint">Personne à relancer.</p>}
      <div className="scroll"><table><tbody>{l.map((r) => <tr key={r.ticket_id}>
        <td><Link to={`/adherents/${r.adherent.id}`}>{r.adherent.nom}</Link><br /><span className="hint">{r.formule} · {r.type === 'avant_fin' ? 'finit le' : 'fini le'} {date(r.fin)}</span></td>
        <td>{r.deja_relance ? <span className="hint">Relancé</span>
          : <a href={r.lien} target="_blank" rel="noreferrer" onClick={() => api(`/gerant/relances/${r.ticket_id}`, { method: 'POST' }).then(charger)}><button className="main"><Ico n="paper-plane" />Relancer</button></a>}</td></tr>)}</tbody></table></div>
    </div>
  );
}

function Ventes() {
  const [jour, setJour] = useState(new Date().toLocaleDateString('sv'));
  const [l, setL] = useState([]);
  const [inv, setInv] = useState([]);
  useEffect(() => { api('/gerant/paiements?jour=' + jour).then(setL); api('/gerant/invites?jour=' + jour).then(setInv); }, [jour]);
  return (
    <div className="grid">
      <div className="card">
        <h2><Ico n="receipt" />Ventes</h2>
        <label htmlFor="vj">Jour</label><input id="vj" type="date" value={jour} onChange={(e) => setJour(e.target.value)} />
        <div className="scroll"><table><thead><tr><th>Heure</th><th>Adhérent</th><th>Formule</th><th>Montant</th><th>Par</th></tr></thead><tbody>
          {l.map((p) => <tr key={p.id} style={{ opacity: p.annule_le ? 0.5 : 1 }}><td>{heure(p.created_at)}</td>
            <td><Link to={`/adherents/${p.adherent.id}`}>{p.adherent.nom}</Link></td><td>{p.formule.nom}{p.origine !== 'caisse' ? ` (${p.origine})` : ''}</td>
            <td>{fcfa(p.montant)}{p.remise > 0 && <span className="hint"> remise {fcfa(p.remise)}</span>}{p.solde > 0 && <span style={{ color: 'var(--bad)' }}> reste {fcfa(p.solde)}</span>}{p.annule_le && ' annulé'}</td>
            <td className="hint">{p.vendeur?.name || 'Client'}</td></tr>)}
        </tbody></table></div>
        <p className="hint">Pour annuler ou rembourser une vente, ouvrez la fiche de l'adhérent.</p>
      </div>
      <div className="card"><h2><Ico n="user-check" />Entrées invités (30 jours)</h2>
        {inv.length === 0 ? <p className="hint">Aucune.</p> : <table><tbody>{inv.map((i) => <tr key={i.id}><td>{dateHeure(i.created_at)}</td><td>{i.nom}</td><td>{i.motif}</td><td className="hint">{i.employe?.name}</td></tr>)}</tbody></table>}</div>
    </div>
  );
}

const vide = { nom: '', type: 'mois', prix: '', nb_seances: 10, une_entree_par_jour: false, cours_debut: '' };
function Formules() {
  const [l, setL] = useState([]);
  const [nf, setNf] = useState(vide);
  const [msg, setMsg] = useState('');
  const charger = () => api('/formules').then(setL);
  useEffect(() => { charger(); }, []);
  async function ajouter(e) {
    e.preventDefault(); setMsg('');
    const body = { ...nf, prix: Number(nf.prix) };
    if (body.type !== 'carnet') delete body.nb_seances;
    if (body.type !== 'cours') delete body.cours_debut;
    try { await api('/formules', { method: 'POST', body }); setNf(vide); charger(); } catch (x) { setMsg(x.message); }
  }
  return (
    <div className="grid">
      <div className="card"><h2><Ico n="tags" />Formules en vente</h2>
        <table><tbody>{l.map((f) => <tr key={f.id}><td>{f.nom}</td><td>{fcfa(f.prix)}</td>
          <td>{f.type === 'carnet' ? `${f.nb_seances} séances` : ['seance', 'cours'].includes(f.type) ? '1 entrée' : f.une_entree_par_jour ? '1 entrée par jour' : 'Entrées illimitées'}</td>
          <td><button onClick={() => api(`/formules/${f.id}`, { method: 'PATCH', body: { active: false } }).then(charger)}>Retirer</button></td></tr>)}</tbody></table></div>
      <form className="card" onSubmit={ajouter}>
        <h2><Ico n="plus" />Nouvelle formule</h2>
        <label htmlFor="fn">Nom</label><input id="fn" placeholder="ex. Mois étudiant" value={nf.nom} onChange={(e) => setNf({ ...nf, nom: e.target.value })} required />
        <div className="row">
          <div><label htmlFor="ft">Type</label><select id="ft" value={nf.type} onChange={(e) => setNf({ ...nf, type: e.target.value })}>
            <option value="seance">Séance</option><option value="carnet">Carnet</option><option value="semaine">Semaine</option><option value="mois">Mois</option><option value="cours">Cours spécial</option></select></div>
          <div><label htmlFor="fp">Prix (F)</label><input id="fp" inputMode="numeric" value={nf.prix} onChange={(e) => setNf({ ...nf, prix: e.target.value.replace(/\D/g, '') })} required /></div>
        </div>
        {nf.type === 'carnet' && <><label htmlFor="fs">Nombre de séances</label><input id="fs" inputMode="numeric" value={nf.nb_seances} onChange={(e) => setNf({ ...nf, nb_seances: e.target.value })} /></>}
        {nf.type === 'cours' && <><label htmlFor="fc">Date et heure du cours</label><input id="fc" type="datetime-local" value={nf.cours_debut} onChange={(e) => setNf({ ...nf, cours_debut: e.target.value })} /></>}
        {['semaine', 'mois'].includes(nf.type) && <label style={{ display: 'flex', gap: 8, alignItems: 'center' }}><input type="checkbox" style={{ width: 22, minHeight: 22 }} checked={nf.une_entree_par_jour} onChange={(e) => setNf({ ...nf, une_entree_par_jour: e.target.checked })} /> Limiter à 1 entrée par jour</label>}
        <button className="main" style={{ width: '100%', marginTop: 12 }}><Ico n="plus" />Ajouter la formule</button>
        {msg && <p className="err">{msg}</p>}
      </form>
    </div>
  );
}

function Equipe() {
  const [l, setL] = useState([]);
  const [emp, setEmp] = useState({ name: '', telephone: '', role: 'caissier', password: '' });
  const [msg, setMsg] = useState('');
  const charger = () => api('/employes').then(setL);
  useEffect(() => { charger(); }, []);
  async function ajouter(e) {
    e.preventDefault(); setMsg('');
    try { await api('/employes', { method: 'POST', body: emp }); setEmp({ name: '', telephone: '', role: 'caissier', password: '' }); charger(); } catch (x) { setMsg(x.message); }
  }
  return (
    <div className="grid">
      <div className="card"><h2><Ico n="people-group" />Équipe</h2>
        <table><tbody>{l.map((u) => <tr key={u.id} style={{ opacity: u.actif ? 1 : 0.5 }}><td>{u.name}</td><td>{u.role}</td><td>{u.telephone}</td>
          <td>{u.role !== 'gerant' && <button onClick={() => api(`/employes/${u.id}`, { method: 'PATCH', body: { actif: !u.actif } }).then(charger)}><Ico n={u.actif ? 'user-slash' : 'user'} />{u.actif ? 'Désactiver' : 'Réactiver'}</button>}</td></tr>)}</tbody></table></div>
      <form className="card" onSubmit={ajouter}>
        <h2><Ico n="user-plus" />Ajouter un employé</h2>
        <label htmlFor="en">Nom</label><input id="en" value={emp.name} onChange={(e) => setEmp({ ...emp, name: e.target.value })} required />
        <label htmlFor="et">Téléphone (identifiant)</label><input id="et" inputMode="tel" value={emp.telephone} onChange={(e) => setEmp({ ...emp, telephone: e.target.value })} required />
        <div className="row"><div><label htmlFor="er">Rôle</label><select id="er" value={emp.role} onChange={(e) => setEmp({ ...emp, role: e.target.value })}><option value="caissier">Caissier</option><option value="controleur">Contrôleur</option></select></div>
          <div><label htmlFor="ep">Mot de passe</label><input id="ep" value={emp.password} onChange={(e) => setEmp({ ...emp, password: e.target.value })} required minLength={6} /></div></div>
        <button className="main" style={{ width: '100%', marginTop: 12 }}><Ico n="user-plus" />Ajouter</button>
        {msg && <p className="err">{msg}</p>}
      </form>
    </div>
  );
}

function Reglages() {
  const [s, setS] = useState(null);
  const [msg, setMsg] = useState('');
  useEffect(() => { api('/gerant/reglages').then(setS); }, []);
  if (!s) return <p className="sub">Chargement...</p>;
  const champ = (k, l, aide) => <><label htmlFor={k}>{l}</label><input id={k} inputMode="numeric" value={s[k] ?? ''} onChange={(e) => setS({ ...s, [k]: e.target.value.replace(/\D/g, '') })} />{aide && <p className="hint">{aide}</p>}</>;
  const coche = (k, l) => <label style={{ display: 'flex', gap: 8, alignItems: 'center' }}><input type="checkbox" style={{ width: 22, minHeight: 22 }} checked={!!s[k]} onChange={(e) => setS({ ...s, [k]: e.target.checked })} /> {l}</label>;
  async function enregistrer(e) {
    e.preventDefault(); setMsg('');
    const body = { nom: s.nom, adresse: s.adresse, whatsapp_gerant: s.whatsapp_gerant, paiement_partiel: s.paiement_partiel, parrainage_actif: s.parrainage_actif, resume_soir: s.resume_soir, relances_auto: s.relances_auto };
    for (const k of ['delai_alerte_minutes', 'remise_max_pourcent', 'delai_solde_jours']) body[k] = Number(s[k]);
    try { await api('/gerant/reglages', { method: 'PATCH', body }); setMsg('Réglages enregistrés.'); } catch (x) { setMsg(x.message); }
  }
  return (
    <form className="card" onSubmit={enregistrer} style={{ maxWidth: 640 }}>
      <h2><Ico n="sliders" />Réglages de la salle</h2>
      <label htmlFor="sn">Nom</label><input id="sn" value={s.nom} onChange={(e) => setS({ ...s, nom: e.target.value })} />
      <label htmlFor="sa">Adresse</label><input id="sa" value={s.adresse || ''} onChange={(e) => setS({ ...s, adresse: e.target.value })} />
      <label htmlFor="sw">Votre WhatsApp (résumé du soir)</label><input id="sw" inputMode="tel" value={s.whatsapp_gerant || ''} onChange={(e) => setS({ ...s, whatsapp_gerant: e.target.value })} />
      {champ('delai_alerte_minutes', 'Alerte si un ticket est scanné deux fois en moins de (minutes)')}
      {champ('remise_max_pourcent', 'Remise maximum du caissier (%)', 'Au-delà, seul le gérant peut accorder la remise.')}
      {coche('paiement_partiel', 'Autoriser le paiement en plusieurs fois')}
      {champ('delai_solde_jours', 'Délai pour finir de payer (jours)', 'Après ce délai, le ticket passe au rouge.')}
      {coche('parrainage_actif', 'Parrainage : une séance offerte au parrain au premier achat du filleul')}
      {coche('resume_soir', 'Résumé du soir sur WhatsApp')}
      {coche('relances_auto', 'Relances automatiques avant la fin des abonnements')}
      <button className="main" style={{ width: '100%', marginTop: 16 }}><Ico n="floppy-disk" />Enregistrer</button>
      {msg && <p className="hint">{msg}</p>}
      <p className="hint" style={{ marginTop: 16 }}>Abonnement au logiciel : {s.statut_saas}{s.saas_fin ? `, jusqu'au ${date(s.saas_fin)}` : ''}</p>
    </form>
  );
}

function Journal() {
  const [jour, setJour] = useState(new Date().toLocaleDateString('sv'));
  const [l, setL] = useState([]);
  useEffect(() => { api('/gerant/journal?jour=' + jour).then(setL); }, [jour]);
  return (
    <div className="card">
      <h2><Ico n="list-ul" />Journal</h2>
      <p className="sub">Chaque action est tracée au nom de l'employé.</p>
      <label htmlFor="jj">Jour</label><input id="jj" type="date" value={jour} onChange={(e) => setJour(e.target.value)} style={{ maxWidth: 220 }} />
      <div className="scroll"><table><thead><tr><th>Heure</th><th>Qui</th><th>Action</th></tr></thead>
        <tbody>{l.map((j) => <tr key={j.id}><td>{heure(j.created_at)}</td><td>{j.user?.name || 'Client'}</td><td>{j.details}</td></tr>)}</tbody></table></div>
    </div>
  );
}
