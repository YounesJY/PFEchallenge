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

# 2. Construire et lancer
docker compose up -d --build

# 3. Ouvrir
#    Application : http://localhost:8000
```

Migrations et données de démonstration : voir `INSTALL.md` (niveau 5) et la section « Commandes ».

## Niveaux

| Niveau | État | Contenu |
|---|---|---|
| 1 — Modéliser | en cours | Entités, migration, fixtures, back-office |
| 2 — Règles | à venir | Quotas par formule, file FIFO, prolongation bloquée, pénalités, états des exemplaires, tests |
| 3 — Produit | à venir | Rôles, catalogue public, espace adhérent, statistiques |
| 4 — API externe | à venir | Import Open Library par ISBN (unitaire et par lot) |
| 5 — Livrer | à venir | `docker compose up` complet, `INSTALL.md` testé sur clone propre |

## Documentation

- [`docs/MODELE.md`](docs/MODELE.md) — modèle de données (ERD Mermaid) et justification des choix
- [`docs/DECISIONS.md`](docs/DECISIONS.md) — journal daté des décisions et réponses aux cinq « Questions à trancher »
- [`docs/HANDOFF.md`](docs/HANDOFF.md) — état d'avancement pour la session suivante
- [`AGENTS.md`](AGENTS.md) — règles de travail, invariants du domaine, commandes

## Commandes

```bash
docker compose up -d --build                                  # démarrer
docker compose logs -f app                                    # logs applicatifs
docker compose exec app php bin/console <commande>            # console Symfony
docker compose exec app php bin/console doctrine:migrations:migrate -n
docker compose exec app php bin/console doctrine:fixtures:load -n
docker compose exec app php bin/console doctrine:schema:validate
docker compose exec app php bin/phpunit                       # tests
docker compose down                                           # arrêter (données conservées)
docker compose down -v                                        # arrêter et effacer la base
```

## Sujet

Énoncé complet : [`docs/enonce/md/sujet-4-mediatheque.md`](docs/enonce/md/sujet-4-mediatheque.md) et démarche : [`docs/enonce/md/00-demarche.md`](docs/enonce/md/00-demarche.md).
