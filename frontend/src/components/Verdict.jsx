import { date, fcfa } from '../api';

const titres = { ok: 'Entrée', warn: 'Entrée', alert: 'À vérifier', bad: 'Refusé' };

export default function Verdict({ v, onDecision, onCaisse }) {
  if (!v) return <div className="card" style={{ minHeight: 260, display: 'grid', placeItems: 'center', textAlign: 'center', background: 'var(--plane)' }}>
    <p className="sub">Scannez un ticket ou saisissez un code court.<br />La photo du titulaire s'affiche ici.</p></div>;
  const t = v.ticket;
  return (
    <div className="verdict" role="status">
      <div className={`band ${v.statut}`}>{titres[v.statut]}<small>{v.message}{v.horsLigne ? ' · hors ligne' : ''}</small></div>
      {t && (
        <div className="body">
          {t.adherent.photo_url ? <img src={t.adherent.photo_url} alt={`Photo de ${t.adherent.nom}`} /> : <div />}
          <div>
            <div className="name">{t.adherent.nom}</div>
            <p style={{ margin: '6px 0 0' }}>{t.formule.nom}<br />Fin : {date(t.fin)}
              {t.seances_restantes != null && <><br />{t.seances_restantes} séance(s) restante(s)</>}
              {t.solde > 0 && <><br /><b>Reste à payer : {fcfa(t.solde)}</b></>}</p>
          </div>
        </div>
      )}
      <div className="row" style={{ padding: '0 18px 18px' }}>
        {v.statut === 'alert' && !v.decide && <>
          <button className="main" onClick={() => onDecision(true)}>C'est bien lui, entrer</button>
          <button onClick={() => onDecision(false)}>Refuser</button></>}
        {(v.statut === 'bad' || t?.solde > 0) && t && <button className="main" onClick={() => onCaisse(t)}>Envoyer à la caisse</button>}
        {v.decide && <p className="hint">{v.decide}</p>}
      </div>
    </div>
  );
}
