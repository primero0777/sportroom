# Mettre SportRoom en ligne

Ce guide installe l'application sur un serveur Linux (VPS Ubuntu 24.04) avec un nom de domaine. Le front et l'API sont servis par le même domaine, ce qui évite tout problème de CORS. Comptez environ une heure la première fois.

## 1. Ce qu'il faut acheter

| Élément | Exemple | Pourquoi |
| --- | --- | --- |
| Un VPS | 2 Go de RAM, Ubuntu 24.04 (Contabo, Hostinger, OVH, DigitalOcean...) | Fait tourner l'API, la base et les tâches planifiées |
| Un nom de domaine | `sportroom.tg` ou `app.ntco.tg` | Le HTTPS est obligatoire : sans lui, la caméra du téléphone ne s'ouvre pas |
| Un compte marchand PayGate Global | paygateglobal.com | Encaissements Flooz et T-Money |

Un hébergement mutualisé est possible s'il propose PHP 8.3, SSH, Composer et les tâches cron, mais le VPS est plus simple à maîtriser.

Faites pointer le domaine (enregistrement A) vers l'adresse IP du VPS.

## 2. Installer les logiciels

```bash
sudo apt update && sudo apt upgrade -y
sudo apt install -y nginx mysql-server git unzip curl certbot python3-certbot-nginx \
  php8.3-fpm php8.3-cli php8.3-mysql php8.3-mbstring php8.3-xml php8.3-curl php8.3-gd php8.3-zip php8.3-bcmath php8.3-sqlite3
curl -sS https://getcomposer.org/installer | php && sudo mv composer.phar /usr/local/bin/composer
curl -fsSL https://deb.nodesource.com/setup_22.x | sudo -E bash - && sudo apt install -y nodejs
```

Si `php8.3` n'est pas proposé, ajoutez d'abord le dépôt : `sudo add-apt-repository ppa:ondrej/php`.

## 3. Créer la base de données

```bash
sudo mysql
```

```sql
CREATE DATABASE sportroom CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'sportroom'@'localhost' IDENTIFIED BY 'UN_MOT_DE_PASSE_LONG';
GRANT ALL ON sportroom.* TO 'sportroom'@'localhost';
EXIT;
```

## 4. Récupérer le code

```bash
sudo mkdir -p /var/www && cd /var/www
sudo git clone https://github.com/primero0777/sportroom.git
sudo chown -R www-data:www-data sportroom
```

Si le dépôt est privé, utilisez un jeton d'accès GitHub ou une clé de déploiement.

## 5. Configurer l'API

```bash
cd /var/www/sportroom/backend
sudo -u www-data composer install --no-dev --optimize-autoloader
sudo -u www-data cp .env.example .env
sudo -u www-data php artisan key:generate
sudo -u www-data nano .env
```

Dans `.env`, changez au minimum :

```
APP_ENV=production
APP_DEBUG=false
APP_URL=https://app.example.com
FRONTEND_URL=https://app.example.com

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=sportroom
DB_USERNAME=sportroom
DB_PASSWORD=UN_MOT_DE_PASSE_LONG

PAYGATE_API_KEY=votre_cle_paygate
```

Puis :

```bash
sudo -u www-data php artisan migrate --force        # sans --seed : pas de comptes de démo en production
sudo -u www-data php artisan storage:link
sudo -u www-data php artisan sportroom:admin 9XXXXXXX   # votre numéro, puis un mot de passe
sudo -u www-data php artisan config:cache
sudo -u www-data php artisan route:cache
```

## 6. Construire l'application

```bash
cd /var/www/sportroom/frontend
sudo -u www-data npm ci
sudo -u www-data npm run build      # utilise .env.production : API sur /api
```

## 7. Configurer Nginx et le HTTPS

```bash
sudo cp /var/www/sportroom/deploy/nginx.conf /etc/nginx/sites-available/sportroom
sudo nano /etc/nginx/sites-available/sportroom      # remplacez app.example.com par votre domaine
sudo ln -s /etc/nginx/sites-available/sportroom /etc/nginx/sites-enabled/
sudo rm -f /etc/nginx/sites-enabled/default
sudo nginx -t && sudo systemctl reload nginx
sudo certbot --nginx -d app.example.com             # HTTPS gratuit, renouvelé automatiquement
```

Ouvrez `https://app.example.com` : la page de connexion s'affiche. `https://app.example.com/up` doit répondre.

## 8. Tâches planifiées et sauvegardes

```bash
sudo crontab -u www-data -e
```

Ajoutez :

```
* * * * * cd /var/www/sportroom/backend && php artisan schedule:run >> /dev/null 2>&1
```

Les tâches lancées : relances WhatsApp (9 h), résumé du soir (21 h 30), vérification des paiements Mobile Money en attente (toutes les 5 min).

Puis, pour les sauvegardes, en root (`sudo crontab -e`) :

```
0 2 * * * bash /var/www/sportroom/deploy/sauvegarde.sh
```

Copiez de temps en temps `/var/backups/sportroom` hors du serveur (Google Drive, disque externe) : une sauvegarde sur le même serveur ne protège pas d'une panne du serveur.

## 9. Brancher PayGate Global

1. Dans le tableau de bord PayGate, récupérez la clé API et mettez-la dans `PAYGATE_API_KEY`.
2. Déclarez l'URL de retour : `https://app.example.com/api/paygate/callback`.
3. Relancez `php artisan config:cache`.
4. Faites un vrai paiement de 100 F avec votre propre numéro Flooz, puis T-Money, et vérifiez que le ticket se crée.

Avant ce test, relisez le guide d'intégration de votre tableau de bord PayGate : l'application utilise `POST /api/v1/pay` pour demander le paiement et `POST /api/v2/status` pour le vérifier (`app/Services/PayGate.php`).

## 10. WhatsApp automatique (facultatif)

Sans configuration, tout marche avec des liens « clic pour envoyer ». Pour l'envoi automatique, il faut un compte WhatsApp Business sur la plateforme Meta (WhatsApp Cloud API), un numéro dédié, et deux modèles de message approuvés par Meta :

- `relance_abonnement` : {{1}} prénom, {{2}} formule, {{3}} date de fin, {{4}} salle
- `resume_du_soir` : {{1}} salle, {{2}} recettes, {{3}} entrées, {{4}} écart, {{5}} à renouveler

Renseignez ensuite `WHATSAPP_TOKEN` et `WHATSAPP_PHONE_ID` dans `.env`.

## Mettre à jour après un changement

Après chaque push sur GitHub (une fois les tests verts dans l'onglet Actions) :

```bash
sudo -u www-data bash /var/www/sportroom/deploy/deployer.sh
```

## En cas de problème

| Symptôme | Où regarder |
| --- | --- |
| Erreur 500 | `backend/storage/logs/laravel.log` |
| Page blanche | `frontend/dist` existe-t-il ? `npm run build` |
| Photos qui ne s'affichent pas | `php artisan storage:link`, et `APP_URL` en https |
| La caméra ne s'ouvre pas | Le site doit être en HTTPS |
| Paiement Mobile Money bloqué « en attente » | Clé PayGate, URL de retour, et le cron `schedule:run` |
| « Abonnement de la salle expiré » | Super admin : encaisser l'abonnement de la salle |
