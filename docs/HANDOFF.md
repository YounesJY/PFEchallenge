# Handoff

## Goal

L'application est **complète** : niveaux 1 à 5 livrés et vérifiés sur MySQL 8.4. Ce document
décrit l'état exact du dépôt pour reprendre le travail sans relire tout l'historique.

## État vérifié (2026-12-02)

| Vérification | Résultat |
|---|---|
| `docker compose down -v && docker compose up -d` (volume neuf) | entrypoint : attente DB, migrations dev + test (dont `messenger_messages`), fixtures dev + test, caches/assets compilés, `app` saine, `worker` démarré |
| `doctrine:schema:validate` | mapping correct, schéma **in sync** |
| `doctrine:migrations:diff` | « No changes detected » |
| `doctrine:fixtures:load -n --env=dev` | 300 œuvres, 400 éditions, 700 exemplaires, 200 adhérents, 60 prêts en cours |
| Import par lot asynchrone | lot de 6 ISBN mis en file, worker : 6 lignes de journal, file vidée (vérifié à la main via HTTP ; le test fonctionnel appelle le handler) |
| Environnement servi | `APP_ENV=prod`, `APP_DEBUG=0` (pas de barre de debug), assets compilés |
| `php bin/phpunit` | **77 tests, 2 563 assertions, 0 échec** |
| `lint:twig` / `lint:container` / `cache:clear` | verts (64 gabarits) |
| Parcours HTTP | `/`, `/catalogue`, `/catalogue/{id}`, `/health` en 200 ; `/connexion` → session → `/mon-compte` ; `/admin` refusé aux anonymes et aux adhérents |
| Navigateur réel (Chrome DevTools MCP) | connexion adhérent avec CSRF JS, prolongation, réservation, menu mobile à 390 px, connexion bibliothécaire, tableau de bord, journal d'imports, 404 ; aucun message console |
| Lighthouse (desktop, `/catalogue`) | accessibilité 100, bonnes pratiques 100, SEO 100, 51 audits passés |

## Ce qui est livré

- **Niveau 1** — 16 entités (`Work → Edition → Copy`), 16 énumérations, migration initiale
  (48 instructions) puis table de file Messenger, fixtures réalistes, back-office CRUD complet.
- **Niveau 2** — `src/Service/` : `LoanService`, `ReturnService`, `ReservationService`,
  `TransferService`, `PenaltyService`, tous transactionnels et testés, avec verrous pessimistes
  sur l'adhérent, l'exemplaire, le prêt et la réservation promue.
- **Niveau 3** — connexion unique (`/connexion`), hiérarchie de rôles, catalogue public,
  espace adhérent (`/mon-compte`), statistiques du tableau de bord.
- **Niveau 4** — import Open Library (`/admin/imports`) : `IsbnNormalizer`,
  `OpenLibraryClient`, `OpenLibraryImporter`, journal `import_log` paginé, compteurs et
  filtre par statut ; tests fonctionnels avec client HTTP simulé. Au-delà de cinq ISBN, le
  lot part dans `messenger_messages`, un worker le consomme (`src/Message/`,
  `src/MessageHandler/`), la migration `Version20261202140000` crée la file.
- **Niveau 5** — `docker compose up -d --build` suffit ; `INSTALL.md`, `.env.example`,
  `Dockerfile`, `docker/entrypoint.sh`, `docker/mysql-init.sh`.
- **Identité visuelle** — Literata + Public Sans auto-hébergées, palette papier gris, encre et
  bleu de tampon, catalogue en liste de notices, pastilles de site, captures Chromium en 1280
  et 390 px (`docs/DECISIONS.md` §17). Le système complet (jetons, échelle typographique,
  composants, règles à éviter) est dans **`docs/DESIGN.md`**.
- **Production** — `docker compose up` sert l'application en prod (caches et assets compilés,
  pages d'erreur maison, pas de barre de debug) ; `MEDIATHEQUE_ENV=dev` repasse en
  développement (`docs/DECISIONS.md` §18).
- **Release** — `v1.0.0` publiée avec la note de concept et l'archive des traces en assets ;
  installation neuve, tests, schéma et parcours HTTP revérifiés avant le tag.

## Décisions récentes à connaître

- `docs/DECISIONS.md` §14 (sécurité et produit), §15 (Open Library : propose, ne décide pas),
  §16 (vérification MySQL et corrections de schéma, dont une page `/mon-compte` en erreur dès
  qu'une réservation active existait), §17 (identité visuelle), §18 (prod par défaut et
  variables `MEDIATHEQUE_*`), §19 (import par lot asynchrone).
- Les fixtures garantissent au compte `adherent@mediatheque.test` un abonnement valide, un
  prêt en cours et une réservation en attente, pour une démonstration reproductible.
- Le **worker** consomme la file Doctrine ; il attend que `/health` réponde. Les fixtures se
  chargent avec `--env=dev` (bundle dev) dans la même base que la prod.
- La colonne `Copy.condition` s'appelle **`copy_condition`** en base : `condition` est un mot
  réservé MySQL 8.
- Les dates sont mappées en `date_immutable` pour rester compatibles avec `DateTimeImmutable`.
- `doctrine:query:sql` n'existe pas dans ce DoctrineBundle : utiliser **`dbal:run-sql`**
  (l'entrypoint est à jour).
- La CSRF est stateless (squelette Symfony 7.4) : un navigateur valide par `Origin` /
  `Sec-Fetch-Site`, un client sans en-tête d'origine doit fournir le cookie
  `csrf-token_<jeton>=csrf-token`.

## Reste à faire

Aucun chantier bloquant : les cinq niveaux, l'interface, les tests et les livrables sont en
place. Pistes si le temps le permet :

1. **Notifications** : prévenir l'adhérent quand une réservation passe `READY` (mailer déjà
   installé, transport `null://null` à remplacer).
2. **Export** : CSV des prêts et des statistiques pour le rapport d'activité du réseau.
3. **Livrables externes** : `livrables/note-de-concept.pdf` et `livrables/traces-ia.zip` sont
   prêts ; régénérer l'export de session juste avant l'envoi final.

## Environnement

- Compose v2 via `~/.docker/cli-plugins/docker-compose` (v5.8.1).
- Node 22.22.2 installé localement dans `~/.local/node` (liens dans `~/.local/bin`) uniquement
  pour la CLI `npx skills` ; l'application n'en a pas besoin. Compétence de design installée
  globalement : `~/.agents/skills/frontend-design` (voir `AGENTS.md` §6).
- L'image `mysql:8.4` a été obtenue blob par blob puis chargée avec `docker load`
  (`/home/unisjy/mysql-image/`), car `docker pull` réinitialisait la connexion.
- Toutes les commandes PHP passent par Docker : `docker compose exec app …`.
- En prod, `docker compose restart app` reconstruit caches et assets. En développement
  (`MEDIATHEQUE_ENV=dev`), les templates se rechargent seuls ; `cache:clear` après une
  modification d'entité.
- La base de test `mediatheque_test` est créée par `docker/mysql-init.sh`, monté dans
  `/docker-entrypoint-initdb.d` (ne s'exécute que sur un volume vierge).

## Fichiers clés

- `src/Entity/`, `src/Enum/`, `src/Repository/`, `src/Form/`, `src/DataFixtures/`
- `src/Service/` — règles métier et import
- `src/Controller/` — `Home`, `Health`, `Security`, `Catalog`, `MemberPortal`, `Admin/*`
- `templates/` — `base`, `home`, `catalog/`, `portal/`, `security/`, `admin/`
- `tests/Unit/`, `tests/Integration/`, `tests/Functional/`, `tests/Support/`
- `src/Message/`, `src/MessageHandler/`, `src/Service/OpenLibrary*`, `src/Service/IsbnNormalizer.php`
- `migrations/Version20261201230000.php`, `migrations/Version20261202140000.php`
- `docker/entrypoint.sh`, `docker/mysql-init.sh`, `docker/router.php`, `compose.yaml`
- `assets/styles/app.css`, `assets/fonts/`, `templates/`
- `docs/screenshots/` — captures desktop et mobile (1280 px et 390 px)
- `docs/MODELE.md`, `docs/DESIGN.md`, `docs/DECISIONS.md`, `docs/PARCOURS.md`, `INSTALL.md`, `README.md`, `AGENTS.md`
