# Contrôle d'accès salle de sport : MVP complet

SaaS multi-salles pour les salles de sport en Afrique francophone. Chaque paiement crée un ticket lié à une personne (photo + nom). À l'entrée, le contrôleur scanne le ticket et voit la photo avec un statut vert, orange ou rouge.

- `backend/` : fichiers de l'application Laravel (à copier dans un projet Laravel neuf)
- `frontend/` : application React (Vite), installable sur téléphone (PWA), scan hors ligne

## 1. Installer le backend Laravel

Prérequis : PHP 8.2+, Composer, MySQL (ou SQLite pour tester).

```bash
composer create-project laravel/laravel salle-backend
cd salle-backend
php artisan install:api          # Sanctum (tokens) et routes/api.php
```

Copiez **tout le contenu** du dossier `backend/` dans `salle-backend/` en remplaçant les fichiers existants (`bootstrap/app.php`, `routes/api.php`, `routes/console.php`, `app/Models/User.php`, `database/seeders/DatabaseSeeder.php`).

Ajoutez à votre `.env` les lignes de `backend/.env.ajouts`, réglez la base de données, puis :

```bash
php artisan migrate --seed
php artisan storage:link
php artisan serve                                  # API sur http://localhost:8000/api
php artisan test --filter=TicketCheckerTest        # règles d'accès
```

En production, ajoutez la tâche planifiée (relances, résumé du soir, vérification des paiements) :

```
* * * * * cd /chemin/salle-backend && php artisan schedule:run >> /dev/null 2>&1
```

Comptes de démonstration (mot de passe `demo1234`) :

| Rôle | Téléphone |
| --- | --- |
| Super admin (NT & Co) | 90000000 |
| Gérant | 90000001 |
| Caissier | 90000002 |
| Contrôleur | 90000003 |

## 2. Installer le frontend React

```bash
cd frontend
npm install
cp .env.example .env             # VITE_API_URL=http://localhost:8000/api
npm run dev                      # http://localhost:5173
```

La caméra demande du HTTPS sur téléphone (ou `localhost`). Pour tester en local : `npm run dev -- --host` puis un tunnel HTTPS (ngrok, Cloudflare Tunnel). En production : `npm run build` et servez `dist/` avec toutes les routes renvoyées vers `index.html`.

## 3. Brancher les services

**PayGate Global (Flooz, T-Money).** Créez un compte marchand sur paygateglobal.com, mettez la clé dans `PAYGATE_API_KEY` et déclarez l'URL de retour `https://votre-api/api/paygate/callback` dans le tableau de bord. Sans clé, l'application tourne en **mode simulation** : chaque paiement Mobile Money est confirmé au bout de 15 secondes, pratique pour la démo. Le retour de PayGate n'est pas signé, donc l'application revérifie toujours le statut auprès de PayGate avant de créer un ticket. Vérifiez les endpoints dans le guide d'intégration de votre tableau de bord avant la mise en production.

**WhatsApp.** Sans configuration, l'application prépare des liens `wa.me` : le gérant envoie relances et résumé d'un clic. Pour l'envoi automatique, il faut l'API WhatsApp Cloud de Meta (`WHATSAPP_TOKEN`, `WHATSAPP_PHONE_ID`) et deux modèles de message approuvés :

- `relance_abonnement` : variables {{1}} prénom, {{2}} formule, {{3}} date de fin, {{4}} salle
- `resume_du_soir` : variables {{1}} salle, {{2}} recettes, {{3}} entrées, {{4}} écart, {{5}} à renouveler

## Fonctions

| Domaine | Ce que fait l'application |
| --- | --- |
| Inscription | Par le caissier (photo validée d'office) ou seul via `/s/<slug>` (QR de l'accueil, statut WhatsApp). Photo prise en direct par la caméra, jamais depuis la galerie. Parrain facultatif. |
| Validation | Un clic « C'est bien lui » au premier passage en caisse, pendant l'encaissement. |
| Caisse | Recherche nom ou téléphone, formule, remise limitée pour le caissier, espèces / Flooz / T-Money, paiement en plusieurs fois, ticket QR + code court, envoi WhatsApp, reçu et carte imprimables. |
| Mobile Money | Demande envoyée au téléphone du client, la caisse attend la validation. Renouvellement possible par le client depuis son espace. Un renouvellement avant la fin s'ajoute à la suite. |
| Espace adhérent `/t/<lien>` | QR dynamique qui change toutes les 30 s (une capture d'écran ne marche pas), dates, solde, renouvellement Flooz / T-Money. Marche hors ligne avec le dernier ticket connu. |
| Scan | Caméra ou code court, photo + statut + bip, alerte en cas de scans rapprochés, entrées invités tracées, mode hors ligne avec file d'attente synchronisée. |
| Gérant | Recettes et entrées du jour, clôture de caisse par employé, soldes à encaisser, résumé du soir, statistiques (heures de pointe, jours, recettes, absents, taux de renouvellement), relances, ventes et annulations, gel d'abonnement, formules, équipe, réglages, journal. |
| Fiche adhérent | Tickets, paiements avec reste dû, historique de présence pour les litiges, gel, annulation (gérant), reprise de photo, lien vers son espace. |
| Super admin | Création d'une salle + gérant + formules de départ, essai gratuit, encaissement de l'abonnement, suspension, revenu du mois. |

## Règles d'accès

Logique dans `backend/app/Services/TicketChecker.php`, recopiée dans `frontend/src/regles.js` pour le hors ligne. Le QR dynamique suit le même calcul dans `QrDynamique.php` et `frontend/src/qr.js`. Ces paires de fichiers doivent rester identiques.

| Cas | Statut |
| --- | --- |
| Séance ou cours déjà utilisé, carnet vide, ticket expiré ou annulé | Rouge |
| Option « 1 entrée par jour » et déjà entré aujourd'hui | Rouge |
| Solde non payé après le délai fixé par la salle | Rouge |
| QR dynamique périmé (capture d'écran) | Rouge |
| Même ticket scanné deux fois en moins de 60 min (réglable) | Orange, le contrôleur décide après la photo |
| Reste à payer, fin sous 2 jours, ou 2 séances ou moins sur le carnet | Orange, entrée acceptée |
| Sinon (semaine et mois : entrées illimitées par défaut) | Vert |

## Sécurité et traçabilité

- Isolation des salles : trait `BelongsToSalle` (filtre automatique sur `salle_id`).
- Pas de ticket sans versement confirmé ; vente, versement et ticket dans la même transaction.
- Annulation, remboursement, gel et clôture réservés au gérant ; remises du caissier plafonnées.
- Chaque action est écrite dans la table `journal` au nom de l'employé (ou « Client »).
- Une salle suspendue ou en fin d'essai est bloquée (code 402).
- Employé désactivé : ses sessions sont coupées.

## Plus tard

Tourniquet automatique piloté par le scan, application mobile native, plusieurs salles pour un même adhérent.
