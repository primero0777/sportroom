import { useEffect, useState } from 'react';
import { useParams } from 'react-router-dom';
import { api, date, fcfa } from '../api';
import QrDynamique from '../components/QrDynamique';
import PaiementMobile from '../components/PaiementMobile';
import { Ico } from '../App';

/** Lien personnel de l'adhérent : QR dynamique, dates, solde, renouvellement Mobile Money */
export default function EspaceClient() {
  const { token } = useParams();
  const [d, setD] = useState(null);
  const [err, setErr] = useState('');
  const [renouv, setRenouv] = useState(null);
  const [attente, setAttente] = useState(null);
  const [fini, setFini] = useState('');
  const cle = 'espace-' + token;

  const charger = () => api(`/client/${token}`).then((r) => { setD(r); try { localStorage.setItem(cle, JSON.stringify(r)); } catch { /* plein */ } })
    .catch((x) => {
      // sans réseau, on garde le dernier ticket connu : le QR dynamique se calcule sur le téléphone
      try { const c = JSON.parse(localStorage.getItem(cle)); if (c) { setD({ ...c, horsLigne: true }); return; } } catch { /* rien */ }
      setErr(x.status === 404 ? 'Lien invalide.' : x.message);
    });
  useEffect(() => { charger(); }, [token]); // eslint-disable-line

  async function payer(e) {
    e.preventDefault(); setErr('');
    try {
      const r = await api(`/client/${token}/renouveler`, { method: 'POST', body: renouv });
      setAttente({ ...r, montant: d.formules.find((f) => String(f.id) === String(renouv.formule_id))?.prix });
    } catch (x) { setErr(x.message); }
  }

  if (err && !d) return <main className="public"><div className="logo"><Ico n="dumbbell" />SportRoom</div><p className="err">{err}</p></main>;
  if (!d) return null;
  const t = d.tickets[0];

  return (
    <main className="public">
      <div className="logo"><Ico n="dumbbell" />SportRoom</div>
      <p className="hint" style={{ margin: 0 }}>{d.salle.nom}{d.horsLigne ? ' · hors ligne' : ''}</p>
      <div className="person" style={{ gridTemplateColumns: '72px minmax(0,1fr)' }}>
        {d.adherent.photo_url && <img src={d.adherent.photo_url} alt="" style={{ width: 72, height: 72 }} />}
        <div><b style={{ fontSize: 20 }}>{d.adherent.nom}</b></div>
      </div>

      {t ? (
        <div className="card" style={{ marginTop: 16, textAlign: 'center' }}>
          <h2>{t.formule.nom}</h2>
          <p className="sub">Valable jusqu'au {date(t.fin)}{t.seances_restantes != null ? ` · ${t.seances_restantes} séance(s)` : ''}</p>
          <div style={{ marginTop: 14 }}><QrDynamique code={t.code} secret={t.secret} /></div>
          <p className="hint">Code court : <b>{t.code}</b> (le contrôleur voit votre photo)</p>
          {t.solde > 0 && <p className="err">Reste à payer : {fcfa(t.solde)}{t.solde_limite ? ` avant le ${date(t.solde_limite)}` : ''}</p>}
        </div>
      ) : <div className="card" style={{ marginTop: 16 }}><h2><Ico n="ticket" />Aucun ticket actif</h2>
        <p className="sub">{d.adherent.statut === 'valide' ? 'Renouvelez ci-dessous ou passez à la caisse.' : 'Passez à la caisse pour payer et valider votre photo.'}</p></div>}

      {d.tickets.length > 1 && <p className="hint">Prochain : {d.tickets.slice(1).map((x) => `${x.formule.nom} jusqu'au ${date(x.fin)}`).join(', ')}</p>}

      {d.adherent.statut === 'valide' && !d.horsLigne && (
        <div className="card" style={{ marginTop: 16 }}>
          <h2><Ico n="rotate" />Renouveler avec Flooz ou T-Money</h2>
          {fini ? <p style={{ fontWeight: 700, color: fini === 'confirme' ? 'var(--ok)' : 'var(--bad)' }}>{fini === 'confirme' ? 'Paiement reçu, votre ticket est actif.' : "Le paiement n'a pas abouti."}</p>
            : !renouv ? <button className="main" style={{ width: '100%', marginTop: 10 }} onClick={() => setRenouv({ formule_id: d.formules[0]?.id, moyen: 'flooz', telephone_paiement: d.adherent.telephone })}><Ico n="rotate" />Renouveler</button>
              : <form onSubmit={payer}>
                <label htmlFor="rf">Formule</label>
                <select id="rf" value={renouv.formule_id} onChange={(e) => setRenouv({ ...renouv, formule_id: e.target.value })}>
                  {d.formules.map((f) => <option key={f.id} value={f.id}>{f.nom} · {fcfa(f.prix)}</option>)}</select>
                <div className="row"><div><label htmlFor="rm">Réseau</label><select id="rm" value={renouv.moyen} onChange={(e) => setRenouv({ ...renouv, moyen: e.target.value })}><option value="flooz">Flooz (Moov)</option><option value="tmoney">T-Money (Togocom)</option></select></div>
                  <div><label htmlFor="rt">Numéro</label><input id="rt" inputMode="tel" value={renouv.telephone_paiement} onChange={(e) => setRenouv({ ...renouv, telephone_paiement: e.target.value })} /></div></div>
                <button className="main" style={{ width: '100%', marginTop: 12 }} disabled={!!attente}><Ico n="mobile-screen-button" />Payer</button>
              </form>}
          {attente && <PaiementMobile montant={attente.montant} moyen={renouv.moyen} telephone={renouv.telephone_paiement}
            lire={() => api(`/client/${token}/versements/${attente.versement_id}`)} onFini={(s) => { setAttente(null); setFini(s); setRenouv(null); charger(); }} />}
          {err && <p className="err">{err}</p>}
        </div>
      )}
      <p className="hint" style={{ textAlign: 'center', margin: '24px 0' }}>Ajoutez cette page à votre écran d'accueil pour l'ouvrir d'un geste.</p>
    </main>
  );
}
