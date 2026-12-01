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
cp .env.example .env.local          # facultatif : valeurs par défaut utilisables telles quelles
docker compose up -d --build
```

Le point d'entrée du conteneur `app` :

1. attend que MySQL réponde (`SELECT 1`) ;
2. installe les dépendances Composer si `vendor/` est absent ;
3. applique les migrations Doctrine (`RUN_MIGRATIONS=1`) ;
4. charge les fixtures de démonstration (`LOAD_FIXTURES=1`) ;
5. prépare la base de test `mediatheque_test` ;
6. lance le serveur PHP intégré sur `0.0.0.0:8000`.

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
| Comptes | 2 professionnels + 5 adhérents (`password` pour tous) |
| Journal d'import | 12 entrées |

Recharger les données :

```bash
docker compose exec app php bin/console doctrine:fixtures:load -n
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
| `tests/Unit` | non | règles dérivées (retard, disponibilité, mise de côté), slugs, libellés français |
| `tests/Integration` | non | exécute les fixtures en mémoire et vérifie les métadonnées Doctrine (colonnes obligatoires, longueurs, unicité) |
| `tests/Functional` | oui (`mediatheque_test`) | accueil, `/health`, un test de fumée par écran du back-office |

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
| `app` redémarre en boucle | MySQL pas encore prêt | attendre 30 s, `docker compose logs db` |
| `Connection refused` sur `/health` | base absente ou migrations non appliquées | `docker compose exec app php bin/console doctrine:migrations:migrate -n` |
| Port 8000 occupé | autre service local | changer `APP_PORT` dans `.env.local` |
| Première construction très lente | téléchargement des images | relancer `docker compose up -d --build` (les couches sont en cache) |

## 8. Variables d'environnement

Voir `.env.example` : `APP_PORT`, `APP_ENV`, `APP_SECRET`, `MYSQL_DATABASE`, `MYSQL_USER`,
`MYSQL_PASSWORD`, `MYSQL_ROOT_PASSWORD`, `RUN_MIGRATIONS`, `LOAD_FIXTURES`.
