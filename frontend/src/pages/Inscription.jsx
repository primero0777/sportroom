import { useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { QRCodeSVG } from 'qrcode.react';
import { api } from '../api';
import { useAuth, Ico } from '../App';
import PhotoCapture from '../components/PhotoCapture';

/** Inscription assistée : la photo est prise par le caissier, donc validée tout de suite */
export default function Inscription() {
  const { user } = useAuth();
  const nav = useNavigate();
  const [nom, setNom] = useState('');
  const [tel, setTel] = useState('');
  const [parrain, setParrain] = useState('');
  const [photo, setPhoto] = useState(null);
  const [cle, setCle] = useState(0);
  const [msg, setMsg] = useState(null);
  const [err, setErr] = useState('');
  const lien = `${location.origin}/s/${user.salle?.slug}`;

  async function inscrire(e) {
    e.preventDefault();
    setErr('');
    if (!photo) return setErr('La photo est obligatoire.');
    const fd = new FormData();
    fd.append('nom', nom); fd.append('telephone', tel); if (parrain) fd.append('parrain_telephone', parrain); fd.append('photo', photo, 'photo.jpg');
    try {
      const a = await api('/adherents', { method: 'POST', body: fd });
      setMsg(a); setNom(''); setTel(''); setParrain(''); setPhoto(null); setCle((k) => k + 1);
    } catch (x) { setErr(x.message); }
  }

  return (
    <div className="grid">
      <form className="card" onSubmit={inscrire}>
        <h2><Ico n="user-plus" />Inscrire un adhérent</h2>
        <p className="sub">Le téléphone sert d'identifiant. Objectif : moins d'une minute.</p>
        <label htmlFor="nom">Nom et prénom</label><input id="nom" value={nom} onChange={(e) => setNom(e.target.value)} required />
        <label htmlFor="tel">Téléphone</label><input id="tel" inputMode="tel" value={tel} onChange={(e) => setTel(e.target.value)} required />
        <label htmlFor="par">Parrain (téléphone, facultatif)</label><input id="par" inputMode="tel" value={parrain} onChange={(e) => setParrain(e.target.value)} />
        <label>Photo (en direct)</label>
        <PhotoCapture key={cle} onPhoto={setPhoto} />
        <button className="main" style={{ width: '100%', marginTop: 18 }}><Ico n="user-plus" />Inscrire</button>
        {err && <p className="err">{err}</p>}
        {msg && <div className="person"><img src={msg.photo_url} alt="" /><div><b>{msg.nom}</b> est inscrit.<br />
          <button type="button" className="main" style={{ marginTop: 8 }} onClick={() => nav('/caisse', { state: { adherentId: msg.id } })}>Encaisser maintenant</button></div></div>}
      </form>
      <div className="card">
        <h2><Ico n="qrcode" />Auto-inscription</h2>
        <p className="sub">Affichez ce lien en QR à l'accueil, ou partagez-le en statut WhatsApp. Le client s'inscrit seul ; il paie ensuite à la caisse, où sa photo est validée d'un clic.</p>
        <p style={{ wordBreak: 'break-all', fontWeight: 600 }}>{lien}</p>
        <div className="row">
          <button type="button" onClick={() => navigator.clipboard?.writeText(lien)}>Copier le lien</button>
          <button type="button" className="main" onClick={() => window.print()}>Imprimer l'affiche</button>
        </div>
        <div className="imprimable affiche">
          <h1>{user.salle?.nom}</h1>
          <p>Inscrivez-vous en 1 minute avec votre téléphone</p>
          <QRCodeSVG value={lien} size={260} level="M" />
          <p>Scannez, remplissez, prenez votre selfie.<br />Ensuite, payez à la caisse : votre ticket arrive sur WhatsApp.</p>
        </div>
      </div>
    </div>
  );
}
