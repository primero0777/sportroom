// Test de bout en bout : un vrai navigateur (caméra simulée) utilise l'application
// contre la vraie API Laravel, avec les données de démonstration.
// Lancé par la CI : node e2e/parcours.mjs
import { chromium } from 'playwright';
import { mkdirSync } from 'node:fs';

const APP = process.env.APP_URL || 'http://127.0.0.1:4173';
const API = process.env.API_URL || 'http://127.0.0.1:8000/api';
mkdirSync('e2e-captures', { recursive: true });

const erreurs = [];
const etapes = [];
let n = 0;

const navigateur = await chromium.launch({
  args: ['--use-fake-device-for-media-stream', '--use-fake-ui-for-media-stream'],
});
const contexte = await navigateur.newContext({ viewport: { width: 400, height: 860 }, permissions: ['camera'] });
const page = await contexte.newPage();
page.setDefaultTimeout(15000);
page.on('pageerror', (e) => erreurs.push('Erreur JS : ' + e.message));
page.on('response', (r) => { if (r.url().startsWith(API) && r.status() >= 500) erreurs.push(`API ${r.status()} : ${r.url()}`); });

async function etape(nom, fn) {
  try {
    await fn();
    etapes.push(`OK    ${nom}`);
  } catch (e) {
    etapes.push(`ECHEC ${nom} (${sousEtape}) : ${e.message.split('\n')[0]}`);
    erreurs.push(nom);
  }
  await page.screenshot({ path: `e2e-captures/${String(++n).padStart(2, '0')}.png`, fullPage: true }).catch(() => {});
}

async function connexion(tel) {
  await page.goto(APP + '/');
  await page.evaluate(() => localStorage.clear());
  await page.goto(APP + '/');
  await page.fill('#tel', tel);
  await page.fill('#mdp', 'demo1234');
  await page.click('button:has-text("Se connecter")');
  await page.waitForSelector('text=Déconnexion');
}

async function choisirFormule(debut) {
  await page.waitForFunction((d) => [...document.querySelectorAll('#f option')].some((o) => o.textContent.startsWith(d)), debut);
  const valeur = await page.evaluate((d) => [...document.querySelector('#f').options].find((o) => o.textContent.startsWith(d)).value, debut);
  await page.selectOption('#f', valeur);
  await page.waitForFunction((v) => document.querySelector('#f').value === v, valeur);
}

let sousEtape = '';
const sous = (nom) => { sousEtape = nom; };

const api = (chemin) => page.evaluate(async ([base, c]) => {
  const r = await fetch(base + c, { headers: { Accept: 'application/json', Authorization: 'Bearer ' + localStorage.getItem('token') } });
  return r.json();
}, [API, chemin]);

let code = '';

await etape('Connexion du caissier', () => connexion('90000002'));

await etape('Inscription avec photo prise par la caméra', async () => {
  await page.goto(APP + '/inscription');
  await page.fill('#nom', 'Test Navigateur');
  await page.fill('#tel', '97000001');
  await page.click('button:has-text("Ouvrir la caméra")');
  await page.waitForSelector('video');
  await page.waitForTimeout(1500);
  await page.click('button:has-text("Prendre la photo")');
  await page.waitForSelector('img[alt="Photo prise"]');
  await page.click('button:has-text("Inscrire")');
  await page.waitForSelector('text=est inscrit');
});

await etape('Vente en espèces et ticket', async () => {
  await page.click('button:has-text("Encaisser maintenant")');
  await page.waitForSelector('.person');
  await choisirFormule('Mois ·');
  await page.click('button:has-text("Encaisser et générer le ticket")');
  await page.waitForSelector('.ticket .code');
  code = (await page.textContent('.ticket .code')).trim();
  if (!/^[A-Z0-9]{6}$/.test(code)) throw new Error('code invalide : ' + code);
});

await etape('Vente Flooz (paiement simulé confirmé)', async () => {
  sous('ouverture caisse');
  await page.goto(APP + '/caisse');
  await page.waitForSelector('#f option', { state: 'attached' });
  sous('recherche');
  await page.fill('#q', 'Navigateur');
  await page.click('.chips button');
  await page.waitForSelector('.person');
  sous('formule');
  await choisirFormule('Semaine ·');
  sous('moyen');
  await page.selectOption('#m', 'flooz');
  await page.waitForSelector('#tm');
  sous('bouton');
  await page.click('button:has-text("Envoyer la demande de paiement")');
  sous('attente Flooz');
  await page.waitForSelector('text=envoyée sur Flooz');
  sous('ticket');
  await page.waitForSelector('.ticket .code', { timeout: 45000 });
});

await etape('Fiche adhérent', async () => {
  await page.goto(APP + '/adherents');
  await page.click('text=Test Navigateur');
  await page.waitForSelector('h1:has-text("Test Navigateur")');
  await page.waitForSelector('text=Paiements');
});

let lienClient = '';
await etape('Lien personnel de l\'adhérent', async () => {
  const liste = await api('/adherents?q=Navigateur');
  const fiche = await api('/adherents/' + liste[0].id);
  lienClient = fiche.lien_client;
  if (!lienClient.includes('/t/')) throw new Error('lien absent');
});

await etape('Connexion du contrôleur et scan vert', async () => {
  await connexion('90000003');
  await page.goto(APP + '/scan');
  await page.fill('#code', code);
  await page.click('button:has-text("Vérifier le code")');
  await page.waitForSelector('.band:has-text("Entrée")');
  await page.waitForSelector('text=Test Navigateur');
});

await etape('Second scan : alerte puis décision du contrôleur', async () => {
  await page.waitForTimeout(4500);
  await page.fill('#code', code);
  await page.click('button:has-text("Vérifier le code")');
  await page.waitForSelector('.band:has-text("À vérifier")');
  await page.click('button:has-text("C\'est bien lui, entrer")');
  await page.waitForSelector('text=Entrée acceptée');
});

await etape('Code inconnu refusé', async () => {
  await page.waitForTimeout(4500);
  await page.fill('#code', 'ZZZZZZ');
  await page.click('button:has-text("Vérifier le code")');
  await page.waitForSelector('.band:has-text("Refusé")');
});

await etape('Entrée invité', async () => {
  await page.fill('#in', 'Frère du gérant');
  await page.click('button:has-text("Enregistrer l\'invité")');
  await page.waitForSelector('text=Frère du gérant enregistré');
});

await etape('Espace adhérent avec QR dynamique', async () => {
  await page.goto(lienClient);
  await page.waitForSelector('text=Le QR change dans');
  await page.waitForSelector('text=Renouveler avec Flooz ou T-Money');
});

await etape('Page d\'auto-inscription publique', async () => {
  await page.goto(APP + '/s/salle-demo');
  await page.waitForSelector('h1:has-text("Salle Démo Lomé")');
});

await etape('Connexion du gérant et tableau du jour', async () => {
  await connexion('90000001');
  await page.goto(APP + '/gerant');
  await page.waitForSelector('text=Recettes du jour');
  const recettes = await page.textContent('.kpi b');
  if (!recettes.replace(/\s/g, '').startsWith('9500')) throw new Error('recettes affichées : ' + recettes);
});

for (const onglet of ['Statistiques', 'Relances', 'Ventes', 'Formules', 'Équipe', 'Journal']) {
  await etape(`Gérant : onglet ${onglet}`, async () => {
    await page.click(`.tabs2 button:has-text("${onglet}")`);
    await page.waitForSelector('.card h2');
    await page.waitForTimeout(500);
  });
}

await etape('Gérant : réglages enregistrés', async () => {
  await page.click('.tabs2 button:has-text("Réglages")');
  await page.waitForSelector('text=Réglages de la salle');
  await page.click('button:has-text("Enregistrer")');
  await page.waitForSelector('text=Réglages enregistrés.');
});

await etape('Gérant : clôture de caisse', async () => {
  await page.click('.tabs2 button:has-text("Aujourd\'hui")');
  await page.fill('input[aria-label="Montant compté"]', '7000');
  await page.click('button:has-text("Clôturer")');
  await page.waitForSelector('text=Caisse juste');
});

await etape('Super admin : liste des salles', async () => {
  await connexion('90000000');
  await page.waitForSelector('text=Salles clientes');
  await page.waitForSelector('td:has-text("Salle Démo Lomé")');
});

await navigateur.close();
console.log(etapes.join('\n'));
if (erreurs.length) {
  console.log('\nProblèmes :\n' + [...new Set(erreurs)].join('\n'));
  process.exit(1);
}
console.log('\nParcours complet réussi.');
