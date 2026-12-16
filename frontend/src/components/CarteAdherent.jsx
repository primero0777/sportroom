import { QRCodeSVG } from 'qrcode.react';

/** Carte plastique (format carte bancaire) pour les abonnés sans smartphone */
export default function CarteAdherent({ salle, adherent, code }) {
  return (
    <div className="carte">
      <div className="carte-haut">{salle}</div>
      <div className="carte-corps">
        {adherent.photo_url && <img src={adherent.photo_url} alt="" />}
        <div><b>{adherent.nom}</b><span>Code {code}</span></div>
        <QRCodeSVG value={code} size={92} level="M" />
      </div>
    </div>
  );
}
