// Scan hors ligne : le téléphone du contrôleur garde les tickets actifs (et leurs photos)
// puis renvoie les passages au serveur quand le réseau revient.
import { api } from './api';
import { verifier } from './regles';
import { lireQr, qrValide } from './qr';

const K_CACHE = 'scan-cache';
const K_FILE = 'scan-file-attente';
const lire = (k, def) => {
  try { return JSON.parse(localStorage.getItem(k)) ?? def; } catch { return def; }
};
const ecrire = (k, v) => {
  try { localStorage.setItem(k, JSON.stringify(v)); } catch { /* stockage plein */ }
};

async function enDataUrl(url) {
  try {
    const blob = await (await fetch(url)).blob();
    return await new Promise((ok) => { const r = new FileReader(); r.onload = () => ok(r.result); r.readAsDataURL(blob); });
  } catch { return url; }
}

/** Télécharge les tickets actifs ; les photos sont gardées en data URL pour s'afficher sans réseau */
export async function rafraichirCache() {
  const data = await api('/scan/cache');
  const anciens = Object.fromEntries((lire(K_CACHE, {}).tickets || []).map((t) => [t.code, t.adherent.photo_url]));
  for (const t of data.tickets) {
    const u = t.adherent.photo_url;
    if (u) t.adherent.photo_url = anciens[t.code]?.startsWith('data:') ? anciens[t.code] : await enDataUrl(u);
  }
  ecrire(K_CACHE, data);
  return data;
}

export const cacheInfo = () => lire(K_CACHE, null);
export const enAttente = () => lire(K_FILE, []).length;

/** Vérifie un code ou un QR dynamique sans réseau, et garde le passage dans la file d'attente */
export async function scanHorsLigne(texte) {
  const lu = lireQr(texte);
  if (!lu) return { statut: 'bad', message: 'Code illisible', ticket: null, horsLigne: true };
  const cache = lire(K_CACHE, null);
  const t = cache?.tickets.find((x) => x.code === lu.code);
  if (!t) return { statut: 'bad', message: 'Code inconnu (hors ligne)', ticket: null, horsLigne: true, code: lu.code };
  if (!(await qrValide(lu, t.secret))) {
    noterPassage(lu.code, 'refuse');
    return { statut: 'bad', message: "QR périmé : probablement une capture d'écran", ticket: t, horsLigne: true, code: lu.code };
  }
  const v = verifier(t, Date.now(), cache.delai_alerte_minutes);
  if (v.statut === 'ok' || v.statut === 'warn') noterPassage(lu.code, 'accepte');
  return { ...v, ticket: t, horsLigne: true, code: lu.code };
}

/** Après un scan en ligne accepté : garde le cache local cohérent */
export function noterEntreeLocale(code) {
  const cache = lire(K_CACHE, null);
  const t = cache?.tickets.find((x) => x.code === code);
  if (!t) return;
  t.entrees = [...(t.entrees || []), new Date().toISOString()];
  if (t.formule.type === 'carnet') t.seances_restantes--;
  ecrire(K_CACHE, cache);
}

export function noterPassage(code, resultat) {
  const cache = lire(K_CACHE, null);
  const t = cache?.tickets.find((x) => x.code === code);
  const quand = new Date().toISOString();
  if (t && resultat !== 'refuse') {
    t.entrees = [...(t.entrees || []), quand];
    if (t.formule.type === 'carnet') t.seances_restantes--;
    ecrire(K_CACHE, cache);
  }
  ecrire(K_FILE, [...lire(K_FILE, []), { uuid: crypto.randomUUID(), code, scanne_le: quand, resultat }]);
}

export async function synchroniser() {
  const file = lire(K_FILE, []);
  if (!file.length) return 0;
  const r = await api('/scan/sync', { method: 'POST', body: { presences: file } });
  ecrire(K_FILE, []);
  return r.synchronises;
}
