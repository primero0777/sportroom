// QR dynamique : même calcul que backend/app/Services/QrDynamique.php
// Contenu : SA1.<CODE>.<FENETRE>.<SIGNATURE>, la fenêtre change toutes les 30 secondes.
export const PERIODE = 30;
const TOLERANCE = 2;
const enc = new TextEncoder();

async function hmac(secret, message) {
  const cle = await crypto.subtle.importKey('raw', enc.encode(secret), { name: 'HMAC', hash: 'SHA-256' }, false, ['sign']);
  const sig = new Uint8Array(await crypto.subtle.sign('HMAC', cle, enc.encode(message)));
  return [...sig].map((b) => b.toString(16).padStart(2, '0')).join('');
}

export const fenetre = (t = Date.now()) => Math.floor(t / 1000 / PERIODE);

export async function contenuQr(code, secret, t = Date.now()) {
  const f = fenetre(t);
  return `SA1.${code}.${f}.${(await hmac(secret, `${code}.${f}`)).slice(0, 10)}`;
}

/** { code, dynamique, fenetre?, signature? } ou null */
export function lireQr(texte) {
  const s = String(texte || '').trim();
  const m = s.match(/^SA1\.([A-Z0-9]{6})\.(\d+)\.([a-f0-9]{10})$/);
  if (m) return { code: m[1], dynamique: true, fenetre: Number(m[2]), signature: m[3] };
  const code = s.toUpperCase().replace(/[^A-Z0-9]/g, '');
  return code.length === 6 ? { code, dynamique: false } : null;
}

export async function qrValide(lu, secret, t = Date.now()) {
  if (!lu.dynamique) return true;
  if (Math.abs(fenetre(t) - lu.fenetre) > TOLERANCE) return false;
  return (await hmac(secret, `${lu.code}.${lu.fenetre}`)).slice(0, 10) === lu.signature;
}
