import { useEffect, useState } from 'react';
import { attendrePaiement, fcfa } from '../api';
import { Ico } from '../App';

/** Attente de la validation Flooz / T-Money sur le téléphone du client */
export default function PaiementMobile({ montant, moyen, telephone, lire, onFini }) {
  const [etat, setEtat] = useState('en_attente');
  const [secondes, setSecondes] = useState(0);
  useEffect(() => {
    let actif = true;
    const t = setInterval(() => setSecondes((s) => s + 1), 1000);
    attendrePaiement(lire).then((r) => {
      if (!actif) return;
      const s = r?.versement?.statut ?? r?.statut ?? 'expire';
      setEtat(s);
      onFini(s, r);
    });
    return () => { actif = false; clearInterval(t); };
  }, []); // eslint-disable-line
  return (
    <div className="mm" role="status">
      {etat === 'en_attente' && <><Ico n="mobile-screen-button" /><b>Demande de {fcfa(montant)} envoyée sur {moyen === 'flooz' ? 'Flooz' : 'T-Money'} ({telephone})</b>
        <p className="hint">Le client valide avec son code secret sur son téléphone. {secondes} s</p></>}
      {etat === 'confirme' && <b style={{ color: 'var(--ok)' }}><Ico n="circle-check" /> Paiement reçu</b>}
      {etat === 'echoue' && <b style={{ color: 'var(--bad)' }}><Ico n="circle-xmark" /> Paiement refusé, annulé ou expiré</b>}
      {etat === 'expire' && <b style={{ color: 'var(--bad)' }}>Pas de réponse : vérifiez plus tard dans la fiche de l'adhérent</b>}
    </div>
  );
}
