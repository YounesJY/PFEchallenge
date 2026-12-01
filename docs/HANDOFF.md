# Handoff

## Goal

Session 1 closes with a working foundation: Docker stack, Symfony 7.4 skeleton, `docs/MODELE.md` and `docs/DECISIONS.md`. Session 2 implements Level 1 (entities, migration, fixtures, back-office CRUD).

## Done

- **Stack Docker** : `compose.yaml` (`app` PHP 8.4 Alpine + `db` MySQL 8.4, healthcheck, volume `db_data`), `Dockerfile`, `docker/entrypoint.sh` (attente de la base, `composer install` si `vendor/` manque, migrations et fixtures optionnelles), `docker/router.php` pour le serveur intégré PHP.
- **Symfony 7.4.25** (PHP 8.4.28) : `orm-pack`, `webapp-pack`, Maker, fixtures Doctrine, test-pack.
- **Front** : AssetMapper + Bootstrap 5.3 vendorisé (`assets/vendor/`), gabarit `templates/base.html.twig`, page d'accueil `templates/home/index.html.twig`, route `/health`.
- **Docs de conception** : `docs/MODELE.md` (ERD Mermaid, 17 entités, machines à états) et `docs/DECISIONS.md` (journal daté + réponses aux 5 questions).
- **Tests** : `tests/Functional/HomePageTest.php` (accueil + `/health`), 2 tests verts sans base.
- **Méthode** : `AGENTS.md` mis à jour (runtime réel, invariants verrouillés, commandes).

## Next (Session 2 — Level 1)

1. Générer les 17 entités + énumérations (`src/Entity/`, `src/Enum/`) et les repositories.
2. Une migration initiale (`doctrine:migrations:diff`), vérifier `doctrine:schema:validate`.
3. `src/DataFixtures/AppFixtures.php` : 2 sites, 4 formules, ~300 œuvres, ~450 éditions, ~700 exemplaires, 200 adhérents, 60 prêts en cours + 200 prêts passés, réservations/transferts/pénalités cohérents.
4. CRUD back-office (Maker puis personnalisation) : Site, Category, Work, Edition, Copy, Member, SubscriptionPlan ; vues lecture pour Loan, Reservation, Transfer, Penalty.
5. Vérifier via `symfony-tester` puis `reviewer`, inspecter le diff soi-même, commit.

## Decisions (résumé — détail dans `docs/DECISIONS.md`)

- Réservation sur l'**Œuvre**, rang FIFO calculé (`requestedAt, id`), mise de côté **3 jours** évaluée paresseusement.
- Réservation possible **d'un site à l'autre** (`pickupSite` obligatoire, `homeSite` informatif).
- Pénalités = **suspension** (`suspensionDays`), montants informatifs.
- Abonnement courant porté par `Member` (pas d'historique).
- Open Library : le **catalogue gagne**, ISBN-13 seule clé, jamais d'écrasement.
- Quotas uniquement sur `SubscriptionPlan` ; aucun `CHECK` ni colonne générée.
- Fixtures ~300 œuvres (le sujet demande « quelques centaines »).

## Open questions

- Codes définitifs des deux sites (`MED-CENTRE` / `MED-NORD` à confirmer).
- Nombre de jours de suspension par défaut pour retard / abîmé / perdu.
- Part de titres non francophones dans les fixtures.

## Environment notes

- Compose v2 installé localement : `~/.docker/cli-plugins/docker-compose` (v5.8.1). `sudo apt install docker-compose` reste possible mais exige un mot de passe.
- Le lien réseau de développement est plafonné à ~40 Ko/s : ne pas relancer de pull d'image lourde sans nécessité.
- Toutes les commandes PHP passent par `docker compose exec app …` (aucun PHP sur l'hôte).

## Files

- `compose.yaml`, `Dockerfile`, `.dockerignore`, `docker/entrypoint.sh`, `docker/router.php`, `.env.example`
- `docs/MODELE.md`, `docs/DECISIONS.md`, `AGENTS.md`, `README.md`
- `src/Controller/HomeController.php`, `templates/base.html.twig`, `templates/home/index.html.twig`
- `tests/Functional/HomePageTest.php`
