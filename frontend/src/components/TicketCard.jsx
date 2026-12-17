import { QRCodeSVG } from 'qrcode.react';
import { useState } from 'react';
import { date } from '../api';
import CarteAdherent from './CarteAdherent';
import { Ico } from '../App';

export default function TicketCard({ ticket, whatsapp, salle }) {
  const [copie, setCopie] = useState('');
  const [carte, setCarte] = useState(false);
  const a = ticket.adherent;
  async function copier() {
    try { await navigator.clipboard.writeText(whatsapp.texte); setCopie('Message copié.'); } catch { setCopie(whatsapp.texte); }
  }
  return (
    <div className="ticket">
      <div className="imprimable ticket" style={{ background: 'var(--bg)' }}>
        {carte ? <CarteAdherent salle={salle} adherent={a} code={ticket.code} /> : <>
          <h2>{salle || 'Ticket'}</h2>
          {a.photo_url && <img src={a.photo_url} alt="" width="96" height="96" style={{ borderRadius: 12, objectFit: 'cover' }} />}
          <b>{a.nom}</b>
          <span>{ticket.formule.nom} · jusqu'au {date(ticket.fin)}{ticket.seances_restantes ? ` · ${ticket.seances_restantes} séances` : ''}</span>
          <QRCodeSVG value={ticket.code} size={170} level="M" />
          <div className="code">{ticket.code}</div></>}
      </div>
      {whatsapp && (
        <div className="row" style={{ width: '100%' }}>
          <a href={whatsapp.lien} target="_blank" rel="noreferrer" style={{ flex: '1 1 140px' }}><button className="main" style={{ width: '100%' }}><Ico n="whatsapp" b />Envoyer sur WhatsApp</button></a>
          <button onClick={copier}><Ico n="copy" />Copier le message</button>
        </div>
      )}
      <div className="row" style={{ width: '100%' }}>
        <button onClick={() => { setCarte(false); setTimeout(() => window.print(), 50); }}>Imprimer le reçu</button>
        <button onClick={() => { setCarte(true); setTimeout(() => window.print(), 50); }}>Imprimer la carte</button>
      </div>
      {copie && <p className="hint">{copie}</p>}
      <p className="hint">Avec le lien WhatsApp, le client a un QR qui change toutes les 30 s.</p>
    </div>
  );
}
