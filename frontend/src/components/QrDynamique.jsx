import { useEffect, useState } from 'react';
import { QRCodeSVG } from 'qrcode.react';
import { contenuQr, PERIODE } from '../qr';

/** QR qui change toutes les 30 secondes : une capture d'écran ne sert à rien */
export default function QrDynamique({ code, secret, taille = 220 }) {
  const [valeur, setValeur] = useState('');
  const [reste, setReste] = useState(PERIODE);

  useEffect(() => {
    let actif = true;
    const maj = async () => {
      const v = await contenuQr(code, secret);
      if (actif) setValeur(v);
    };
    maj();
    const t = setInterval(() => {
      const r = PERIODE - (Math.floor(Date.now() / 1000) % PERIODE);
      setReste(r);
      if (r === PERIODE) maj();
    }, 1000);
    return () => { actif = false; clearInterval(t); };
  }, [code, secret]);

  return (
    <div style={{ display: 'grid', justifyItems: 'center', gap: 8 }}>
      {valeur ? <QRCodeSVG value={valeur} size={taille} level="M" style={{ background: '#fff', padding: 10, borderRadius: 10 }} /> : <div style={{ width: taille, height: taille }} />}
      <div style={{ width: taille, height: 6, background: 'var(--plane)', borderRadius: 3, overflow: 'hidden' }}>
        <div style={{ width: `${(reste / PERIODE) * 100}%`, height: '100%', background: 'var(--ink)', transition: 'width 1s linear' }} />
      </div>
      <span className="hint">Le QR change dans {reste} s</span>
    </div>
  );
}
