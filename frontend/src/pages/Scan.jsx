import { useEffect, useRef, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { Html5Qrcode } from 'html5-qrcode';
import { api } from '../api';
import { cacheInfo, enAttente, noterEntreeLocale, noterPassage, rafraichirCache, scanHorsLigne, synchroniser } from '../offline';
import { lireQr } from '../qr';
import Verdict from '../components/Verdict';
import { Ico } from '../App';

let audio;
function bip(ok) {
  try {
    audio = audio || new AudioContext();
    const o = audio.createOscillator(), g = audio.createGain();
    o.frequency.value = ok ? 880 : 220; o.type = ok ? 'sine' : 'square'; g.gain.value = 0.1;
    o.connect(g); g.connect(audio.destination); o.start(); o.stop(audio.currentTime + (ok ? 0.15 : 0.5));
  } catch { /* son indisponible */ }
}

export default function Scan() {
  const nav = useNavigate();
  const [code, setCode] = useState('');
  const [v, setV] = useState(null);
  const [camera, setCamera] = useState(false);
  const [reseau, setReseau] = useState(navigator.onLine);
  const [attente, setAttente] = useState(enAttente());
  const [info, setInfo] = useState(cacheInfo());
  const lecteur = useRef(null);
  const dernierCode = useRef({ code: '', t: 0 });
  const [inv, setInv] = useState({ nom: '', motif: "Séance d'essai" });
  const [invMsg, setInvMsg] = useState('');

  async function invite(e) {
    e.preventDefault();
    try { await api('/scan/invite', { method: 'POST', body: inv }); setInvMsg(`${inv.nom} enregistré.`); setInv({ ...inv, nom: '' }); }
    catch (x) { setInvMsg(x.status === 0 ? 'Pas de réseau : réessayez plus tard.' : x.message); }
  }

  // Garde les tickets à jour pour le hors ligne et renvoie la file d'attente
  useEffect(() => {
    const maj = async () => {
      if (!navigator.onLine) return;
      try { await synchroniser(); setInfo(await rafraichirCache()); setAttente(enAttente()); } catch { /* réessaie plus tard */ }
    };
    const on = () => { setReseau(true); maj(); };
    const off = () => setReseau(false);
    window.addEventListener('online', on); window.addEventListener('offline', off);
    maj();
    const t = setInterval(maj, 5 * 60000);
    return () => { window.removeEventListener('online', on); window.removeEventListener('offline', off); clearInterval(t); };
  }, []);

  useEffect(() => () => { lecteur.current?.stop().catch(() => {}); }, []);

  async function verifier(brut) {
    const lu = lireQr(brut);
    if (!lu) { setV({ statut: 'bad', message: 'Code illisible' }); bip(false); return; }
    // ignore la même image de QR lue plusieurs fois de suite
    if (dernierCode.current.code === lu.code && Date.now() - dernierCode.current.t < 4000) return;
    dernierCode.current = { code: lu.code, t: Date.now() };
    let r;
    try {
      r = await api('/scan', { method: 'POST', body: { code: String(brut).trim() } });
      if (r.statut === 'ok' || r.statut === 'warn') noterEntreeLocale(lu.code);
    } catch (x) {
      if (x.status !== 0) { setV({ statut: 'bad', message: x.message }); bip(false); return; }
      r = await scanHorsLigne(brut);
      setAttente(enAttente());
    }
    setV({ ...r, code: lu.code });
    setCode('');
    bip(r.statut === 'ok' || r.statut === 'warn');
  }

  async function decision(accepter) {
    const libelle = accepter ? 'Entrée acceptée' : 'Entrée refusée';
    if (v.horsLigne || !v.ticket?.id) { noterPassage(v.code, accepter ? 'accepte_manuellement' : 'refuse'); setAttente(enAttente()); }
    else await api(`/scan/${v.ticket.id}/decision`, { method: 'POST', body: { accepter } }).catch(() => noterPassage(v.code, accepter ? 'accepte_manuellement' : 'refuse'));
    setV({ ...v, decide: libelle + ', tracé dans le journal.' });
  }

  async function basculerCamera() {
    if (camera) { await lecteur.current?.stop().catch(() => {}); setCamera(false); return; }
    setCamera(true);
    requestAnimationFrame(async () => {
      lecteur.current = new Html5Qrcode('lecteur');
      try {
        await lecteur.current.start({ facingMode: 'environment' }, { fps: 10, qrbox: 220 }, (texte) => verifier(texte));
      } catch { setCamera(false); setV({ statut: 'bad', message: 'Caméra indisponible : saisissez le code court.' }); }
    });
  }

  return (
    <div className="grid">
      <Verdict v={v} onDecision={decision} onCaisse={(t) => nav('/caisse', { state: { adherentId: t?.adherent?.id } })} />
      <div className="card">
        <h2><Ico n="qrcode" />Scanner un ticket</h2>
        <p className="sub">{reseau ? 'En ligne' : 'Hors ligne : les passages sont gardés et envoyés au retour du réseau'}
          {attente > 0 && <> · <span className="badge">{attente} en attente</span></>}</p>
        {camera && <div id="lecteur" style={{ marginTop: 12, borderRadius: 12, overflow: 'hidden' }} />}
        <button className="main" style={{ width: '100%', marginTop: 12 }} onClick={basculerCamera}><Ico n={camera ? 'stop' : 'camera'} />{camera ? 'Arrêter la caméra' : 'Scanner avec la caméra'}</button>
        <form onSubmit={(e) => { e.preventDefault(); verifier(code); }}>
          <label htmlFor="code">Code court</label>
          <input id="code" className="code" maxLength={7} value={code} onChange={(e) => setCode(e.target.value)} autoComplete="off" placeholder="K7P4Q2" />
          <button style={{ width: '100%', marginTop: 10 }}><Ico n="check" />Vérifier le code</button>
        </form>
        {info && <p className="hint" style={{ marginTop: 14 }}>{info.tickets.length} tickets actifs gardés pour le hors ligne.</p>}
      </div>
      <form className="card" onSubmit={invite}>
        <h2><Ico n="user-check" />Entrée invité</h2>
        <p className="sub">Famille, ami du coach, séance d'essai : l'entrée est gratuite mais visible par le gérant.</p>
        <label htmlFor="in">Nom</label><input id="in" value={inv.nom} onChange={(e) => setInv({ ...inv, nom: e.target.value })} required />
        <label htmlFor="im">Motif</label>
        <select id="im" value={inv.motif} onChange={(e) => setInv({ ...inv, motif: e.target.value })}>
          {['Séance d\'essai', 'Famille du gérant', 'Invité d\'un coach', 'Partenaire', 'Autre'].map((m) => <option key={m}>{m}</option>)}</select>
        <button style={{ width: '100%', marginTop: 12 }}><Ico n="user-check" />Enregistrer l'invité</button>
        {invMsg && <p className="hint">{invMsg}</p>}
      </form>
    </div>
  );
}
