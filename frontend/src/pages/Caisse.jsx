import { useEffect, useState } from 'react';
import { Link, useLocation } from 'react-router-dom';
import { api, date, fcfa } from '../api';
import { useAuth, Ico } from '../App';
import TicketCard from '../components/TicketCard';
import PaiementMobile from '../components/PaiementMobile';

export default function Caisse() {
  const { user } = useAuth();
  const salle = user.salle;
  const loc = useLocation();
  const [q, setQ] = useState('');
  const [resultats, setResultats] = useState([]);
  const [adh, setAdh] = useState(null);
  const [formules, setFormules] = useState([]);
  const [formuleId, setFormuleId] = useState('');
  const [moyen, setMoyen] = useState('especes');
  const [telMM, setTelMM] = useState('');
  const [remise, setRemise] = useState('');
  const [enDeuxFois, setEnDeuxFois] = useState(false);
  const [verse, setVerse] = useState('');
  const [res, setRes] = useState(null);
  const [attente, setAttente] = useState(null);
  const [jour, setJour] = useState(null);
  const [err, setErr] = useState('');
  const [envoi, setEnvoi] = useState(false);

  const chargerJour = () => api('/caisse/jour').then(setJour).catch(() => {});
  useEffect(() => {
    api('/formules').then((f) => { setFormules(f); setFormuleId(f[0]?.id ?? ''); });
    chargerJour();
    if (loc.state?.adherentId) choisir(loc.state.adherentId);
  }, []); // eslint-disable-line

  useEffect(() => {
    if (q.trim().length < 2 || adh?.nom === q) { setResultats([]); return; }
    const t = setTimeout(() => api('/adherents?q=' + encodeURIComponent(q)).then(setResultats).catch(() => {}), 250);
    return () => clearTimeout(t);
  }, [q]); // eslint-disable-line

  async function choisir(id) {
    setErr(''); setRes(null); setAttente(null); setResultats([]);
    const a = await api('/adherents/' + id);
    setAdh(a); setQ(a.nom); setTelMM(a.telephone);
  }

  async function encaisser() {
    setErr(''); setEnvoi(true); setRes(null);
    try {
      const r = await api('/paiements', { method: 'POST', body: {
        adherent_id: adh.id, formule_id: formuleId, moyen, remise: Number(remise || 0),
        montant_verse: enDeuxFois ? Number(verse || 0) : undefined,
        telephone_paiement: moyen === 'especes' ? undefined : telMM,
      } });
      if (r.versement.statut === 'en_attente') setAttente(r);
      else { setRes(r); chargerJour(); }
    } catch (x) { setErr(x.message); } finally { setEnvoi(false); }
  }

  const f = formules.find((x) => String(x.id) === String(formuleId));
  const total = f ? Math.max(0, f.prix - Number(remise || 0)) : 0;
  const remiseMax = f && user.role === 'caissier' ? Math.floor((f.prix * salle.remise_max_pourcent) / 100) : null;
  const actif = adh?.tickets?.find((t) => !t.annule && new Date(t.fin) > new Date());
  const soldeDu = adh?.paiements?.filter((p) => !p.annule_le && p.solde > 0) ?? [];

  return (
    <div className="grid">
      <div className="card">
        <h2><Ico n="cash-register" />Encaisser</h2>
        <label htmlFor="q">Adhérent (nom ou téléphone)</label>
        <input id="q" value={q} onChange={(e) => { setQ(e.target.value); setAdh(null); }} autoComplete="off" placeholder="Rechercher..." />
        {resultats.length > 0 && <div className="chips">{resultats.map((a) => (
          <button key={a.id} onClick={() => choisir(a.id)}>{a.nom} · {a.telephone}{a.statut === 'en_attente' ? ' · en attente' : ''}</button>))}</div>}
        {q.length >= 2 && !adh && resultats.length === 0 && <p className="hint">Aucun adhérent trouvé. <Link to="/inscription">Inscrire</Link></p>}

        {adh && (adh.statut === 'en_attente' ? (
          <div className="person pending"><img src={adh.photo_url} alt="" /><div><b>{adh.nom}</b>
            <p className="hint">Inscrit seul : comparez la photo avec la personne en face.</p>
            <button className="main" style={{ marginTop: 6 }} onClick={async () => setAdh({ ...adh, ...(await api(`/adherents/${adh.id}/valider`, { method: 'POST' })) })}>C'est bien lui</button></div></div>
        ) : (
          <div className="person"><img src={adh.photo_url} alt="" /><div><b>{adh.nom}</b>
            <p className="hint">{actif ? `En cours : ${actif.formule.nom} jusqu'au ${date(actif.fin)}` : 'Aucun abonnement en cours'}
              {soldeDu.length > 0 && <><br /><b style={{ color: 'var(--bad)' }}>Reste dû : {fcfa(soldeDu.reduce((s, p) => s + p.solde, 0))}</b></>}</p>
            <Link to={`/adherents/${adh.id}`}><Ico n="id-card" /> Voir la fiche</Link></div></div>
        ))}

        <label htmlFor="f">Formule</label>
        <select id="f" value={formuleId} onChange={(e) => setFormuleId(e.target.value)}>
          {formules.map((x) => <option key={x.id} value={x.id}>{x.nom} · {fcfa(x.prix)}</option>)}
        </select>
        <div className="row">
          <div><label htmlFor="r">Remise (F)</label><input id="r" inputMode="numeric" value={remise} onChange={(e) => setRemise(e.target.value.replace(/\D/g, ''))} placeholder="0" />
            {remiseMax != null && <p className="hint">Maximum caisse : {fcfa(remiseMax)}</p>}</div>
          <div><label htmlFor="m">Paiement</label>
            <select id="m" value={moyen} onChange={(e) => setMoyen(e.target.value)}>
              <option value="especes">Espèces</option><option value="flooz">Flooz</option><option value="tmoney">T-Money</option></select></div>
        </div>
        {moyen !== 'especes' && <><label htmlFor="tm">Numéro {moyen === 'flooz' ? 'Flooz' : 'T-Money'} du client</label>
          <input id="tm" inputMode="tel" value={telMM} onChange={(e) => setTelMM(e.target.value)} /></>}
        {salle.paiement_partiel && <label style={{ display: 'flex', gap: 8, alignItems: 'center' }}>
          <input type="checkbox" style={{ width: 22, minHeight: 22 }} checked={enDeuxFois} onChange={(e) => setEnDeuxFois(e.target.checked)} /> Paiement en plusieurs fois</label>}
        {enDeuxFois && <><label htmlFor="v">Versé aujourd'hui (F)</label><input id="v" inputMode="numeric" value={verse} onChange={(e) => setVerse(e.target.value.replace(/\D/g, ''))} />
          <p className="hint">Le reste ({fcfa(Math.max(0, total - Number(verse || 0)))}) est à payer sous {salle.delai_solde_jours} jours.</p></>}

        <div className="total">{fcfa(enDeuxFois ? Number(verse || 0) : total)}{Number(remise) > 0 && <small className="hint"> au lieu de {fcfa(f?.prix)}</small>}</div>
        <button className="main" style={{ width: '100%' }} disabled={!adh || adh.statut !== 'valide' || !f || envoi || !!attente || (enDeuxFois && !Number(verse))} onClick={encaisser}>
          <Ico n={moyen === 'especes' ? 'cash-register' : 'mobile-screen-button'} />{moyen === 'especes' ? 'Encaisser et générer le ticket' : 'Envoyer la demande de paiement'}</button>
        {attente && <PaiementMobile montant={attente.versement.montant} moyen={attente.versement.moyen} telephone={attente.versement.telephone_paiement}
          lire={() => api(`/versements/${attente.versement.id}`)}
          onFini={(s, r) => { setAttente(null); if (s === 'confirme') { setRes(r); chargerJour(); } else setErr('Paiement non abouti. Réessayez ou encaissez en espèces.'); }} />}
        {err && <p className="err">{err}</p>}
        {jour && <p className="hint" style={{ marginTop: 14 }}>Encaissé aujourd'hui : {fcfa(jour.total)} dont {fcfa(jour.especes)} en espèces</p>}
      </div>
      <div className="card">{res?.ticket
        ? <><TicketCard ticket={res.ticket} whatsapp={res.whatsapp} salle={salle.nom} />
          {res.solde > 0 && <p className="err" style={{ textAlign: 'center' }}>Reste à payer : {fcfa(res.solde)}</p>}</>
        : <><h2><Ico n="ticket" />Ticket</h2><p className="sub">Le ticket apparaît ici après le paiement.</p></>}</div>
    </div>
  );
}
