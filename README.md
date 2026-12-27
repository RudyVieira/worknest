# WorkNest

[![Tests](https://github.com/RudyVieira/worknest/actions/workflows/tests.yml/badge.svg?branch=main)](https://github.com/RudyVieira/worknest/actions/workflows/tests.yml)

Application de réservation d'espaces de coworking : catalogue avec carte, réservation par créneau et par nombre de personnes, paiement Stripe, factures, et back-office pour les administrateurs et les propriétaires d'espaces.

**Technologies** : PHP 8.5, Laravel 13, Filament 5, Tailwind CSS 4, Alpine.js, Vite 8, MySQL 9.7 LTS, Redis 8, Docker.

## Installation

Prérequis : [Docker Desktop](https://www.docker.com/products/docker-desktop/) (ou Docker Engine avec Compose v2) et Git. PHP, Composer et Node ne sont pas nécessaires sur votre machine.

```bash
git clone https://github.com/RudyVieira/worknest.git
cd worknest

# 1. Configuration (sous Windows PowerShell : Copy-Item .env.docker .env)
cp .env.docker .env

# 2. Construire et démarrer les conteneurs
docker compose up -d --build

# 3. Dépendances PHP, clé de chiffrement, base de données d'exemple, lien vers les images
docker compose exec app composer install
docker compose exec app php artisan key:generate
docker compose exec app php artisan migrate --seed
docker compose exec app php artisan storage:link
```

Le conteneur `node` installe les dépendances JavaScript et compile les styles tout seul. Attendez que `docker compose logs node` affiche `VITE … ready`, puis ouvrez <http://localhost:8000>.

Au premier démarrage, l'initialisation de MySQL peut prendre plusieurs minutes. N'interrompez pas `docker compose up` pendant ce temps : une base à moitié initialisée doit être recréée (voir [Dépannage](#dépannage)).

### Comptes d'exemple

Le mot de passe est `password` pour les trois comptes.

| Rôle | Adresse e-mail | Accès |
| --- | --- | --- |
| Administrateur | `admin@worknest.com` | Site et back-office complet (`/admin`) |
| Propriétaire | `owner@worknest.com` | Site et back-office de ses espaces (`/admin`) |
| Client | `test@example.com` | Site et réservations |

### Inscription et données personnelles

Un nouveau client doit confirmer son adresse e-mail avant de réserver. Les e-mails ne partent pas en développement : ils sont écrits dans `storage/logs/laravel.log`. Pour retrouver le dernier lien de confirmation :

```bash
docker compose exec app sh -c "grep -o 'http[^] ]*/verify-email/[^] )]*' storage/logs/laravel.log | grep -v amp | tail -1"
```

Pour envoyer de vrais e-mails, renseignez les variables `MAIL_*` dans `.env`.

Un client peut supprimer son compte depuis son profil, et un administrateur peut effacer les données d'un utilisateur qui le demande. Le nom et l'adresse e-mail sont effacés. Les réservations passées restent, sans nom, et les factures gardent le leur, comme la loi l'exige.

### Paiement Stripe

Sans clés, tout fonctionne sauf la page de paiement. Pour l'activer, renseignez dans `.env` vos clés de **test**, disponibles dans le [tableau de bord Stripe](https://dashboard.stripe.com/test/apikeys) :

```env
STRIPE_KEY=pk_test_...
STRIPE_SECRET=sk_test_...
STRIPE_WEBHOOK_SECRET=whsec_...
```

### Règles de réservation

| Règle | Valeur | Réglage dans `.env` |
| --- | --- | --- |
| Délai pour payer avant que les places soient libérées | 30 minutes | `BOOKING_PAYMENT_DELAY` |
| Annulation d'une réservation payée avec remboursement intégral | jusqu'à 24 h avant le début | `BOOKING_REFUND_HOURS` |

Les places sont libérées dès que le délai est dépassé. La commande `reservations:expire` annule ensuite la réservation et ferme son paiement Stripe. Elle est planifiée chaque minute : hors de la démo, un serveur doit donc faire tourner `php artisan schedule:work`. En développement, lancez-la à la main si besoin :

```bash
docker compose exec app php artisan reservations:expire
```

Le remboursement part automatiquement vers la carte du client. Un paiement qui arrive après la libération des places est aussi remboursé. Si une banque refuse un remboursement, il apparaît « échoué » dans les réservations du back-office et doit être fait autrement.

Les réservations payées d'exemple n'ont pas de vrai paiement Stripe : hors de la démo, qui simule leur remboursement, elles ne peuvent pas être annulées.

### Factures

Chaque paiement crée une facture PDF, et chaque remboursement un avoir. Le client les télécharge depuis sa réservation, l'administrateur et le propriétaire depuis le back-office. Les documents sont numérotés sans trou, par année (`F-2026-000001`, `A-2026-000001`).

Renseignez le vendeur dans `.env` avec les variables `INVOICE_SELLER_*` (nom, forme juridique, adresse, SIRET, n° de TVA, e-mail). Les prix affichés comprennent la TVA au taux `INVOICE_VAT_RATE` (20 par défaut, 0 en franchise de TVA). Une facture déjà émise ne change plus, même si ces réglages, l'espace ou le client sont modifiés.

L'application ne demande pas l'adresse postale du client. Avant un usage commercial réel, faites valider les mentions des factures par un comptable.

## Démo en ligne

Avec `DEMO_MODE=true`, l'application devient une démo publique où tout est accessible, sans risque :

- **Un bandeau connecte en un clic** comme client, propriétaire ou administrateur.
- **Chaque visiteur a ses propres données.** Sa première action crée une copie temporaire d'une base SQLite d'exemple. Lui seul voit ses modifications, et la copie est effacée après deux heures sans activité.
- **Aucune donnée réelle n'est utilisée.** La base configurée dans `DB_CONNECTION` n'est jamais ouverte.
- **Aucun débit n'est possible.** Seules les clés Stripe de test sont acceptées, les autres sont ignorées.
- **Ni e-mail ni fichier.** Les e-mails ne partent pas et l'envoi de fichiers est bloqué.

### Installer la démo sur un serveur

Prérequis : Docker avec Compose v2, et un nom de domaine qui pointe vers le serveur. Prévoyez 2 Go de mémoire pour construire les images.

```bash
git clone https://github.com/RudyVieira/worknest.git
cd worknest
cp .env.demo.example .env.demo

# Générer une clé, à coller dans APP_KEY
echo "base64:$(openssl rand -base64 32)"

# Renseigner APP_URL, APP_KEY et les clés Stripe de test
nano .env.demo

docker compose -f docker-compose.demo.yml up -d --build
```

La démo écoute sur `127.0.0.1:8080` (modifiable avec la variable d'environnement `DEMO_PORT`). Elle n'est pas visible d'Internet tant qu'un serveur HTTPS ne la relaie pas. Avec [Caddy](https://caddyserver.com/), qui obtient le certificat tout seul, trois lignes suffisent dans `/etc/caddy/Caddyfile` :

```caddyfile
worknest.example.com {
    reverse_proxy 127.0.0.1:8080
}
```

HTTPS est obligatoire : sans lui, les navigateurs refusent les cookies et la connexion échoue.

### Webhook Stripe

Dans le [tableau de bord Stripe](https://dashboard.stripe.com/test/webhooks), en mode test, ajoutez un point de terminaison `https://votre-domaine/webhook/stripe` pour les événements `payment_intent.succeeded`, `refund.updated` et `refund.failed`. Copiez son secret `whsec_…` dans `STRIPE_WEBHOOK_SECRET`.

### Mettre à jour la démo

```bash
git pull
docker compose -f docker-compose.demo.yml up -d --build
```

Les démos en cours sont alors effacées. La base d'exemple est aussi reconstruite chaque nuit à 4 h, pour que ses dates restent actuelles.

### Essayer la démo en développement

Ajoutez `DEMO_MODE=true` dans `.env`, puis lancez `docker compose exec app php artisan demo:refresh`. Votre base MySQL n'est pas modifiée. Retirez la ligne pour revenir au fonctionnement normal.

## Services

| Service | Rôle | Adresse locale |
| --- | --- | --- |
| `web` | Nginx | <http://localhost:8000> |
| `app` | PHP-FPM et Laravel | |
| `queue` | Tâches en arrière-plan | |
| `node` | Vite (compilation des styles et scripts) | <http://localhost:5173> |
| `db` | MySQL | `localhost:3307` |
| `redis` | Cache, sessions et files d'attente | `localhost:6379` |

`vendor/` et `node_modules/` sont stockés dans des volumes Docker, et non dans le dossier du projet : sous Windows et macOS, les écrire sur le disque de la machine est trop lent et fait échouer `composer install`. Relancez `docker compose exec app composer install` lorsque `composer.lock` change.

## Commandes utiles

```bash
docker compose exec app php artisan test                  # lancer les tests
docker compose exec app php artisan migrate:fresh --seed  # repartir de données neuves
docker compose exec app php artisan optimize:clear        # vider les caches
docker compose logs -f app                                # suivre les journaux
docker compose down                                       # arrêter
docker compose down -v                                    # arrêter et EFFACER la base de données
```

Les ports ne sont accessibles que depuis votre machine.

Les tests utilisent une base SQLite en mémoire et refusent de démarrer sur une autre base.

GitHub Actions les lance à chaque envoi sur `main` et `dev` et à chaque *pull request*. Il vérifie aussi les migrations sur MySQL, les failles connues des dépendances et le démarrage de la démo avec ses images de production.

## Dépannage

**Page sans mise en forme.** Le conteneur `node` n'a pas fini de compiler, ou s'est arrêté en laissant le fichier `public/hot`. Relancez-le avec `docker compose restart node`.

**`Host '…' is not allowed to connect to this MySQL server`, ou `db` reste `unhealthy`.** La première initialisation de MySQL a été interrompue. Recréez la base (son contenu est perdu) : `docker compose down -v`, puis `docker compose up -d` et reprenez à l'étape 3.

**Vous aviez déjà installé une version précédente (MySQL 8.0).** MySQL ne sait pas passer directement de 8.0 à 9.7. Si vos données locales sont sans importance, repartez de zéro avec `docker compose down -v`. Sinon, exportez-les avec `mysqldump` avant de changer de version.

**`vendor/autoload.php` introuvable.** L'installation des dépendances PHP a été interrompue. Relancez `docker compose exec app composer install`.

**Un port est déjà utilisé.** Modifiez le premier nombre de la ligne `ports` concernée dans `docker-compose.yml` (par exemple `"127.0.0.1:8080:80"`).
