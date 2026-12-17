import { useState } from 'react';
import { api, token } from '../api';
import { Ico } from '../App';

export default function Login({ onLogin }) {
  const [tel, setTel] = useState('');
  const [mdp, setMdp] = useState('');
  const [err, setErr] = useState('');
  async function envoyer(e) {
    e.preventDefault();
    setErr('');
    try {
      const r = await api('/login', { method: 'POST', body: { telephone: tel, password: mdp } });
      token.set(r.token);
      onLogin(r.user);
    } catch (x) { setErr(x.message); }
  }
  return (
    <main className="public">
      <div className="logo"><Ico n="dumbbell" />SportRoom</div>
      <h1 style={{ fontSize: 34 }}>Contrôle d'accès</h1>
      <p className="sub">Connectez-vous avec votre numéro de téléphone.</p>
      <form onSubmit={envoyer}>
        <label htmlFor="tel">Téléphone</label><input id="tel" inputMode="tel" value={tel} onChange={(e) => setTel(e.target.value)} autoComplete="username" />
        <label htmlFor="mdp">Mot de passe</label><input id="mdp" type="password" value={mdp} onChange={(e) => setMdp(e.target.value)} autoComplete="current-password" />
        <button className="main" style={{ width: '100%', marginTop: 18 }}><Ico n="right-to-bracket" />Se connecter</button>
        {err && <p className="err">{err}</p>}
      </form>
    </main>
  );
}
