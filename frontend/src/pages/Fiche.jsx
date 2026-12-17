import { useEffect, useState } from 'react';
import { Link, useParams } from 'react-router-dom';
import { api, date, dateHeure, fcfa, moyens } from '../api';
import { useAuth, Ico } from '../App';
import PhotoCapture from '../components/PhotoCapture';
import PaiementMobile from '../components/PaiementMobile';
import TicketCard from '../components/TicketCard';

const resultats = { accepte: ['Entrée', 'var(--ok)'], accepte_manuellement: ['Après alerte', 'var(--warn)'], refuse: ['Refus', 'var(--bad)'] };

/** Fiche adhérent : historique, solde, gel, annulation, reprise de photo, carte */
export default function Fiche() {
  const { id } = useParams();
  const { user } = useAuth();
  const gerant = user.role === 'gerant';
  const [a, setA] = useState(null);
  const [photo, setPhoto] = useState(null);
  const [modePhoto, setModePhoto] = useState(false);
  const [verser, setVerser] = useState(null);
  const [attente, setAttente] = useState(null);
  const [ticketVu, setTicketVu] = useState(null);
  const [msg, setMsg] = useState('');
  const [gel, setGel] = useState(null);
  const [annul, setAnnul] = useState(null);
  const charger = () => api('/adherents/' + id).then(setA);
  useEffect(() => { charger(); }, [id]); // eslint-disable-line

  async function action(fn, ok) {
    setMsg('');
    try { await fn(); setMsg(ok); charger(); } catch (x) { setMsg(x.message); }
  }
  async function envoyerPhoto() {
    const fd = new FormData(); fd.append('photo', photo, 'photo.jpg');
    await action(() => api(`/adherents/${id}/photo`, { method: 'POST', body: fd }), 'Photo mise à jour.');
    setModePhoto(false);
  }
  async function payerSolde(e) {
    e.preventDefault();
    setMsg('');
    try {
      const r = await api(`/paiements/${verser.id}/versements`, { method: 'POST', body: { montant: Number(verser.montant), moyen: verser.moyen, telephone_paiement: verser.moyen === 'especes' ? undefined : a.telephone } });
      if (r.versement.statut === 'en_attente') setAttente(r); else { setVerser(null); setMsg('Versement enregistré.'); charger(); }
    } catch (x) { setMsg(x.message); }
  }

  if (!a) return <p className="sub">Chargement...</p>;
  const lienWa = `https://wa.me/228${a.telephone.slice(-8)}?text=${encodeURIComponent(`Bonjour ${a.nom.split(' ')[0]}, voici votre espace : ${a.lien_client}`)}`;

  return (
    <>
      <div className="person" style={{ gridTemplateColumns: '120px minmax(0,1fr)', marginTop: 0, marginBottom: 20 }}>
        <img src={a.photo_url} alt="" style={{ width: 120, height: 120 }} />
        <div><h1 style={{ fontSize: 28 }}>{a.nom}</h1>
          <p className="hint">{a.telephone} · inscrit le {date(a.created_at)} · {a.statut === 'valide' ? 'photo validée' : 'en attente de validation'}
            {a.parrain && <> · parrainé par {a.parrain.nom}</>}{a.filleuls_count > 0 && <> · {a.filleuls_count} filleul(s)</>}</p>
          <div className="row" style={{ marginTop: 8 }}>
            <Link to="/caisse" state={{ adherentId: a.id }}><button className="main"><Ico n="cash-register" />Nouvelle vente</button></Link>
            <a href={lienWa} target="_blank" rel="noreferrer"><button><Ico n="paper-plane" />Envoyer son espace</button></a>
            <button onClick={() => setModePhoto(!modePhoto)}>Reprendre la photo</button>
          </div>
        </div>
      </div>
      {modePhoto && <div className="card" style={{ marginBottom: 20 }}><PhotoCapture onPhoto={setPhoto} />
        <button className="main" disabled={!photo} onClick={envoyerPhoto} style={{ marginTop: 10 }}><Ico n="floppy-disk" />Enregistrer la photo</button></div>}
      {msg && <p className="hint" style={{ fontWeight: 600 }}>{msg}</p>}

      <div className="grid">
        <div className="card">
          <h2><Ico n="ticket" />Tickets</h2>
          <div className="scroll"><table><thead><tr><th>Formule</th><th>Fin</th><th>État</th><th></th></tr></thead><tbody>
            {a.tickets.map((t) => {
              const actif = !t.annule && new Date(t.fin) > new Date();
              return <tr key={t.id}><td>{t.formule.nom}{t.seances_restantes != null ? ` (${t.seances_restantes} séances)` : ''}<br /><span className="hint">{t.code}{t.jours_geles ? ` · gelé ${t.jours_geles} j` : ''}</span></td>
                <td>{date(t.fin)}</td><td>{t.annule ? 'Annulé' : actif ? 'Actif' : 'Fini'}</td>
                <td><button onClick={() => setTicketVu(t)}><Ico n="eye" />Voir</button>
                  {gerant && actif && ['semaine', 'mois'].includes(t.formule.type) && <button onClick={() => setGel({ id: t.id, jours: '7', motif: '' })}>Geler</button>}</td></tr>;
            })}</tbody></table></div>
          {gel && <form style={{ marginTop: 12 }} onSubmit={(e) => { e.preventDefault(); action(() => api(`/tickets/${gel.id}/geler`, { method: 'POST', body: { jours: Number(gel.jours), motif: gel.motif } }), `Abonnement gelé ${gel.jours} jours.`); setGel(null); }}>
            <div className="row"><div><label htmlFor="gj">Jours de gel</label><input id="gj" inputMode="numeric" value={gel.jours} onChange={(e) => setGel({ ...gel, jours: e.target.value.replace(/\D/g, '') })} /></div>
              <div><label htmlFor="gm">Motif</label><input id="gm" placeholder="Maladie, voyage..." value={gel.motif} onChange={(e) => setGel({ ...gel, motif: e.target.value })} /></div></div>
            <div className="row" style={{ marginTop: 10 }}><button className="main"><Ico n="snowflake" />Geler l'abonnement</button><button type="button" onClick={() => setGel(null)}>Fermer</button></div></form>}
          {ticketVu && <div style={{ marginTop: 14 }}><TicketCard ticket={{ ...ticketVu, adherent: a }} salle={user.salle?.nom} /></div>}
        </div>

        <div className="card">
          <h2><Ico n="receipt" />Paiements</h2>
          <div className="scroll"><table><thead><tr><th>Date</th><th>Formule</th><th>Montant</th><th>Reste</th><th></th></tr></thead><tbody>
            {a.paiements.map((p) => <tr key={p.id} style={{ opacity: p.annule_le ? 0.5 : 1 }}>
              <td>{date(p.created_at)}</td><td>{p.formule.nom}<br /><span className="hint">{p.versements.map((v) => `${fcfa(v.montant)} ${moyens[v.moyen]}${v.statut !== 'confirme' ? ` (${v.statut})` : ''}`).join(', ')}</span></td>
              <td>{fcfa(p.montant)}{p.remise > 0 && <><br /><span className="hint">remise {fcfa(p.remise)}</span></>}</td>
              <td>{p.annule_le ? 'Annulé' : p.solde > 0 ? <b style={{ color: 'var(--bad)' }}>{fcfa(p.solde)}</b> : 'Soldé'}</td>
              <td>{!p.annule_le && p.solde > 0 && <button onClick={() => setVerser({ id: p.id, montant: String(p.solde), moyen: 'especes' })}>Encaisser</button>}
                {gerant && !p.annule_le && p.montant > 0 && <button onClick={() => setAnnul({ id: p.id, motif: '' })}>Annuler</button>}</td></tr>)}
          </tbody></table></div>
          {annul && <form style={{ marginTop: 12 }} onSubmit={(e) => { e.preventDefault(); action(() => api(`/paiements/${annul.id}/annuler`, { method: 'POST', body: { motif: annul.motif } }), 'Vente annulée, ticket désactivé.'); setAnnul(null); }}>
            <label htmlFor="am">Motif de l'annulation ou du remboursement</label><input id="am" required value={annul.motif} onChange={(e) => setAnnul({ ...annul, motif: e.target.value })} />
            <div className="row" style={{ marginTop: 10 }}><button className="main"><Ico n="rotate-left" />Confirmer l'annulation</button><button type="button" onClick={() => setAnnul(null)}>Fermer</button></div></form>}
          {verser && <form onSubmit={payerSolde} style={{ marginTop: 12 }}>
            <div className="row"><div><label htmlFor="vm">Montant</label><input id="vm" inputMode="numeric" value={verser.montant} onChange={(e) => setVerser({ ...verser, montant: e.target.value.replace(/\D/g, '') })} /></div>
              <div><label htmlFor="vmo">Moyen</label><select id="vmo" value={verser.moyen} onChange={(e) => setVerser({ ...verser, moyen: e.target.value })}><option value="especes">Espèces</option><option value="flooz">Flooz</option><option value="tmoney">T-Money</option></select></div></div>
            <button className="main" style={{ width: '100%', marginTop: 10 }} disabled={!!attente}><Ico n="coins" />Encaisser le solde</button></form>}
          {attente && <PaiementMobile montant={attente.versement.montant} moyen={attente.versement.moyen} telephone={attente.versement.telephone_paiement}
            lire={() => api(`/versements/${attente.versement.id}`)} onFini={() => { setAttente(null); setVerser(null); charger(); }} />}
        </div>

        <div className="card">
          <h2><Ico n="door-open" />Présences</h2>
          <p className="sub">Utile en cas de litige : chaque passage, à la minute.</p>
          <div className="scroll"><table><tbody>{a.presences.map((p) => <tr key={p.id}>
            <td>{dateHeure(p.scanne_le)}</td><td>{p.ticket?.formule?.nom}</td>
            <td><span className="pill" style={{ background: resultats[p.resultat][1] }}><Ico n={p.resultat === 'refuse' ? 'xmark' : 'check'} />{resultats[p.resultat][0]}</span>{p.hors_ligne ? ' hors ligne' : ''}</td>
            <td className="hint">{p.controleur?.name}</td></tr>)}</tbody></table></div>
          {a.presences.length === 0 && <p className="hint">Aucun passage.</p>}
        </div>
      </div>
    </>
  );
}
