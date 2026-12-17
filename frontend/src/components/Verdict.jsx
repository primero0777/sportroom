import { date, fcfa } from '../api';
import { Ico } from '../App';

const BANDES = { ok: ['circle-check', 'Entrée'], warn: ['circle-check', 'Entrée'], alert: ['user-shield', 'À vérifier'], bad: ['circle-xmark', 'Refusé'] };

/** Résultat du scan : la couleur et l'icône se lisent à un mètre */
export default function Verdict({ v, onDecision, onCaisse }) {
  if (!v) return <div className="verdict vide"><p><Ico n="qrcode" />Scannez un ticket ou saisissez un code court.<br />La photo du titulaire s'affiche ici.</p></div>;
  const t = v.ticket;
  const [icone, titre] = BANDES[v.statut];
  return (
    <div className="verdict" role="status">
      <div className={`band ${v.statut}`}><Ico n={icone} /><b>{titre}</b><small>{v.message}{v.horsLigne ? '. Hors ligne' : ''}</small></div>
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
      <div className="row" style={{ padding: '0 22px 22px' }}>
        {v.statut === 'alert' && !v.decide && <>
          <button className="main" onClick={() => onDecision(true)}><Ico n="user-check" />C'est bien lui, entrer</button>
          <button onClick={() => onDecision(false)}><Ico n="ban" />Refuser</button></>}
        {(v.statut === 'bad' || t?.solde > 0) && t && <button className="main" onClick={() => onCaisse(t)}><Ico n="cash-register" />Envoyer à la caisse</button>}
        {v.decide && <p className="hint"><Ico n="clipboard-check" /> {v.decide}</p>}
      </div>
    </div>
  );
}
