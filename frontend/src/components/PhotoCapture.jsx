import { useEffect, useRef, useState } from 'react';
import { Ico } from '../App';

/**
 * Photo prise EN DIRECT par la caméra (pas d'import depuis la galerie),
 * recadrée en carré 320 px et compressée en JPEG (~40 Ko).
 */
export default function PhotoCapture({ onPhoto, facing = 'user' }) {
  const video = useRef(null);
  const [flux, setFlux] = useState(null);
  const [apercu, setApercu] = useState(null);
  const [erreur, setErreur] = useState('');

  useEffect(() => () => flux?.getTracks().forEach((t) => t.stop()), [flux]);

  async function ouvrir() {
    setErreur('');
    try {
      const s = await navigator.mediaDevices.getUserMedia({ video: { facingMode: facing, width: 640, height: 640 } });
      setFlux(s);
      setApercu(null);
      onPhoto(null);
      requestAnimationFrame(() => { if (video.current) { video.current.srcObject = s; video.current.play(); } });
    } catch {
      setErreur("Caméra indisponible. Autorisez l'accès à la caméra dans le navigateur.");
    }
  }

  function prendre() {
    const v = video.current;
    const c = document.createElement('canvas');
    const cote = Math.min(v.videoWidth, v.videoHeight);
    c.width = c.height = 320;
    c.getContext('2d').drawImage(v, (v.videoWidth - cote) / 2, (v.videoHeight - cote) / 2, cote, cote, 0, 0, 320, 320);
    c.toBlob((blob) => { onPhoto(blob); setApercu(URL.createObjectURL(blob)); }, 'image/jpeg', 0.72);
    flux.getTracks().forEach((t) => t.stop());
    setFlux(null);
  }

  return (
    <div>
      {(flux || apercu) && (
        <div className="cam" style={{ maxWidth: 260 }}>
          {flux ? <video ref={video} playsInline muted /> : <img src={apercu} alt="Photo prise" />}
        </div>
      )}
      <div className="row" style={{ marginTop: 10 }}>
        {flux ? <button type="button" className="main" onClick={prendre}><Ico n="camera" />Prendre la photo</button>
          : <button type="button" onClick={ouvrir}>{apercu ? 'Reprendre la photo' : 'Ouvrir la caméra'}</button>}
      </div>
      {erreur && <p className="err">{erreur}</p>}
    </div>
  );
}
