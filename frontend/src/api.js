const BASE = import.meta.env.VITE_API_URL || 'http://localhost:8000/api';

export const token = {
  get: () => localStorage.getItem('token'),
  set: (t) => (t ? localStorage.setItem('token', t) : localStorage.removeItem('token')),
};

export class ApiError extends Error {
  constructor(message, status, errors) {
    super(message);
    this.status = status;
    this.errors = errors;
  }
}

/** Appel JSON ou multipart (si body est un FormData) */
export async function api(path, { method = 'GET', body } = {}) {
  const headers = { Accept: 'application/json' };
  const t = token.get();
  if (t) headers.Authorization = `Bearer ${t}`;
  let payload;
  if (body instanceof FormData) payload = body;
  else if (body !== undefined) {
    headers['Content-Type'] = 'application/json';
    payload = JSON.stringify(body);
  }
  let res;
  try {
    res = await fetch(BASE + path, { method, headers, body: payload });
  } catch {
    throw new ApiError('Pas de connexion au serveur.', 0);
  }
  if (res.status === 204) return null;
  const data = await res.json().catch(() => ({}));
  if (!res.ok) {
    if (res.status === 401) token.set(null);
    const first = data.errors ? Object.values(data.errors)[0]?.[0] : null;
    throw new ApiError(first || data.message || 'Erreur', res.status, data.errors);
  }
  return data;
}

/** Interroge un paiement Mobile Money jusqu'à confirmation ou échec (3 min max) */
export async function attendrePaiement(lire, onTick) {
  for (let i = 0; i < 60; i++) {
    await new Promise((r) => setTimeout(r, 3000));
    const r = await lire().catch(() => null);
    const statut = r?.versement?.statut ?? r?.statut;
    onTick?.(r);
    if (statut && statut !== 'en_attente') return r;
  }
  return null;
}

export const fcfa = (n) => new Intl.NumberFormat('fr-FR').format(n || 0) + ' F';
export const date = (d) => new Date(d).toLocaleDateString('fr-FR', { day: 'numeric', month: 'short', year: 'numeric' });
export const heure = (d) => new Date(d).toLocaleTimeString('fr-FR', { hour: '2-digit', minute: '2-digit' });
export const dateHeure = (d) => new Date(d).toLocaleString('fr-FR', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' });
export const moyens = { especes: 'Espèces', flooz: 'Flooz', tmoney: 'T-Money', offert: 'Offert' };
