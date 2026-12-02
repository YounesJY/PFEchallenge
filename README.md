# Réseau de médiathèques — PFE Challenge (Sujet 4)

Application de gestion d'un réseau de **deux médiathèques de quartier** : catalogue (œuvres,
éditions, exemplaires), adhérents et formules d'abonnement, prêts, retours, prolongations,
réservations avec file d'attente, pénalités, circulation des exemplaires entre sites et import
de notices par ISBN depuis Open Library.

- **Stack imposée :** Symfony 7.4, PHP 8.4, MySQL 8.4, Doctrine ORM + Migrations
- **Front :** Twig, Symfony UX (Stimulus + Turbo), AssetMapper, Bootstrap 5.3
- **Runtime :** Docker Compose (PHP 8.4 Alpine + MySQL 8.4 + worker Messenger)
- **Échéance :** mercredi 2 décembre 2026, 22h00 (heure du Maroc)

**État au 2 décembre 2026.** Les cinq niveaux sont livrés et vérifiés sur MySQL 8.4.
L'application tourne en mode production (`docker compose up`), l'import par lot est asynchrone
et les livrables sont prêts. Phase en cours : **envoi**. L'installation neuve a été vérifiée,
les traces sont exportées et la release `v1.0.0` est publiée avec la note de concept et
l'archive des traces.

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

Au premier démarrage, l'entrypoint attend MySQL, applique les migrations sur `mediatheque`,
prépare `mediatheque_test` (les mêmes migrations + fixtures), puis charge les fixtures si la
table `site` est vide. Un second `docker compose up` ne recharge rien.

Le conteneur sert l'application en **production** : caches et assets compilés, pages d'erreur
françaises, pas de barre de debug. Pour développer avec le rechargement des templates :

```bash
MEDIATHEQUE_ENV=dev MEDIATHEQUE_DEBUG=1 docker compose up -d
```

En production, un changement de template ou de configuration demande
`docker compose restart app`.

### Comptes de démonstration

| Compte | Mot de passe | Rôle |
|---|---|---|
| `admin@mediatheque.test` | `password` | administrateur réseau (accès total) |
| `bibliothecaire@mediatheque.test` | `password` | bibliothécaire (back-office) |
| `adherent@mediatheque.test` | `password` | adhérent (catalogue + espace personnel) |

Le catalogue `/catalogue` est public ; `/admin` exige `ROLE_BIBLIOTHECAIRE` et `/mon-compte`
`ROLE_ADHERENT`.

## Interface

L'interface est pensée comme un catalogue de bibliothèque : liste de notices, cote visible,
pastille par site (Centre en bleu, Nord en vert). Les polices **Literata** et **Public Sans**
sont auto-hébergées dans `assets/fonts/`, sans CDN ni cookie tiers. La hiérarchie vient de la
typographie et des filets ; ombres, dégradés et cartes décoratives sont absents.
Les choix sont détaillés dans `docs/DECISIONS.md` §17 ; les jetons et règles d'écran sont
dans [`docs/DESIGN.md`](docs/DESIGN.md).

### Aperçus

Captures prises sur l'application réelle, avec les données de démonstration.

| Accueil | Catalogue |
|---|---|
| ![Accueil : recherche et œuvres les plus empruntées](docs/screenshots/home.png) | ![Catalogue : liste de notices avec disponibilité par site](docs/screenshots/catalogue.png) |

| Fiche d'une œuvre | Espace adhérent |
|---|---|
| ![Fiche : disponibilité et réservation](docs/screenshots/work-detail.png) | ![Espace adhérent : prêts, réservations, pénalités](docs/screenshots/member-portal.png) |

| Tableau de bord | Journal des imports |
|---|---|
| ![Tableau de bord : compteurs, rotation, prêts par site](docs/screenshots/admin-dashboard.png) | ![Journal des imports Open Library et filtres par statut](docs/screenshots/admin-imports.png) |

| Connexion | Mobile (390 px) |
|---|---|
| ![Connexion](docs/screenshots/login.png) | ![Accueil mobile avec le menu ouvert](docs/screenshots/mobile-menu.png) |

## Niveaux

| Niveau | État | Contenu |
|---|---|---|
| 1 — Modéliser | livré | 16 entités + 16 énumérations, migrations initiales, ~3 000 objets de fixtures, back-office CRUD |
| 2 — Règles | livré | quotas et durées par formule, file FIFO, prolongation bloquée, pénalités, états des exemplaires, transferts, transactions |
| 3 — Produit | livré | rôles et authentification, catalogue public, espace adhérent, statistiques |
| 4 — API externe | livré | import Open Library par ISBN, unitaire et par lot, notices incomplètes et conflits |
| 5 — Livrer | livré | `docker compose up` seul, migrations/fixtures automatiques, `INSTALL.md` |

Vérifications exécutées sur MySQL 8.4 : `migrations:migrate` (48 instructions pour le socle,
puis la table de file), `schema:validate` (« in sync »), `migrations:diff` (« no changes »),
`fixtures:load`, `php bin/phpunit` → **87 tests, 2 592 assertions, aucun échec**. Le détail des
écarts corrigés à cette occasion est en `docs/DECISIONS.md` §16.

Parcours navigateur réel (Chrome DevTools MCP) : connexion avec CSRF JavaScript, prolongation,
réservation, menu mobile, back-office et journal d'imports, sans message console. Lighthouse
sur `/catalogue` : accessibilité 100, bonnes pratiques 100, SEO 100.

## Ce que fait l'application

### Catalogue public

| Route | Contenu |
|---|---|
| `/catalogue` | recherche par titre, auteur ou ISBN-10/13 ; filtres catégorie et type de document ; disponibilité par site ; pagination |
| `/catalogue/{id}` | fiche de l'œuvre : auteurs, résumé, éditions, exemplaires par site, bouton de réservation |

La disponibilité n'est jamais stockée : elle se calcule à la lecture à partir des exemplaires
`AVAILABLE` et prêtables. Un adhérent connecté réserve l'œuvre en choisissant son site de
retrait.

### Espace adhérent (`/mon-compte`)

Prêts en cours (retard signalé, prolongation en un clic), réservations actives avec **rang
FIFO calculé** et mise de côté de 3 jours, historique des prêts et réservations, pénalités et
suspension, jauges de quota de la formule.

### Back-office (`/admin`)

| Écran | Route | Opérations |
|---|---|---|
| Tableau de bord | `/admin` | compteurs, prêts par site, file de réservations, exemplaires à surveiller, **taux de rotation 12 mois**, œuvres les plus empruntées, œuvres jamais empruntées |
| Œuvres / Éditions / Exemplaires | `/admin/works`, `/admin/editions`, `/admin/copies` | CRUD complet, pagination |
| Catégories / Sites / Adhérents / Formules | `/admin/categories`, `/admin/sites`, `/admin/members`, `/admin/subscription-plans` | CRUD complet, quotas et durées sur la formule |
| Prêts | `/admin/loans` | liste, prêt, prolongation, retour avec état, déclaration de perte |
| Réservations | `/admin/reservations` | liste, création, annulation, expiration des mises de côté |
| Transferts | `/admin/transfers` | demande, expédition, réception, annulation |
| Pénalités | `/admin/penalties` | liste en lecture seule |
| Imports Open Library | `/admin/imports` | import unitaire ou par lot, journal paginé avec compteurs et filtre par statut |

### Import Open Library

`/admin/imports/new` accepte un ISBN par ligne. `IsbnNormalizer` convertit un ISBN-10 en
ISBN-13 et refuse une clé de contrôle fausse **avant** tout appel réseau. `OpenLibraryClient`
interroge `openlibrary.org/api/books?jscmd=data` en une seule requête (titre, auteurs, éditeur,
année, pages, couverture, clés édition/œuvre). `OpenLibraryImporter` applique la règle
« Open Library propose, le catalogue décide » :

| Situation | Statut journalisé | Effet |
|---|---|---|
| ISBN invalide | `ERROR` | aucun appel réseau |
| édition déjà présente | `CONFLICT` | rien n'est modifié |
| ISBN inconnu d'Open Library | `NOT_FOUND` | rien n'est créé |
| notice sans titre | `PARTIAL` | rien n'est créé |
| notice incomplète | `PARTIAL` | édition créée avec `needsReview` |
| notice complète | `IMPORTED` | œuvre + édition + auteurs |
| réseau indisponible | `ERROR` | le back-office continue |

Au-delà de cinq ISBN, le formulaire ne traite plus le lot dans la requête : il le met en file
d'attente (Messenger, transport Doctrine) et le **worker** le consomme. Le journal se remplit au
fur et à mesure, avec l'auteur de l'import ; `docker compose up` démarre l'application, la base
et le worker.

## Règles métier (niveau 2)

Toutes dans `src/Service/`, jamais dans les contrôleurs ni les gabarits ; chaque transition
d'état est transactionnelle et lève `DomainRuleException` avec un message français.

| Règle | Application |
|---|---|
| Quota de prêts simultanés et durée | lus sur `SubscriptionPlan` |
| Un seul exemplaire d'une même œuvre par adhérent | `LoanService::borrow` |
| Prolongation refusée si retard ou réservation en attente | `LoanService::renew` |
| Retour : affectation FIFO au premier `PENDING` | `ReturnService::giveBack` |
| Mise de côté de 3 jours, expiration paresseuse | `ReservationService` |
| Retour d'un exemplaire attendu sur l'autre site → transfert | `ReturnService` + `TransferService` |
| Suspension : 1 j/jour de retard (plafond 30), abîmé 7 j, perdu 30 j | `PenaltyService` |

Montants : enregistrés à titre informatif, aucun encaissement (voir `docs/DECISIONS.md` §13).

Le compte `adherent@mediatheque.test` reçoit des fixtures un prêt en cours et une réservation
en attente, avec un abonnement valide : l'espace adhérent est démontrable dès la première
connexion, quel que soit le tirage aléatoire des autres fiches.

## Tests

```bash
docker compose exec app php bin/phpunit                        # tout (87 tests)
docker compose exec app php bin/phpunit tests/Unit             # sans base
docker compose exec app php bin/phpunit tests/Integration      # fixtures en mémoire, sans base
docker compose exec app php bin/phpunit tests/Functional       # base mediatheque_test (ignorés si MySQL est absent)
```

- `tests/Unit/` — prédicats du domaine, libellés d'énumérations, gardes de `LoanService`,
  validation/conversion d'ISBN, normalisation Open Library (réponse complète, partielle,
  introuvable, HTTP 500, panne réseau), règles de l'importeur (conflit, notice partielle,
  lot avec ISBN invalide).
- `tests/Integration/FixturesIntegrityTest.php` — exécute les trois jeux de fixtures dans un
  `ObjectManager` en mémoire et vérifie via les métadonnées Doctrine qu'aucune colonne
  obligatoire n'est vide, qu'aucune chaîne ne dépasse sa colonne et qu'aucune unicité n'est
  violée.
- `tests/Functional/` — accueil, `/health`, chaque écran du back-office (connecté en
  bibliothécaire), catalogue public (recherche, fiche, refus d'un visiteur anonyme,
  réservation d'un adhérent), espace adhérent (prêt, prolongation, annulation, refus d'un
  prêt qui n'est pas le sien), import Open Library avec client HTTP simulé (import, conflit,
  ISBN invalide, filtre et pagination du journal) et parcours complet prêt → retour →
  file FIFO → suspension → prolongation bloquée → transfert.

## Livrables

| Fichier | Contenu |
|---|---|
| `livrables/note-de-concept.pdf` | note de concept d'une page (besoin, réponse, décisions, vérification, usage de l'IA, démonstration) |
| `livrables/traces-ia/` | traces d'IA assainies : export de session OpenCode, `LISEZMOI.md`, configuration des agents |
| `livrables/traces-ia.zip` | archive à remettre avec la note (regénérable, non versionnée) |

## Limites de déploiement

La pile Docker sert une démonstration locale : `APP_SECRET` a une valeur de repli, le code est
monté en lecture-écriture dans les conteneurs, Composer s'installe au démarrage et le serveur
PHP intégré sert l'application. Une mise en production demanderait une image immuable, un secret
injecté par l'environnement, un utilisateur non-root et un serveur web dédié.

## Méthode de travail

Le dépôt suit un flux **trunk-based** adapté à un contributeur unique : commits conventionnels
`type(scope): description`, un changement logique par commit, pas de rebase ni de force-push
sur `main`. Le guide d'équipe [Git Flow](https://github.com/YounesJY/ProgrammingAdvices-Roadmap/blob/master/Programming%20Advices%20-%20Git%20%26%20GitHub%20For%20Beginners/Docs/Git%20Flow%20-%20Team%20Contribution%20Guide.md)
(`develop`, branches `feature/*`, revues, quatre approbations) ne s'applique pas ici ; le
raisonnement complet est en `docs/DECISIONS.md` §20.

## Documentation

- [`docs/MODELE.md`](docs/MODELE.md) — modèle de données (ERD Mermaid) et justification des choix
- [`docs/DESIGN.md`](docs/DESIGN.md) — système de design : palette, typographie, composants et règles à suivre
- [`docs/PARCOURS.md`](docs/PARCOURS.md) — ordre de lecture, réponses aux questions d'entretien, script de démo et checklist de livraison
- [`docs/DECISIONS.md`](docs/DECISIONS.md) — journal daté des décisions (19 sections), dont les
  réponses aux cinq « Questions à trancher »
- [`docs/HANDOFF.md`](docs/HANDOFF.md) — état d'avancement pour la session suivante
- [`INSTALL.md`](INSTALL.md) — installation reproductible et dépannage
- [`AGENTS.md`](AGENTS.md) — règles de travail, invariants du domaine, commandes

## Structure

```
src/
  Entity/        16 entités (Work → Edition → Copy, Member, Loan, Reservation, …)
  Enum/          16 énumérations avec libellés français
  Repository/    recherche catalogue, disponibilité, file FIFO, statistiques
  Service/       règles métier (niveaux 2 et 4), jamais dans les contrôleurs
  Controller/    Home, Health, Security, Catalog, MemberPortal, Admin/*
  Form/          formulaires du back-office et de l'import (libellés français)
  DataFixtures/  ReferenceFixtures → CatalogFixtures → CirculationFixtures
migrations/      schéma initial + file Messenger (confirmés par migrations:diff)
docker/          entrypoint (attente DB, migrations, fixtures) + init MySQL (base de test)
templates/       accueil, catalogue, espace adhérent, connexion, admin/
tests/           Unit, Integration, Functional, Support
```

## Commandes

```bash
docker compose up -d --build                                  # démarrer
docker compose logs -f app                                    # logs applicatifs
docker compose exec app php bin/console <commande>            # console Symfony
docker compose exec app php bin/console doctrine:migrations:migrate -n
docker compose exec app php bin/console doctrine:fixtures:load -n --env=dev
docker compose exec app php bin/console doctrine:schema:validate
docker compose exec app php bin/console lint:twig templates/
docker compose exec app php bin/phpunit                       # tests
docker compose logs -f worker                                 # file d'import
docker compose down                                           # arrêter (données conservées)
docker compose down -v                                        # arrêter et effacer la base
```

## Sujet

Énoncé complet : [`docs/enonce/md/sujet-4-mediatheque.md`](docs/enonce/md/sujet-4-mediatheque.md)
et démarche : [`docs/enonce/md/00-demarche.md`](docs/enonce/md/00-demarche.md).
