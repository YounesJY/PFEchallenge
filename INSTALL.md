# Installation

Guide d'installation reproductible, testé depuis un clone propre (niveau 5).

## 1. Prérequis

| Outil | Version | Vérification |
|---|---|---|
| Docker Engine | ≥ 24 | `docker version` |
| Docker Compose v2 | ≥ 2.20 | `docker compose version` |
| Ports libres | 8000 | `ss -ltn \| grep 8000` |

Aucun PHP, Composer ou MySQL n'est nécessaire sur l'hôte : tout s'exécute dans les conteneurs.

Si `docker compose` n'est pas disponible :

```bash
sudo apt install docker-compose
# ou, sans droits root, déposer le binaire dans ~/.docker/cli-plugins/docker-compose
mkdir -p ~/.docker/cli-plugins
curl -SL -o ~/.docker/cli-plugins/docker-compose \
  https://github.com/docker/compose/releases/latest/download/docker-compose-linux-x86_64
chmod +x ~/.docker/cli-plugins/docker-compose
```

## 2. Démarrage en une commande

```bash
git clone <dépôt> mediatheque && cd mediatheque
docker compose up -d --build
```

Le point d'entrée du conteneur `app` :

1. attend que MySQL réponde (`SELECT 1`) ;
2. installe les dépendances Composer si `vendor/` est absent ;
3. applique les migrations Doctrine (`RUN_MIGRATIONS=1`) ;
4. prépare la base de test `mediatheque_test` (les mêmes migrations) ;
5. charge les fixtures de démonstration sur les deux bases (`LOAD_FIXTURES=1`) ;
6. en mode `prod`, vide et reconstruit les caches puis compile les assets AssetMapper ;
7. lance le serveur PHP intégré sur `0.0.0.0:8000`.

La pile comprend trois conteneurs : `app` (serveur PHP), `db` (MySQL) et `worker`
(`messenger:consume`, pour les imports par lot). Le worker attend que `/health` réponde avant
de consommer. Au-delà de cinq ISBN, l'import passe par la file ; en dessous, il reste dans la
requête.

L'application démarre en **production** par défaut : pas de barre de debug, pages d'erreur
françaises, assets servis comme fichiers statiques. Pour développer :

```bash
MEDIATHEQUE_ENV=dev MEDIATHEQUE_DEBUG=1 docker compose up -d
```

Dans ce mode, les templates sont relus à chaque requête ; en production, un changement de
template ou de configuration exige `docker compose restart app` (ou
`docker compose exec app php bin/console cache:clear`).

La création de `mediatheque_test` et les droits de l'utilisateur applicatif sont assurés par
`docker/mysql-init.sh`, exécuté par MySQL **uniquement sur un volume vierge**.

Suivre l'avancement :

```bash
docker compose logs -f app
```

L'application répond sur <http://localhost:8000>, le tableau de bord sur <http://localhost:8000/admin>
et l'état du service sur <http://localhost:8000/health>.

## 3. Données de démonstration

Les fixtures créent :

| Objet | Volume |
|---|---|
| Sites | 2 (Médiathèque du Centre, Médiathèque du Nord) |
| Catégories | 22 (5 racines + 17 sous-catégories) |
| Formules | 4 (JEUNE, ADULTE, ETUDIANT, PREMIUM) |
| Œuvres | 300 |
| Éditions | 400 |
| Exemplaires | 700 |
| Contributeurs | 180 |
| Adhérents | 200 |
| Prêts | 60 en cours + 200 retournés |
| Réservations | 45 (en attente, prêtes, honorées, expirées, annulées) |
| Transferts | 16 |
| Pénalités | 26 (dont 11 actives) |
| Comptes | 8 : 2 professionnels, `adherent@mediatheque.test` et 5 adhérents (`password` pour tous) |
| Journal d'import | 12 entrées |

Recharger les données :

```bash
docker compose exec app php bin/console doctrine:fixtures:load -n --env=dev
```

## 4. Commandes utiles

```bash
docker compose exec app php bin/console about
docker compose exec app php bin/console doctrine:migrations:migrate -n
docker compose exec app php bin/console doctrine:schema:validate
docker compose exec app php bin/phpunit
docker compose exec app php bin/console lint:twig templates/
docker compose exec app php bin/console debug:router
```

## 5. Tests

| Suite | Base de données | Contenu |
|---|---|---|
| `tests/Unit` | non | règles dérivées (retard, disponibilité, mise de côté), slugs, libellés, gardes de `LoanService`, ISBN, client et importeur Open Library |
| `tests/Integration` | non | exécute les fixtures en mémoire et vérifie les métadonnées Doctrine (colonnes obligatoires, longueurs, unicité) |
| `tests/Functional` | oui (`mediatheque_test`) | accueil, `/health`, chaque écran du back-office, catalogue public et réservation, espace adhérent (prolongation, annulation), import Open Library avec client simulé, parcours prêt → retour → file FIFO → suspension → transfert. Ces tests sont **ignorés** avec un message explicite si MySQL ne répond pas. |

La base `mediatheque_test` (voir `.env.test`) est créée et migrée automatiquement au
démarrage, et remplie de fixtures si `LOAD_FIXTURES=1`.

```bash
docker compose exec app php bin/phpunit
docker compose exec app php bin/phpunit tests/Unit
docker compose exec app php bin/phpunit tests/Integration
docker compose exec app php bin/phpunit tests/Functional
```

## 6. Réinitialiser

```bash
docker compose down -v      # supprime les conteneurs et le volume MySQL
docker compose up -d --build
```

## 7. Dépannage

| Symptôme | Cause probable | Solution |
|---|---|---|
| `app` redémarre en boucle | MySQL pas encore prêt | attendre jusqu'à 2 minutes, `docker compose logs db` |
| `Connection refused` sur `/health` | base absente ou migrations non appliquées | `docker compose exec app php bin/console doctrine:migrations:migrate -n` |
| Port 8000 occupé | autre service local | changer `APP_PORT` dans `.env` (lu par Compose), ou lancer `APP_PORT=8080 docker compose up -d` |
| Première construction très lente | téléchargement des images | relancer `docker compose up -d --build` (les couches sont en cache) |
| `Access denied … mediatheque_test` | volume MySQL antérieur à `docker/mysql-init.sh` | `docker compose down -v` puis `up`, ou créer la base à la main (voir ci-dessous) |
| Les imports par lot restent en attente | worker arrêté | `docker compose logs worker`, `docker compose restart worker` |

Créer la base de test sur un volume existant :

```bash
# mot de passe root par défaut : root (voir .env)
docker compose exec db mysql -uroot -proot -e \
  "CREATE DATABASE IF NOT EXISTS mediatheque_test; GRANT ALL PRIVILEGES ON mediatheque_test.* TO 'app'@'%';"
docker compose exec app php bin/console doctrine:migrations:migrate -n --env=test
docker compose exec app php bin/console doctrine:fixtures:load -n --env=test
```

## 8. Variables d'environnement

Voir `.env.example`. Docker Compose lit **`.env`** pour les valeurs d'interpolation
(`APP_PORT`, `MYSQL_*`, `MEDIATHEQUE_ENV`, `MEDIATHEQUE_DEBUG`, `RUN_MIGRATIONS`,
`LOAD_FIXTURES`). `.env.local` n'est lu que par Symfony (console et application), pas par
Compose. `MEDIATHEQUE_ENV` vaut `prod` par défaut ; `APP_ENV`/`APP_DEBUG` ne concernent que la
console Symfony. Pour un réglage ponctuel sans toucher aux fichiers :
`APP_PORT=8080 docker compose up -d`.
