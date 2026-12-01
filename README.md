# Réseau de médiathèques — PFE Challenge (Sujet 4)

Application de gestion d'un réseau de **deux médiathèques de quartier** : catalogue (œuvres, éditions, exemplaires), adhérents et formules d'abonnement, prêts, retours, prolongations, réservations avec file d'attente, pénalités et circulation des exemplaires entre sites.

- **Stack imposée :** Symfony 7.4 · PHP 8.4 · MySQL 8.4 · Doctrine ORM + Migrations
- **Front :** Twig · Symfony UX (Stimulus + Turbo) · AssetMapper · Bootstrap 5.3
- **Runtime :** Docker Compose (PHP 8.4 Alpine + MySQL 8.4)
- **Échéance :** mercredi 2 décembre 2026, 22h00 (heure du Maroc)

## Démarrage rapide

```bash
# 1. Compose v2 (une seule fois sur l'hôte)
sudo apt install docker-compose        # ou binaire dans ~/.docker/cli-plugins/

# 2. Construire et lancer (migrations + fixtures automatiques)
docker compose up -d --build

# 3. Ouvrir
#    Application    : http://localhost:8000
#    Back-office    : http://localhost:8000/admin
#    État du service: http://localhost:8000/health
```

Détails, dépannage et variables d'environnement : `INSTALL.md`.

## Niveaux

| Niveau | État | Contenu |
|---|---|---|
| 1 — Modéliser | livré* | 17 entités + 16 énumérations, migration initiale, ~3 000 objets de fixtures, back-office CRUD |
| 2 — Règles | à venir | Quotas par formule, file FIFO, prolongation bloquée, pénalités, états des exemplaires, transactions |
| 3 — Produit | à venir | Rôles et authentification, catalogue public, espace adhérent, statistiques |
| 4 — API externe | à venir | Import Open Library par ISBN (unitaire et par lot) |
| 5 — Livrer | partiel | `docker compose up` + migrations/fixtures automatiques, `INSTALL.md` rédigé |

\* Le niveau 1 est complet côté code. La vérification bout-en-bout sur MySQL (migration,
`fixtures:load`, `schema:validate` en synchro) n'a pas pu être exécutée sur le poste de
développement : l'image `mysql:8.4` n'a pas fini de se télécharger (lien à ~30 Ko/s). Les
fixtures sont validées par un test d'intégration sans base (voir « Tests »).

## Ce que fait le back-office

| Écran | Route | Opérations |
|---|---|---|
| Tableau de bord | `/admin` | compteurs, prêts en cours par site, file de réservations, exemplaires à surveiller |
| Œuvres | `/admin/works` | CRUD complet (pagination 30) |
| Éditions | `/admin/editions` | CRUD complet, ISBN-13 |
| Exemplaires | `/admin/copies` | CRUD complet, site propriétaire / site actuel, état, prêtabilité |
| Catégories | `/admin/categories` | CRUD complet, arbre parent/enfants |
| Adhérents | `/admin/members` | CRUD complet, formule, dates d'abonnement |
| Formules | `/admin/subscription-plans` | CRUD complet : quotas, durées, prolongations, cotisation |
| Sites | `/admin/sites` | CRUD complet |
| Prêts, réservations, transferts, pénalités | `/admin/loans`, `/admin/reservations`, `/admin/transfers`, `/admin/penalties` | listes en lecture seule (l'écriture passe par les services métier du niveau 2) |

Toutes les listes sont paginées et triées du plus récent au plus ancien.

## Tests

```bash
docker compose exec app php bin/phpunit                        # tout
docker compose exec app php bin/phpunit tests/Unit             # sans base
docker compose exec app php bin/phpunit tests/Integration      # fixtures en mémoire, sans base
```

- `tests/Unit/` : génération de slugs, disponibilité d'un exemplaire, retard dérivé,
  expiration d'une mise de côté, libellés français de chaque cas d'énumération.
- `tests/Integration/FixturesIntegrityTest.php` : exécute les trois jeux de fixtures dans un
  `ObjectManager` en mémoire et vérifie, via les métadonnées Doctrine, qu'aucune colonne
  obligatoire n'est vide, qu'aucune chaîne ne dépasse sa colonne et qu'aucune contrainte
  d'unicité n'est violée.
- `tests/Functional/` : accueil, `/health`, et un test de fumée de chaque écran du
  back-office (nécessite la base de test).

## Documentation

- [`docs/MODELE.md`](docs/MODELE.md) — modèle de données (ERD Mermaid) et justification des choix
- [`docs/DECISIONS.md`](docs/DECISIONS.md) — journal daté des décisions et réponses aux cinq « Questions à trancher »
- [`docs/HANDOFF.md`](docs/HANDOFF.md) — état d'avancement pour la session suivante
- [`INSTALL.md`](INSTALL.md) — installation reproductible
- [`AGENTS.md`](AGENTS.md) — règles de travail, invariants du domaine, commandes

## Structure

```
src/
  Entity/        17 entités (Work → Edition → Copy, Member, Loan, Reservation, …)
  Enum/          16 énumérations avec libellés français
  Repository/    repositories + requêtes du tableau de bord (FIFO calculé, retards)
  Service/       règles métier (niveau 2)
  Controller/    HomeController, HealthController, Admin/*Controller
  Form/          formulaires du back-office (libellés français)
  DataFixtures/  ReferenceFixtures → CatalogFixtures → CirculationFixtures
migrations/      migration initiale
templates/       base, accueil, admin/ (layout, tableau de bord, 7 CRUD, 4 listes)
tests/           Unit, Integration, Functional
```

## Commandes

```bash
docker compose up -d --build                                  # démarrer
docker compose logs -f app                                    # logs applicatifs
docker compose exec app php bin/console <commande>            # console Symfony
docker compose exec app php bin/console doctrine:migrations:migrate -n
docker compose exec app php bin/console doctrine:fixtures:load -n
docker compose exec app php bin/console doctrine:schema:validate
docker compose exec app php bin/console lint:twig templates/
docker compose exec app php bin/phpunit                       # tests
docker compose down                                           # arrêter (données conservées)
docker compose down -v                                        # arrêter et effacer la base
```

## Sujet

Énoncé complet : [`docs/enonce/md/sujet-4-mediatheque.md`](docs/enonce/md/sujet-4-mediatheque.md) et démarche : [`docs/enonce/md/00-demarche.md`](docs/enonce/md/00-demarche.md).
