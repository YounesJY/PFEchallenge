# Handoff

## Goal

Session 2 livre le **niveau 1 (Modéliser)** : modèle de données complet, migration initiale,
fixtures réalistes, back-office CRUD. La session 3 attaque le **niveau 2 (Règles)** : quotas,
file FIFO, prolongations, pénalités et transitions d'état, dans `src/Service/`.

## Done (session 2)

- **Modèle** : 17 entités (`src/Entity/`) et 16 énumérations avec libellé français
  (`src/Enum/`), conformes à `docs/MODELE.md`. `doctrine:schema:validate --skip-sync` est vert.
- **Migration** : `migrations/Version20261201230000.php` (48 instructions : 17 tables,
  index, clés étrangères) générée depuis le mapping avec
  `doctrine:schema:create --dump-sql`.
- **Fixtures** : `ReferenceFixtures` (2 sites, 22 catégories, 4 formules) →
  `CatalogFixtures` (300 œuvres, 400 éditions, 700 exemplaires, 180 contributeurs) →
  `CirculationFixtures` (200 adhérents, 60 prêts en cours, 200 prêts passés, 45 réservations,
  16 transferts, 26 pénalités, 7 comptes, 12 journaux d'import). Un seul `flush` par étape,
  pas de `clear()`.
- **Back-office** (`/admin`) : tableau de bord (compteurs, prêts par site, file de réservations,
  exemplaires à surveiller), CRUD complet pour Site, Category, Work, Edition, Copy, Member,
  SubscriptionPlan, listes paginées en lecture seule pour Loan, Reservation, Transfer, Penalty.
  Formulaires et gabarits en français, thème de formulaire Bootstrap 5.
- **Tests** : `tests/Unit` (retard dérivé, disponibilité, mise de côté, slugs, libellés) et
  `tests/Integration/FixturesIntegrityTest.php` (fixtures exécutées en mémoire, contrôlées via
  les métadonnées Doctrine). `tests/Functional/AdminBackOfficeTest.php` couvre chaque écran
  (nécessite MySQL).
- **Livraison** : `INSTALL.md` rédigé, `compose.yaml` charge migrations puis fixtures au premier
  démarrage (uniquement sur base vide), base `mediatheque_test` préparée automatiquement.

## À faire en priorité (session 3)

1. **Vérifier MySQL** (bloqué ce soir par le téléchargement de l'image) :
   ```bash
   docker compose up -d --build            # attendre « database ready »
   docker compose exec app php bin/console doctrine:migrations:migrate -n
   docker compose exec app php bin/console doctrine:schema:validate      # doit être « in sync »
   docker compose exec app php bin/console doctrine:migrations:diff      # doit dire « no changes »
   docker compose exec app php bin/console doctrine:fixtures:load -n
   docker compose exec app php bin/phpunit                               # tests fonctionnels inclus
   ```
   Si `migrations:diff` produit du SQL, corriger la migration initiale (pas de nouvelle
   migration : le niveau 1 n'est pas encore publié).
2. **Niveau 2 — services métier** dans `src/Service/` (jamais dans les contrôleurs) :
   `LoanService` (quota `maxConcurrentLoans`, durée `loanDurationDays`, membre suspendu),
   `ReturnService` (affectation FIFO au premier `PENDING`, mise de côté 3 jours),
   `RenewalService` (blocage si réservation en attente, `maxRenewals`),
   `ReservationService` (FIFO `requestedAt, id`, expiration paresseuse),
   `PenaltyService` (retard → `suspensionDays`, plafond), `TransferService`.
   Chaque transition d'état dans une transaction (`EntityManager::wrapInTransaction`).
3. **Tests niveau 2** : un test par règle (quota atteint, renouvellement bloqué, FIFO après
   retour, suspension active refusée, exemplaire perdu/abîmé), plus les formulaires de prêt
   et de retour côté back-office.

## Open questions

- Codes définitifs des sites : `MED-CENTRE` / `MED-NORD` (choisis, à confirmer).
- Nombre de jours de suspension par défaut : retard = 1 j/jour plafonné à 30, abîmé = 7,
  perdu = 30 (voir `docs/DECISIONS.md` §8).
- Faut-il un historique d'abonnement ? Non : `Member` porte l'abonnement courant
  (décision verrouillée).

## Environment notes

- Compose v2 : `~/.docker/cli-plugins/docker-compose` (v5.8.1). `sudo apt install
  docker-compose` exige un mot de passe.
- Lien plafonné à 20–40 Ko/s : l'image `mysql:8.4` (~230 Mo) n'a **pas** pu être téléchargée ;
  c'est la seule raison pour laquelle les vérifications MySQL restent à faire.
- Toutes les commandes PHP passent par Docker (`docker compose exec app …` ou
  `docker run --rm -v "$PWD:/app" --entrypoint php mediatheque-app …`).
- Les métadonnées Doctrine sont en cache dans `var/cache/dev` : `cache:clear` après toute
  modification d'entité.

## Files

- `src/Entity/`, `src/Enum/`, `src/Repository/`, `src/Form/`, `src/DataFixtures/`
- `src/Controller/Admin/` (dashboard, 7 CRUD, 4 listes, trait `PaginatesAdminList`)
- `templates/admin/` (layout, dashboard, `_pagination`, `_delete_form`, 7 CRUD, 4 listes)
- `migrations/Version20261201230000.php`
- `tests/Unit/`, `tests/Integration/`, `tests/Support/`, `tests/Functional/AdminBackOfficeTest.php`
- `docs/MODELE.md`, `docs/DECISIONS.md`, `INSTALL.md`, `README.md`, `AGENTS.md`
