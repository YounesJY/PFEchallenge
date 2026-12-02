# Parcours — comprendre, défendre et livrer le projet

Ce document donne un chemin de lecture. Il sert à réviser le projet dans le bon ordre, à le
raconter en entretien et à vérifier qu'il est prêt à être rendu. Les autres fichiers restent la
référence ; ici, on dit seulement par où passer.

## La phrase de départ

> J'ai construit l'outil de gestion d'un réseau de deux médiathèques : catalogue partagé,
> prêts, réservations avec file d'attente, pénalités, transferts d'exemplaires entre sites et
> import de notices par ISBN depuis Open Library. C'est du Symfony 7.4 avec MySQL 8.4, servi
> par Docker. Les cinq niveaux du sujet sont livrés, 77 tests passent et l'installation tient
> en une commande.

Dites-la sans la réciter. Si on vous laisse continuer, enchaînez sur le problème résolu :
« le sujet difficile, c'est de garder une règle unique quand le même roman existe en plusieurs
éditions et que les exemplaires circulent entre deux sites ».

## Ordre de lecture

| # | Durée | À lire ou à faire | Ce que vous devez pouvoir dire |
|---|---|---|---|
| 1 | 20 min | `README.md`, puis `docker compose up -d --build` et visiter `/`, `/catalogue`, `/connexion` | le pitch, les comptes de démo, les trois espaces |
| 2 | 40 min | `docs/MODELE.md` (ERD) | `Work → Edition → Copy`, réservation sur l'œuvre, pénalité de suspension |
| 3 | 30 min | `docs/DECISIONS.md` §3 à §7 | les cinq « Questions à trancher », deux phrases chacune |
| 4 | 45 min | `src/Service/LoanService.php`, `ReturnService.php`, `ReservationService.php`, `PenaltyService.php` | les gardes, la transaction, la file FIFO, le transfert |
| 5 | 30 min | `config/packages/security.yaml`, `CatalogController`, `MemberPortalController`, `WorkRepository` | les rôles, la disponibilité calculée, les statistiques |
| 6 | 30 min | `IsbnNormalizer`, `OpenLibraryClient`, `OpenLibraryImporter`, `ImportController` | ISBN-13, conflit, notice partielle, seuil asynchrone |
| 7 | 20 min | `compose.yaml`, `docker/entrypoint.sh`, `phpunit.dist.xml`, `docs/DESIGN.md` | livraison, prod par défaut, tests, interface |

Environ trois heures et demie. Avec trente minutes : la phrase de départ, le script de démo
plus bas, et les cinq questions à trancher.

## Les cinq questions à trancher

1. **Deux éditions d'un même roman sont-elles la même œuvre ?** Oui. `Work` porte le titre et
   le genre ; `Edition` porte l'ISBN, l'éditeur et l'année ; `Copy` est l'exemplaire physique
   d'un site. On réserve l'œuvre, on prête l'exemplaire.
2. **Peut-on réserver un document disponible seulement dans l'autre site ?** Oui, la file est
   commune aux deux sites. L'adhérent choisit un `pickupSite` ; si l'exemplaire rendu n'est pas
   sur ce site, le retour crée un transfert et la réservation reste en attente.
3. **Combien de temps un document réservé reste-t-il de côté ?** Trois jours. La mise de côté
   n'est pas expirée par un cron : elle est calculée à la lecture et via le bouton du
   back-office. Deux sites ne justifient pas une tâche planifiée.
4. **Comment représenter les auteurs multiples, traducteurs, illustrateurs ?** `Contributor`
   porte la personne, `WorkContribution` la relie à l'œuvre avec un rôle et une position,
   `EditionContribution` permet de préciser au niveau du tirage. Le rôle vient d'une
   énumération, pas d'un texte libre.
5. **Que faire quand Open Library renvoie des données incomplètes ou différentes ?** Le
   catalogue gagne. L'ISBN-13 est la seule clé de rapprochement. Une édition déjà présente est
   journalisée en conflit et n'est pas modifiée. Une notice incomplète est créée avec le
   drapeau « à vérifier ». Une notice sans titre n'est pas importée.

## Trois décisions à défendre

### La disponibilité n'est jamais stockée

Le nombre d'exemplaires disponibles se calcule à la lecture : exemplaires `AVAILABLE` et
prêtables, groupés par site. Un compteur sur `Edition` serait une seconde source de vérité,
et il finirait par mentir après un retour ou un transfert. La conséquence : une requête de
plus par page de catalogue, acceptable à cette échelle.

*Si on propose un champ `availableCopies`* : expliquez le coût de la désynchronisation, pas
seulement la pureté du modèle.

### La file FIFO n'a pas de rang stocké

Le rang se déduit de `(requestedAt, id)` : on compte les réservations `PENDING` qui précèdent
la vôtre. Réordonner la file, c'est modifier la date ou l'identifiant, pas recalculer une
colonne. Le retour d'un exemplaire prend la première réservation en attente ; si elle attend
sur l'autre site, un transfert est demandé.

*Limite honnête* : deux retours simultanés peuvent lire la même réservation en attente. La
transaction garantit l'atomicité ; la sérialisation demanderait un verrou pessimiste sur la
ligne de réservation (`SELECT … FOR UPDATE`). Le débit d'un réseau à deux
sites ne l'a pas exigé, mais c'est la première chose que je verrouillerais si le réseau
grandissait.

### Open Library propose, le catalogue décide

L'import passe par un normaliseur d'ISBN, un client qui fait une seule requête par ISBN, puis
un importeur qui écrit le journal dans la même transaction que la création. Un ISBN-10 valide
est converti ; une clé de contrôle fausse est refusée avant tout appel réseau. Un ISBN déjà
présent est un conflit, pas une mise à jour. Une notice incomplète entre avec `needsReview`.

*Si on demande « pourquoi pas un merge automatique ? »* : une notice de bibliothèque contient
des choix humains (cote, classification, éditeur retenu). Les écraser automatiquement, c'est
perdre le travail du bibliothécaire et créer des doublons invisibles.

## Le trajet d'une opération

**Prêt.** `Admin\LoanController` → `LoanService::borrow()` dans `wrapInTransaction`. La
transaction verrouille l'adhérent puis l'exemplaire avant de lire leur état. Les gardes sont
dans cet ordre : formule, abonnement valide, suspension, exemplaire disponible et sur le
site, pas déjà prêté, quota de la formule, un seul exemplaire par œuvre. Si l'adhérent a une
réservation `READY` sur l'œuvre, elle est honorée et liée au prêt. L'exemplaire passe `LOANED`.

**Retour.** `ReturnService::giveBack()` calcule le retard, crée la pénalité **avant** de
clôturer le prêt (sinon le retard dérivé vaut zéro), clôture, met à jour l'état de
l'exemplaire, puis appelle `promoteNext()`. Si le premier de la file attend ailleurs : transfert.
Sinon : réservation `READY`, exemplaire `ON_HOLD` pour trois jours.

**Réservation.** `ReservationService::reserve()` vérifie la formule, l'abonnement, la
suspension, le doublon sur l'œuvre et le quota. Elle crée une ligne `PENDING`. Le rang est
calculé à l'affichage par `ReservationRepository::computeQueuePosition()`.

**Pénalité.** Retard : un jour de suspension par jour de retard, plafonné à 30, et 0,15 € par
jour à titre informatif. Abîmé : 7 jours, 15 €. Perdu : 30 jours, prix d'achat ou 30 €.
`isSuspendedAt()` rend la suspension effective ; `syncMemberStatus()` aligne le statut de
l'adhérent.

**Catalogue.** `WorkRepository::search()` cherche le titre, l'auteur et l'ISBN. La disponibilité
vient de `countAvailableCopies()`, une requête groupée par site. Les statistiques du tableau de
bord : prêts sur douze mois divisés par le nombre d'exemplaires, œuvres les plus empruntées,
œuvres jamais empruntées (`HAVING COUNT(loan.id) = 0`).

**Import.** `IsbnNormalizer` → `OpenLibraryClient` (une requête `jscmd=data`, délai 10 s) →
`OpenLibraryImporter` (une transaction par ISBN, journal systématique). Au-delà de cinq ISBN,
le contrôleur met des lots de 25 dans `messenger_messages` avec l'identifiant de l'utilisateur ;
le worker consomme et appelle le même importeur.

**Sécurité.** Un seul formulaire de connexion, fournisseur Doctrine sur l'e-mail, hachage
automatique. Hiérarchie `ROLE_ADMIN > ROLE_BIBLIOTHECAIRE > ROLE_ADHERENT`, `access_control`
sur `/admin` et `/mon-compte`. CSRF stateless du squelette Symfony : le navigateur valide par
l'origine, un client sans en-tête doit fournir le cookie double soumission.

## Démo en cinq minutes

Les captures de référence sont dans `docs/screenshots/`.

1. Accueil : chercher « 1984 ». Montrer la disponibilité site par site dans la liste.
2. Ouvrir la fiche. Se connecter en `adherent@mediatheque.test` (mot de passe `password`),
   réserver avec un site de retrait. Le message donne le rang.
3. `/mon-compte` : le prêt en cours, la réservation avec son rang, le bouton « Prolonger ».
4. Se déconnecter, se connecter en `bibliothecaire@mediatheque.test`. Tableau de bord : taux
   de rotation, œuvres les plus empruntées, jamais empruntées. Montrer les prêts et la file
   des réservations.
5. `/admin/imports` : importer un ISBN connu, montrer le journal et le filtre par statut.
   Pour un lot de plus de cinq ISBN, dire que le worker prend le relais et montrer
   `docker compose logs worker`.
6. Optionnel : `/nexistepas` pour la page 404, et le menu mobile en réduisant la fenêtre.

Ne modifiez pas les données pendant la démo si vous n'avez pas le temps de recharger les
fixtures. Un retour ou un import est visible immédiatement, mais laisse une trace.

## Questions probables

- **Pourquoi trois niveaux ?** Un même texte a plusieurs éditions ; le prêt porte sur un
  exemplaire précis, d'un site précis. Sans `Edition`, on ne peut pas gérer deux ISBN du même
  roman. Sans `Copy`, on ne peut pas dire quel exemplaire est prêté.
- **Où sont les quotas ?** Sur `SubscriptionPlan` uniquement. L'adhérent porte sa formule
  actuelle, pas une copie des quotas. Changer une formule change les règles pour tous.
- **Pourquoi suspendre au lieu d'amender ?** Le sujet parle de pénalités, pas de caisse. La
  suspension est applicable immédiatement et se teste ; le montant reste une information.
- **Comment évitez-vous d'importer deux fois ?** L'ISBN-13 est unique en base et l'importeur
  vérifie avant de créer. Le journal garde la trace du conflit.
- **Pourquoi un worker ?** Un lot de 200 ISBN en HTTP tient la requête ouverte plusieurs
  minutes et perd le travail en cas de timeout. Jusqu'à cinq ISBN, la réponse immédiate est
  plus simple.
- **Comment testez-vous sans réseau ?** `MockHttpClient` dans les tests d'import ; le client
  réel n'est appelé qu'en démonstration.
- **Quelle est la limite du système ?** Trois choses, dites-les avant qu'on vous les trouve :
  l'absence de test de concurrence multi-processus (les verrous sont en place), les fixtures à
  300 œuvres au lieu de 8 000, et les montants de pénalité non encaissés.
- **Pourquoi pas de contraintes `CHECK` ?** Le schéma doit rester lisible et portable ; les
  règles vivent dans les services, là où elles sont testées. La validation Doctrine couvre ce
  qui est structurel.

## Ce qu'il ne faut pas dire

- « La disponibilité est un champ » : elle se calcule.
- « Les réservations sont par site » : la file est réseau, seul le retrait a un site.
- « Open Library met à jour la fiche » : elle propose, le catalogue décide.
- « Tout est verrouillé » : la transaction protège l'atomicité, pas encore la concurrence.
- « C'est un projet fini » : c'est un niveau 5 livré, avec des limites nommées.

## Où regarder dans le code

| Sujet | Fichier |
|---|---|
| Modèle | `src/Entity/`, `docs/MODELE.md` |
| Règles de prêt et de retour | `src/Service/LoanService.php`, `ReturnService.php` |
| File d'attente et transfert | `src/Service/ReservationService.php`, `TransferService.php` |
| Pénalités | `src/Service/PenaltyService.php` |
| Catalogue et statistiques | `src/Repository/WorkRepository.php`, `Admin/DashboardController.php` |
| Sécurité | `config/packages/security.yaml`, `src/Controller/SecurityController.php` |
| Import et worker | `src/Service/OpenLibrary*`, `src/Message/`, `src/MessageHandler/` |
| Tests | `tests/Unit/`, `tests/Functional/` |
| Livraison | `compose.yaml`, `docker/entrypoint.sh`, `INSTALL.md` |
| Interface | `assets/styles/app.css`, `docs/DESIGN.md` |

## Avant l'envoi

À exécuter dans cet ordre, le jour de la remise.

```bash
git status                      # arbre propre, branche main à jour
git log --oneline -10           # historique lisible, commits signés IA

docker compose down -v && docker compose up -d --build
docker compose ps               # app healthy, db healthy, worker Up
docker compose logs app | grep -E "migration|fixtures|compilation|Server"

docker compose exec app php bin/console doctrine:schema:validate
docker compose exec app php bin/console doctrine:migrations:status
docker compose exec app php bin/phpunit
docker compose exec app php bin/console lint:twig templates/
docker compose exec app php bin/console lint:container
```

Attendu : schéma en synchro, deux migrations exécutées, 77 tests et 2 563 assertions sans
échec, lint vert.

Dans le navigateur :

- `/` répond, la recherche mène au catalogue ;
- `/catalogue` filtre, pagine, affiche les deux sites ;
- une fiche montre les exemplaires et permet de réserver connecté ;
- `/connexion` fonctionne pour les trois comptes ;
- `/mon-compte` montre le prêt et la réservation du compte de démonstration ;
- `/admin` refuse les anonymes et les adhérents, accepte le bibliothécaire ;
- `/admin/imports` affiche le journal et ses filtres ;
- `/nexistepas` affiche la 404 maison ;
- le menu mobile s'ouvre à 390 px.

Livrables :

- `livrables/note-de-concept.pdf` : une page, chiffres à jour ;
- `livrables/traces-ia.zip` : `LISEZMOI.md`, export de session assaini, configurations ;
- `README.md`, `INSTALL.md`, `docs/MODELE.md`, `docs/DECISIONS.md`, `docs/DESIGN.md`,
  `docs/PARCOURS.md` : liens valides, aucune mention obsolète ;
- `.env.example` sans secret, dépôt sans `.env.local` ni jeton ;
- description et topics du dépôt GitHub renseignés.

Dernier point : régénérez l'export de session **après** le dernier commit, puis recréez le ZIP.
Une trace qui s'arrête avant la fin du travail se voit.
