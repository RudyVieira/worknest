# WorkNest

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

### Paiement Stripe

Sans clés, tout fonctionne sauf la page de paiement. Pour l'activer, renseignez dans `.env` vos clés de **test**, disponibles dans le [tableau de bord Stripe](https://dashboard.stripe.com/test/apikeys) :

```env
STRIPE_KEY=pk_test_...
STRIPE_SECRET=sk_test_...
STRIPE_WEBHOOK_SECRET=whsec_...
```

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

## Dépannage

**Page sans mise en forme.** Le conteneur `node` n'a pas fini de compiler, ou s'est arrêté en laissant le fichier `public/hot`. Relancez-le avec `docker compose restart node`.

**`Host '…' is not allowed to connect to this MySQL server`, ou `db` reste `unhealthy`.** La première initialisation de MySQL a été interrompue. Recréez la base (son contenu est perdu) : `docker compose down -v`, puis `docker compose up -d` et reprenez à l'étape 3.

**Vous aviez déjà installé une version précédente (MySQL 8.0).** MySQL ne sait pas passer directement de 8.0 à 9.7. Si vos données locales sont sans importance, repartez de zéro avec `docker compose down -v`. Sinon, exportez-les avec `mysqldump` avant de changer de version.

**`vendor/autoload.php` introuvable.** L'installation des dépendances PHP a été interrompue. Relancez `docker compose exec app composer install`.

**Un port est déjà utilisé.** Modifiez le premier nombre de la ligne `ports` concernée dans `docker-compose.yml` (par exemple `"127.0.0.1:8080:80"`).
