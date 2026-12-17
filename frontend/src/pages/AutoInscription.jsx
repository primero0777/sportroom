import { useEffect, useState } from 'react';
import { useParams } from 'react-router-dom';
import { api } from '../api';
import PhotoCapture from '../components/PhotoCapture';
import { Ico } from '../App';

/** Page publique, ouverte depuis le QR de l'accueil ou un lien WhatsApp */
export default function AutoInscription() {
  const { slug } = useParams();
  const [salle, setSalle] = useState(null);
  const [nom, setNom] = useState('');
  const [tel, setTel] = useState('');
  const [parrain, setParrain] = useState('');
  const [photo, setPhoto] = useState(null);
  const [fini, setFini] = useState('');
  const [err, setErr] = useState('');

  useEffect(() => { api(`/inscription/${slug}`).then(setSalle).catch(() => setErr('Salle introuvable.')); }, [slug]);

  async function envoyer(e) {
    e.preventDefault();
    setErr('');
    if (!photo) return setErr('Prenez votre photo (selfie).');
    const fd = new FormData();
    fd.append('nom', nom); fd.append('telephone', tel); if (parrain) fd.append('parrain_telephone', parrain); fd.append('photo', photo, 'photo.jpg');
    try { const r = await api(`/inscription/${slug}`, { method: 'POST', body: fd }); setFini(r); }
    catch (x) { setErr(x.message); }
  }

  return (
    <main className="public">
      <div className="logo"><Ico n="dumbbell" />SportRoom</div>
      <h1 style={{ fontSize: 30 }}>{salle?.nom || 'Inscription'}</h1>
      {fini ? <div><p style={{ fontSize: 20, fontWeight: 600 }}>{fini.message}</p>
        <p className="hint">Gardez ce lien : votre ticket y apparaîtra après le paiement.</p>
        <a href={fini.lien_client}><button className="main" style={{ width: '100%' }}><Ico n="mobile-screen" />Ouvrir mon espace</button></a></div> : (
        <form onSubmit={envoyer}>
          <p className="sub">Inscrivez-vous en une minute, puis payez à la caisse.</p>
          <label htmlFor="nom">Nom et prénom</label><input id="nom" value={nom} onChange={(e) => setNom(e.target.value)} required />
          <label htmlFor="tel">Téléphone (WhatsApp)</label><input id="tel" inputMode="tel" value={tel} onChange={(e) => setTel(e.target.value)} required />
          {salle?.parrainage && <><label htmlFor="par">Qui vous a parlé de la salle ? (son téléphone, facultatif)</label><input id="par" inputMode="tel" value={parrain} onChange={(e) => setParrain(e.target.value)} /></>}
          <label>Votre photo</label>
          <PhotoCapture onPhoto={setPhoto} />
          <button className="main" style={{ width: '100%', marginTop: 18 }}><Ico n="user-plus" />M'inscrire</button>
        </form>
      )}
      {err && <p className="err">{err}</p>}
    </main>
  );
}
