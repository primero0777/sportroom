# SportRoom

Contrôle d'accès SaaS pour salles de sport en Afrique francophone, par NT & Co.

Chaque paiement crée un ticket lié à une personne (photo + nom). À l'entrée, le contrôleur scanne le ticket et voit la photo avec un statut vert, orange ou rouge. Plus de contrôle de mémoire, plus d'argent qui se perd entre la caisse et le coffre.

| Dossier | Contenu |
| --- | --- |
| `backend/` | API Laravel 13 (PHP 8.3), prête à l'emploi |
| `frontend/` | Application React (Vite), installable sur téléphone, scan hors ligne |
| `deploy/` | Configuration Nginx, script de mise à jour, sauvegardes |
| `DEPLOIEMENT.md` | Mise en ligne sur un serveur, pas à pas |
| `LANCEMENT.md` | Checklist pour ouvrir la première salle |

## Lancer en local

Prérequis : PHP 8.3+ (extensions sqlite, gd, mbstring), Composer, Node.js 20+.

```bash
# API
cd backend
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate --seed          # base SQLite + données de démonstration
php artisan storage:link
php artisan serve                   # http://localhost:8000

# Application (autre terminal)
cd frontend
npm install
cp .env.example .env
npm run dev                         # http://localhost:5173
```

Comptes de démonstration (mot de passe `demo1234`) :

| Rôle | Téléphone |
| --- | --- |
| Super admin (NT & Co) | 90000000 |
| Gérant | 90000001 |
| Caissier | 90000002 |
| Contrôleur | 90000003 |

Sans clé PayGate, les paiements Flooz / T-Money sont **simulés** : confirmés au bout de 15 secondes. Pratique pour la démo.

La caméra du téléphone ne marche qu'en HTTPS (ou sur `localhost`). Pour tester sur un vrai téléphone en local : `npm run dev -- --host` puis un tunnel HTTPS (ngrok, Cloudflare Tunnel).

## Tests

```bash
cd backend && php artisan test
```

48 scénarios couvrent toute l'application : connexion, inscription, ventes, remises, paiement en plusieurs fois, Mobile Money, QR dynamique, scan, hors ligne, parrainage, gel, annulation, clôture, rôles, isolation entre salles, abonnement SaaS, tâches planifiées. Ils tournent automatiquement sur GitHub à chaque push, sur SQLite et sur MySQL (onglet **Actions**). Le résultat détaillé est aussi écrit dans la branche `ci-rapport`.

## Fonctions

| Domaine | Ce que fait l'application |
| --- | --- |
| Inscription | Par le caissier (photo validée d'office) ou seul via `/s/<salle>` : QR imprimable pour l'accueil, lien à partager en statut WhatsApp. Photo prise en direct par la caméra, jamais depuis la galerie. Parrain facultatif. |
| Validation | Un clic « C'est bien lui » au premier passage en caisse, pendant l'encaissement. |
| Caisse | Recherche nom ou téléphone, formule, remise plafonnée pour le caissier, espèces / Flooz / T-Money, paiement en plusieurs fois, ticket QR + code court, envoi WhatsApp, reçu et carte imprimables. |
| Mobile Money | Demande envoyée au téléphone du client via PayGate Global ; le ticket est créé quand PayGate confirme. Un renouvellement avant la fin s'ajoute à la suite. |
| Espace adhérent `/t/<lien>` | QR dynamique qui change toutes les 30 s (une capture d'écran est refusée), dates, reste à payer, renouvellement Flooz / T-Money. Marche hors ligne avec le dernier ticket connu. |
| Scan | Caméra ou code court, photo + statut + bip, alerte en cas de scans rapprochés, entrées invités tracées, hors ligne avec file d'attente synchronisée. |
| Gérant | Recettes et entrées du jour, clôture de caisse par employé, soldes à encaisser, résumé du soir, statistiques (heures de pointe, jours, recettes, absents, renouvellement), relances, ventes, formules, équipe, réglages, journal. |
| Fiche adhérent | Tickets, paiements et reste dû, historique de présence pour les litiges, gel, annulation, reprise de photo, lien vers son espace. |
| Super admin | Création d'une salle + gérant + formules de départ, essai gratuit, encaissement de l'abonnement, suspension, revenu du mois. |

## Règles d'accès

Logique dans `backend/app/Services/TicketChecker.php`, recopiée dans `frontend/src/regles.js` pour le scan hors ligne. Le QR dynamique suit le même calcul dans `QrDynamique.php` et `frontend/src/qr.js`. Ces paires de fichiers doivent rester identiques.

| Cas | Statut |
| --- | --- |
| Séance ou cours déjà utilisé, carnet vide, ticket expiré ou annulé | Rouge |
| Option « 1 entrée par jour » et déjà entré aujourd'hui | Rouge |
| Solde non payé après le délai fixé par la salle | Rouge |
| QR dynamique périmé (capture d'écran) | Rouge |
| Même ticket scanné deux fois en moins de 60 min (réglable) | Orange, le contrôleur décide après la photo |
| Reste à payer, fin sous 2 jours, ou 2 séances ou moins sur le carnet | Orange, entrée acceptée |
| Sinon (semaine et mois : entrées illimitées par défaut) | Vert |

## Sécurité

- Isolation des salles : chaque requête est filtrée sur la salle de l'employé connecté (`BelongsToSalle`).
- Pas de ticket sans versement confirmé ; vente, versement et ticket dans la même transaction.
- Le retour de PayGate n'est pas signé : l'application revérifie toujours le statut auprès de PayGate.
- Annulation, remboursement, gel et clôture réservés au gérant ; remises du caissier plafonnées.
- Chaque action est écrite dans le journal au nom de l'employé (ou « Client »).
- Salle suspendue ou en fin d'essai : accès bloqué. Employé désactivé : sessions coupées.

## Plus tard

Tourniquet automatique piloté par le scan, application mobile native, un même adhérent dans plusieurs salles.
