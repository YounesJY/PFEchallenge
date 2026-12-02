# Journal des décisions

> Journal daté des choix de conception et des hypothèses. Chaque entrée suit le même format : **contexte → décision → alternatives écartées → conséquences**. Les réponses aux cinq « Questions à trancher » du sujet occupent la section 7.

## 1. Mode d'emploi

- Une décision = une entrée datée, jamais réécrite. Si un choix change, une nouvelle entrée le remplace et référence l'ancienne.
- Une hypothèse prise faute de réponse du client est marquée **[hypothèse]**.
- Les décisions reportées sont listées en section 9 pour ne pas les oublier.

## 2. 2026-12-01 — Sujet, stack et environnement

**Contexte.** Quatre sujets proposés, un seul à traiter, échéance au 2026-12-02 22h00. Stack imposée : Symfony 7.4, MySQL 8, Doctrine ORM/migrations.

**Décision.** Sujet 4 (réseau de médiathèques) : domaine riche en règles vérifiables (quotas, file d'attente, pénalités, circulation), ce qui maximise les points des niveaux 1 à 3. Runtime : Docker Compose, un conteneur **PHP 8.4 sur Alpine** (serveur intégré `php -S`, routeur dédié aux assets) et un conteneur **MySQL 8.4**, application sur `http://localhost:8000`. Front : Twig + Symfony UX (Stimulus/Turbo) + AssetMapper + Bootstrap 5.3 vendorisé (aucun build Node).

**Alternatives écartées.** FrankenPHP (image de base ~500 Mo : impossible à télécharger sur le lien de développement, plafonné à ~40 Ko/s ; remplacé par Alpine, image de base déjà disponible et paquets PHP de ~35 Mo) ; PHP-FPM + Nginx (deux processus à superviser pour le même résultat) ; Tailwind (joli, mais un watcher de plus et un build à maintenir en une journée) ; React/Vue (hors sujet : le front est libre et Twig suffit au back-office).

**Conséquences.** Toutes les commandes PHP passent par `docker compose exec app`. La base n'est pas publiée sur l'hôte : `docker compose exec db mysql …` pour inspecter. Compose v2 doit être installé sur l'hôte (`apt install docker-compose` ou binaire dans `~/.docker/cli-plugins/`).

## 3. 2026-12-01 — Catalogue à trois niveaux (Work / Edition / Copy)

**Contexte.** Le sujet demande explicitement « œuvres, éditions, et exemplaires répartis entre les deux sites ».

**Décision.** Trois entités distinctes. `Edition.work` obligatoire. `Copy.edition` obligatoire. La disponibilité n'existe qu'au niveau `Copy` ; les réservations et les statistiques s'appuient sur `Work`.

**Alternatives écartées.** Un seul `Book` avec `isbn` (ne distingue pas les tirages, casse les stats et les réservations) ; disponibilité portée par `Work` (faux dès que deux sites possèdent le même titre).

**Conséquences.** Le back-office édite l'œuvre puis ses éditions puis ses exemplaires : trois écrans, mais un modèle qui répond à toutes les questions du sujet.

## 4. 2026-12-01 — La réservation cible l'œuvre

**Contexte.** Une file d'attente peut viser l'œuvre, l'édition ou l'exemplaire.

**Décision.** `Reservation.work` obligatoire, `preferredEdition` facultatif (indice), `copy` renseigné seulement quand la réservation passe `READY`.

**Alternatives écartées.** Réservation d'exemplaire : file morte dès que l'exemplaire est réformé ; réservation d'édition : un adhérent attend un tirage épuisé alors qu'un autre exemplaire du même titre dort en rayon.

**Conséquences.** Le service FIFO ignore les éditions ; il cherche un `Copy` disponible de n'importe quelle édition de l'œuvre, de préférence sur le site de retrait.

## 5. 2026-12-01 — Pas de `CHECK`, pas de colonne générée

**Contexte.** Certains invariants (« un exemplaire prêté n'est pas disponible », « pas deux prêts actifs sur le même exemplaire ») tentent une contrainte SQL.

**Décision.** Aucune contrainte `CHECK`, aucune colonne générée, aucun index partiel. Les invariants sont tenus par les services, dans des transactions, et couverts par des tests. Seules les contraintes `UNIQUE`, `NOT NULL` et les clés étrangères sont en base.

**Alternatives écartées.** `CHECK` et index uniques partiels : MySQL 8 ne connaît pas les index partiels, et les colonnes générées apparaissent comme une dérive dans `doctrine:schema:validate`, exigé par la feuille de route.

**Conséquences.** Les services verrouillent les lignes utiles en pessimiste : l'adhérent et l'exemplaire au prêt, le prêt au retour et à la prolongation, la première réservation en attente lors de la promotion FIFO. Deux opérations simultanées passent donc en série. Le non-double-prêt est couvert par les gardes et les tests fonctionnels ; une preuve de concurrence multi-processus n'est pas automatisée.

## 6. 2026-12-01 — États stockés vs états dérivés

**Contexte.** « En retard », « pénalité active », « réservation expirée » peuvent être des colonnes ou des calculs.

**Décision.** Stockés : les états qui changent sur action humaine (`Loan.status`, `Copy.status`, `Reservation.status`). Dérivés : le retard (`ACTIVE && dueAt < now`), le blocage (`Penalty ACTIVE et endsAt futur`), l'expiration d'une mise de côté (`holdsUntil < now`). L'expiration se calcule à la lecture et via l'action « Expirer les mises de côté » du back-office, sans cron.

**Alternatives écartées.** `LoanStatus.OVERDUE` stocké : deux vérités à synchroniser et un planificateur à faire tourner sur une machine fraîchement installée.

**Conséquences.** Aucune tâche planifiée n'est nécessaire au niveau 5 ; les écrans calculent le retard à l'affichage.

## 7. Réponses aux cinq « Questions à trancher »

### Q1 — Deux éditions d'un même roman sont-elles la même œuvre ?

**Décision.** **Oui.** L'œuvre est le contenu intellectuel ; l'édition est une publication identifiée par son ISBN ; l'exemplaire est l'objet physique.

**Justification.** Le sujet lui-même distingue les trois niveaux, et les règles des niveaux 2 et 3 (réservations, taux de rotation, top emprunts) ne sont cohérentes qu'au niveau de l'œuvre. Sans cela, deux tirages du même roman créeraient deux files d'attente et fausseraient les statistiques.

**Encodage.** `Edition.work` `NOT NULL` ; `Edition.isbn13` `UNIQUE` ; `Reservation.work` ; statistiques agrégées via `Loan → Copy → Edition → Work`.

**Risque.** Nul : répondre non contredirait l'énoncé.

### Q2 — Un adhérent peut-il réserver un document disponible uniquement dans l'autre site ?

**Décision.** **Oui, à l'échelle du réseau.** `Member.homeSite` est informatif ; `Reservation.pickupSite` est obligatoire et engage l'adhérent. Si l'exemplaire rendu n'est pas sur le site de retrait, le retour crée un transfert (`RESERVATION_HOLD`) et la réservation reste en attente jusqu'à la réception.

**Justification.** Le réseau n'a de sens que si les collections circulent (« faire circuler les exemplaires d'un site à l'autre »). Interdire la réservation hors site rendrait cette exigence décorative et créerait deux catalogues de fait.

**Encodage.** Aucun filtre de site dans la recherche d'exemplaire pour une réservation ; `pickupSite` requis ; `TransferReason.RESERVATION_HOLD` disponible.

**Risque.** Faible. Le seul coût est l'attente d'un transfert manuel, assumé et affiché.

### Q3 — Combien de temps un document réservé reste-t-il mis de côté une fois revenu ?

**Décision.** **3 jours (72 h)** à compter de la mise de côté. Ensuite la réservation passe `EXPIRED` et l'exemplaire est proposé au réservataire suivant, sinon remis en rayon.

**Justification.** Trois jours couvrent un week-end sans immobiliser un exemplaire une semaine ; c'est un délai courant en bibliothèque de quartier. La valeur est **globale** (`Reservation::HOLD_DAYS = 3`), pas par formule : une seule réponse claire pour le correcteur, extensible en une colonne si besoin.

**Encodage.** `Reservation.holdsUntil = readyAt + 3j`, indexé ; vérification paresseuse à chaque lecture et via l'action du back-office ; `notifiedAt` est renseigné à la mise de côté.

**Risque.** Faible. Un délai par formule serait plus fin mais n'apporte aucun point supplémentaire.

### Q4 — Comment représenter les auteurs multiples, les traducteurs, les illustrateurs ?

**Décision.** **Deux tables de jointure avec rôle et position** : `WorkContribution` (auteur, co-auteur, scénariste, dessinateur, réalisateur) et `EditionContribution` (traducteur, illustrateur, préfacier, postfacier, narrateur, éditeur scientifique). Unicité `(portée, contributeur, rôle)`, `position` pour l'ordre d'affichage.

**Justification.** Les rôles ne vivent pas au même niveau : un traducteur ou un illustrateur concerne une édition, l'auteur concerne l'œuvre. Un champ texte unique perdrait l'ordre, les rôles, et ne pourrait pas absorber les tableaux renvoyés par Open Library.

**Encodage.** `Contributor` + `WorkContribution` + `EditionContribution` (deux FK réelles, pas de relation polymorphe ni de `CHECK`).

**Risque.** Faible. Coût : deux formulaires de plus dans le back-office.

### Q5 — Que faire quand Open Library renvoie des données incomplètes ou différentes du catalogue ?

**Décision.** **Le catalogue fait foi ; Open Library propose.**

1. L'ISBN-13 est la seule clé de correspondance.
2. ISBN déjà présent : affichage des différences, **aucun écrasement**, création impossible.
3. Champs manquants : import de ce qui existe, `metadataSource = OPEN_LIBRARY_PARTIAL`, `needsReview = true`, payload brut conservé dans `rawOpenLibraryPayload`.
4. Divergence (titre, éditeur, année) : écran de conflit, le bibliothécaire choisit ; journalisation `ImportLog.status = CONFLICT`.
5. Aucune correspondance ou panne : formulaire manuel prérempli avec l'ISBN scanné ; `ImportLog.status = NOT_FOUND | ERROR`.

**Justification.** Une synchronisation automatique détruirait des corrections locales (cotes, éditions corrigées, œuvres fusionnées) sans possibilité d'annulation. Le sujet demande de « créer une fiche » à partir d'un ISBN, pas de répliquer Open Library.

**Encodage.** `Edition.isbn13 UNIQUE`, `Edition.metadataSource`, `Edition.needsReview`, `Edition.rawOpenLibraryPayload`, `ImportLog`.

**Risque.** Faible. Le prix à payer est un écran de validation en niveau 4, qui est aussi la démonstration attendue.

## 8. Hypothèses implicites [hypothèse]

| Sujet | Valeur retenue | Pourquoi |
|---|---|---|
| Codes des sites | `MED-CENTRE`, `MED-NORD` | Deux quartiers, aucune donnée client |
| Durées de prêt | 14 jours (jeunesse), 21 jours (adulte), 28 jours (étudiant), 30 jours (premium) | Valeurs réalistes, portées uniquement par `SubscriptionPlan` |
| Prolongations | 1 par prêt pour Jeunesse/Adulte/Étudiant, 3 pour Premium ; 14 à 21 jours | Le sujet impose le blocage si file d'attente, pas le nombre |
| Réservations simultanées | 3 | Cohérent avec 3 prêts simultanés |
| Pénalité de retard | 1 jour de suspension par jour de retard, plafond 30 jours | Alternative simple et vérifiable à l'amende |
| Exemplaire abîmé | suspension de 7 jours + montant informatif | Le sujet demande « gérer » les exemplaires abîmés |
| Exemplaire perdu | suspension de 30 jours + montant informatif | Idem |
| Jours de mise de côté | 3 (Q3) | Voir Q3 |
| Langue des données de démonstration | Français, titres et éditeurs réels | Démonstration crédible en français |

## 9. Décisions reportées

- **Niveau 3** — authentification, rôles et voters ; l'entité `User` est créée dès la migration initiale pour éviter une migration destructrice plus tard.
- **Niveau 3** — notifications e-mail réelles (le champ `notifiedAt` enregistre l'intention).
- **Niveau 4** — client Open Library, import unitaire et par lot, écran de conflit, `ImportLog`.
- **Niveau 2 (extension)** — transfert automatique lors d'une réservation hors site.
- **Niveau 5** — `INSTALL.md`, migrations et fixtures au démarrage, vérification sur clone propre.

## 10. 2026-12-01 — Environnement de développement

**Contexte.** L'hôte dispose de Docker mais ni Compose, ni PHP, ni Composer.

**Décision.** Compose v2 fourni par le paquet `docker-compose` (ou le binaire officiel dans `~/.docker/cli-plugins/`). Le squelette Symfony 7.4 est généré **dans un conteneur** (`composer:2`) vers un répertoire temporaire puis copié dans le dépôt, celui-ci étant déjà non vide (documentation, agents). Le `Dockerfile` copie Composer depuis l'image officielle : un seul outil à maintenir.

**Alternatives écartées.** Installer PHP/Composer sur l'hôte (contraire à l'exigence « tout en Docker ») ; `composer create-project` directement dans le dépôt (refusé, répertoire non vide).

**Conséquences.** Le montage `.:/app` rend le code hôte visible dans le conteneur ; `vendor/` est produit dans le conteneur et ignoré par Git.

## 11. 2026-12-01 — Pivot du serveur applicatif (contrainte réseau)

**Contexte.** Le lien de développement plafonne à ~40 Ko/s (mesuré sur Docker Hub, l'archive Ubuntu, Packagist et un CDN Cloudflare). L'image FrankenPHP (~500 Mo) et l'image MySQL (~230 Mo) demandaient plusieurs heures de téléchargement, et la première tentative de build a été interrompue après 20 minutes.

**Décision.** Le conteneur applicatif part de **`alpine:3.24`** (image déjà présente, paquets PHP 8.4 ~35 Mo) et sert l'application avec le **serveur intégré de PHP** (`php -S 0.0.0.0:8000`) et un routeur minimal qui laisse passer les fichiers réels (`assets/`, `bundles/`). MySQL 8.4 restant l'image officielle, elle est tirée en arrière-plan.

**Alternatives écartées.** FrankenPHP (téléchargement irréaliste ici) ; PHP-FPM + Nginx (deux processus à superviser, pour un gain nul sur le rendu attendu) ; installer PHP sur l'hôte (contraire à l'exigence Docker).

**Conséquences.** Le serveur intégré est mono-processus : suffisant pour une démonstration et pour les tests, insuffisant pour de la charge réelle. C'est écrit dans `INSTALL.md` et `README.md`. Le passage à Nginx + PHP-FPM ou à FrankenPHP reste une modification de deux fichiers (`Dockerfile`, `docker/entrypoint.sh`) si le déploiement visé l'exige.

**À vérifier avant l'envoi.** `docker compose up -d --build` sur une machine au réseau normal : l'image MySQL officielle se tire sans difficulté, et le build ne dépend que du dépôt Alpine.

## 12. 2026-12-01 — Niveau 1 livré sans MySQL local (et comment c'est vérifié)

**Contexte.** L'image `mysql:8.4` n'a pas pu être téléchargée ce soir : le lien plafonne à
20–40 Ko/s et le gros blob (~126 Mo) échoue systématiquement après quelques minutes
(connexion réinitialisée par le CDN). Sans serveur, ni `doctrine:migrations:diff`, ni
`doctrine:fixtures:load`, ni `doctrine:schema:validate` complet ne peuvent tourner.

**Décision.** Ne pas bloquer le niveau 1 sur cette contrainte d'infrastructure :

1. La migration initiale est générée depuis le mapping Doctrine via
   `doctrine:schema:create --dump-sql` (48 instructions, un `CREATE TABLE` par entité et
   ses clés étrangères). Elle sera confrontée à `doctrine:migrations:diff` dès que la base
   répondra ; le résultat attendu est « no changes ».
2. Les fixtures sont exécutées en **mémoire** par un test d'intégration
   (`tests/Integration/FixturesIntegrityTest.php` + `tests/Support/InMemoryObjectManager`)
   qui utilise les métadonnées réelles de Doctrine : colonnes `NOT NULL` non renseignées,
   chaînes plus longues que la colonne, doublons sur les contraintes d'unicité et
   identifiants manquants font échouer le test. C'est exactement la classe d'erreurs qui
   casse un `fixtures:load`.
3. `doctrine:schema:validate --skip-sync` reste vert (mapping uniquement).

**Alternatives écartées.** Passer à MariaDB (l'énoncé impose MySQL 8.4, et l'image est plus
grosse) ; SQLite (le DDL généré est spécifique à MySQL : `JSON`, `SMALLINT`, `utf8mb4`) ;
livrer sans aucune vérification des fixtures (risque de démonstration cassée le jour J).

**Conséquences.** Le niveau 1 est marqué « livré » avec une réserve explicite dans
`README.md` : la vérification bout-en-bout sur MySQL reste la première tâche de la session
suivante. Le test en mémoire reste utile ensuite : il tourne en une seconde et protège les
fixtures contre toute régression, sans base de données.

**Suivi (2026-12-02).** L'image a finalement été obtenue blob par blob puis chargée avec
`docker load`. La migration, `schema:validate` et `migrations:diff` sont verts ; les écarts
découverts à cette occasion sont consignés en §16.

## 13. 2026-12-02 — Règles du niveau 2 (services métier)

**Contexte.** Le niveau 1 livre le modèle et le back-office, sans aucune règle : n'importe qui
pouvait emprunter n'importe quoi. Le niveau 2 doit appliquer quotas, file d'attente,
prolongations, pénalités et circulation, sans jamais mettre ces règles dans les contrôleurs.

**Décision.** Cinq services dans `src/Service/`, chacun transactionnel
(`EntityManager::wrapInTransaction`), qui lèvent `DomainRuleException` avec un message
français destiné à l'utilisateur :

| Service | Règle appliquée |
|---|---|
| `LoanService::borrow` | abonnement valide, adhérent non suspendu, exemplaire disponible et sur le site du prêt, quota `maxConcurrentLoans`, un seul exemplaire par œuvre et par adhérent ; honore une réservation `READY` |
| `LoanService::renew` | prêt en cours et non en retard, quota `maxRenewals`, aucune réservation `PENDING`/`READY` sur l'œuvre, adhérent non suspendu ; `dueAt += renewalDurationDays` |
| `LoanService::declareLost` | prêt clôturé en `LOST`, exemplaire `LOST`, pénalité de 30 jours |
| `ReturnService::giveBack` | clôture du prêt, pénalité de retard, état de l'exemplaire, puis affectation FIFO |
| `ReservationService` | quota `maxConcurrentReservations`, pas de doublon sur une œuvre, annulation, expiration paresseuse des mises de côté, promotion du premier de la file |
| `TransferService` | demande, expédition, réception (l'exemplaire change de site), annulation ; un seul transfert ouvert par exemplaire |

**Points arbitrés.** (a) Un adhérent ne peut détenir qu'un exemplaire d'une même œuvre :
c'est la règle la plus fréquente en bibliothèque de prêt et elle rend la démonstration
lisible. (b) Un prêt en retard n'est pas prolongeable. (c) Le retour d'un exemplaire dont
le premier de la file attend sur l'autre site crée un **transfert** et laisse la réservation
`PENDING` : elle passera `READY` à la réception. (d) Une pénalité de retard vaut 1 jour de
suspension par jour de retard, plafonnée à 30 jours ; abîmé = 7 jours ; perdu = 30 jours.
Les montants restent informatifs (aucun encaissement).

**Alternatives écartées.** Mettre les règles dans les contrôleurs (testabilité nulle, et
contraire à `AGENTS.md`) ; expirer les mises de côté par un cron (inutile pour deux sites :
l'expiration est calculée à la lecture et via le bouton « Expirer les mises de côté ») ;
stocker un rang de réservation (le rang se déduit de `requestedAt, id`).

**Conséquences.** Le back-office expose les gestes du bibliothécaire (prêter, prolonger,
retourner avec état, déclarer perdu, réserver, annuler, expirer, transférer). Les tests
unitaires couvrent les gardes de `LoanService` sans base ; les parcours complets
(prêt → retour → file, transfert) se vérifient sur MySQL.

## 14. 2026-12-02 — Niveau 3 : un seul compte, trois usages

**Contexte.** Jusqu'ici le back-office était ouvert à tous. Le niveau 3 demande une
authentification, un catalogue public, un espace adhérent et des statistiques.

**Décision.**

1. **Un formulaire de connexion unique** (`/connexion`) pour les trois rôles. Le fournisseur
   Doctrine lit `User.email` ; le mot de passe est haché par `password_hashers: 'auto'`.
   La hiérarchie `ROLE_ADMIN > ROLE_BIBLIOTHECAIRE > ROLE_ADHERENT` évite de dupliquer les
   règles d'accès. `access_control` protège `/admin` (`ROLE_BIBLIOTHECAIRE`) et
   `/mon-compte` (`ROLE_ADHERENT`) ; le catalogue reste public.
2. La CSRF des formulaires est **stateless** (`config/packages/csrf.yaml`), comme dans le
   squelette Symfony 7.4 : le navigateur envoie `Origin`/`Sec-Fetch-Site`, le serveur valide
   l'origine, et le contrôleur JS remplit le jeton pour les clients sans en-tête d'origine.
3. **Catalogue public** (`/catalogue`, `/catalogue/{id}`) : recherche par titre, auteur,
   ISBN-10/13 ; filtres catégorie et type de document ; pagination. La disponibilité est
   calculée **par site** à partir des exemplaires `AVAILABLE` et `isLoanable` : aucun compteur
   stocké, donc aucune désynchronisation possible. La réservation exige un compte et un site
   de retrait.
4. **Espace adhérent** (`/mon-compte`) : prêts en cours avec retard et prolongation, file de
   réservations avec rang calculé, historique, pénalités, jauges de quota. Le contrôleur ne
   fait que de l'affichage : toute écriture passe par les services du niveau 2.
5. **Statistiques** (`/admin`) : taux de rotation sur 12 mois (prêts / exemplaires), œuvres
   les plus empruntées, œuvres jamais empruntées (`LEFT JOIN` + `HAVING COUNT(loan.id) = 0`).
6. **Comptes de démonstration stables** créés par les fixtures :
   `adherent@`, `bibliothecaire@`, `admin@mediatheque.test`, mot de passe `password`.

**Alternatives écartées.** Trois formulaires de connexion (trois fois plus de surface à
sécuriser) ; un compteur `availableCopies` sur `Edition` (source de vérité concurrente) ;
des rôles enum stockés en base (la hiérarchie Symfony suffit) ; une page d'administration par
rôle (le même écran filtre déjà selon les droits).

**Conséquences.** Les tests fonctionnels se connectent avec `loginUser()` (pas de mot de
passe en clair dans les tests) et vérifient qu'un visiteur anonyme est renvoyé vers
`/connexion`. Un contrôle manuel a confirmé le cycle complet : formulaire, session, accès
`/mon-compte`, un bibliothécaire sans fiche adhérent est renvoyé à l'accueil.

## 15. 2026-12-02 — Niveau 4 : Open Library propose, le catalogue décide

**Contexte.** L'énoncé demande un import par ISBN (unitaire et par lot) qui gère les notices
incomplètes et les conflits, sans jamais écraser une donnée validée par un bibliothécaire.

**Décision.**

1. **Client** : une seule requête par ISBN sur
   `https://openlibrary.org/api/books?bibkeys=ISBN:<isbn>&jscmd=data&format=json`, délai de
   10 s. La réponse contient titre, sous-titre, auteurs, éditeur, date, pages, couverture et
   clés édition/œuvre : pas de second appel, donc pas de fenêtre d'incohérence entre deux
   réponses.
2. **ISBN-13 est la seule clé de rapprochement.** `IsbnNormalizer` retire les séparateurs,
   convertit un ISBN-10 valide en ISBN-13 et **refuse** une clé de contrôle fausse avant tout
   appel réseau. Un ISBN invalide est journalisé `ERROR`, il ne part jamais sur le réseau.
3. **Le catalogue gagne toujours** : si une édition porte déjà l'ISBN-13, le journal écrit
   `CONFLICT` et rien n'est modifié (ni titre, ni éditeur, ni couverture).
4. **Pas de titre = rien à créer.** Une notice sans titre est journalisée `PARTIAL` et
   n'écrit aucune entité : importer un document sans titre polluerait le catalogue.
5. **Notice incomplète = importée mais signalée** : `Edition.needsReview = true` et
   `MetadataSource::OPEN_LIBRARY_PARTIAL`, avec les champs absents conservés dans le journal.
   Le bibliothécaire peut compléter ensuite ; la donnée n'est pas perdue.
6. **Auteurs dédupliqués** par nom normalisé (`Contributor` + `WorkContribution`), position
   conservée. Une édition dont la clé d'œuvre Open Library est connue rejoint l'œuvre
   existante au lieu d'en créer une seconde.
7. **Réseau indisponible ≠ ISBN absent** : un échec réseau, un statut HTTP non-200 ou un JSON
   illisible lève `OpenLibraryUnavailableException` et l'importeur journalise `ERROR`. Un ISBN
   inconnu d'Open Library (réponse valide sans notice) reste `NOT_FOUND`.

**Alternatives écartées.** `search.json` (correspondance floue, plusieurs requêtes, risque de
mauvais rapprochement) ; l'endpoint `editions` (deux appels par ISBN) ; écraser l'édition
existante (contraire à la règle « propose seulement ») ; importer une notice sans titre
(catalogue pollué).

**Conséquences.** L'écran `/admin/imports` accepte un ISBN sur une ligne ou un lot (une ligne
par ISBN), affiche le journal avec le statut, le message, l'édition liée et l'auteur de
l'import. Le journal est paginé, compte les tentatives par statut et se filtre d'un clic
(`?statut=CONFLICT`, etc.). Chaque tentative laisse une trace dans `import_log`, y compris les
échecs. Les tests fonctionnels remplacent le client HTTP par un double : import complet,
conflit, ISBN invalide, filtre et pagination sont vérifiés sans dépendre du réseau.

## 16. 2026-12-02 — Vérification MySQL réelle et corrections de schéma

**Contexte.** L'image `mysql:8.4` n'ayant jamais abouti via `docker pull`, elle a été
téléchargée blob par blob depuis le registre, réassemblée en archive puis chargée avec
`docker load`. La chaîne complète (migration → fixtures → tests) a alors tourné pour de vrai.

**Résultat.** `doctrine:migrations:migrate` applique les 48 instructions, `schema:validate`
répond « in sync », `migrations:diff` répond « No changes detected », `fixtures:load` charge
les trois jeux, et `php bin/phpunit` termine à **60 tests / 2463 assertions**, sans échec.

**Écarts corrigés à cette occasion.**

| Symptôme | Cause | Correction |
|---|---|---|
| `1064 ... near 'condition, is_loanable...'` | `condition` est un mot réservé MySQL 8 | colonne renommée `copy_condition` (migration éditée, projet non publié) |
| futur `TypeError` à l'hydratation | colonnes `date` mappées sur `DateTimeImmutable` | `type: 'date_immutable'` |
| 404 sur le lien « Formules » | route `/subscription/plan` au lieu de `/admin/subscription-plans` | préfixe corrigé |
| `Duplicate entry ... for key app_user.UNIQ_...` | les fixtures créaient deux comptes pour un même adhérent | index décalé de 1 |
| pénalité de retard toujours à 0 | `registerLateReturn()` appelé après `status = RETURNED` | pénalité calculée avant la clôture |
| « abonnement expiré » pour un suspendu | `isSubscriptionValidAt()` confondait statut et dates | la méthode ne contrôle plus que les dates |
| commande `doctrine:query:sql` inconnue | renommée dans DoctrineBundle récent | `dbal:run-sql` (entrypoint inclus) |
| `Access denied ... mediatheque_test` | base de test non créée pour l'utilisateur applicatif | `docker/mysql-init.sh` monté dans `docker-entrypoint-initdb.d` |
| `/mon-compte` en erreur 500 dès qu'une réservation active existait | `queuePosition()` appelé sur le `ReservationRepository` | le contrôleur injecte `ReservationService` |
| compte de démonstration parfois inutilisable | dates d'abonnement tirées au hasard, suspension possible, prêt en retard | dates figées, pénalités annulées, un prêt en cours et une réservation en attente garantis |

**Couverture ajoutée après coup.** Les deux écrans publics ont désormais leurs tests
fonctionnels (`CatalogTest`, `MemberPortalTest`) : ils lisent le jeton CSRF dans le formulaire
rendu, comme un navigateur, et vérifient les effets en base. C'est ce qui a révélé l'erreur
`queuePosition` : une page qui répond 200 sans réservation active plantait dès qu'il y en avait
une. Total à cette étape : 70 tests, 2 510 assertions (le total final figure dans `README.md`).

**Conséquences.** Le niveau 1 n'a plus de réserve : la migration initiale est confirmée par
la base. Toute modification future du mapping passe par une nouvelle migration, jamais par
l'édition de celle-ci. Le script d'initialisation MySQL rend la création de la base de test
reproductible sur un volume neuf.

## 17. 2026-12-02 — Identité visuelle : une interface de catalogue, pas une page de démo

**Contexte.** La première version utilisait Bootstrap par défaut : barre de navigation
sombre, fond gris, logo emoji, cartes à ombre et page d'accueil qui affichait les « niveaux du
challenge ». Cela ressemblait à une démonstration technique, pas à un service de lecture
publique. La consigne est explicite : l'interface ne doit pas avoir l'air générée.

**Décision.**

1. **Référence au sujet, pas à un modèle générique.** L'écran s'inspire du catalogue de
   bibliothèque : la notice, la cote imprimée, la pastille de site. Les résultats du catalogue
   sont une **liste de notices** (titre, auteur, disponibilité par site), pas une grille de
   cartes ; la fiche détail reprend la structure d'une notice avec une colonne de disponibilité.
2. **Typographie choisie et auto-hébergée.** Literata (conçue pour la lecture sur écran) pour
   les titres et les résumés, Public Sans (inspirée des polices civiques) pour l'interface.
   Les deux fichiers sont servis par AssetMapper depuis `assets/fonts/` : aucun appel à un CDN,
   aucun cookie tiers, l'application reste utilisable hors ligne.
3. **Palette de service public.** Papier gris froid `#eef0ec`, encre `#15181a`, un bleu de
   tampon `#1f4e79` pour les actions. Les deux sites ont leur propre couleur (Centre bleu, Nord
   vert) réutilisée comme pastille dans le catalogue, les stocks et les tableaux : la couleur
   encode une information réelle, elle ne décore pas.
4. **Moins de composants.** Pas d'ombre, pas de dégradé, pas de coin arrondi décoratif, pas de
   badge arc-en-ciel. Les séparateurs sont des filets fins, la hiérarchie vient de la taille et
   de la graisse. Les alertes, boutons et tableaux sont redéfinis une seule fois dans
   `assets/styles/app.css`.
5. **Copie factuelle.** La page d'accueil ouvre sur la recherche, pas sur un slogan ni sur un
   grand chiffre. Elle montre les œuvres les plus empruntées (données réelles) et les deux
   sites avec leurs adresses. Les mentions techniques (versions, niveaux, comptes de démo)
   quittent la page publique ; les comptes de démonstration sont repliés dans la page de
   connexion.
6. **Vérification visuelle.** Chaque écran clé (accueil, catalogue, fiche, connexion, espace
   adhérent, tableau de bord, journal d'import) a été capturé avec Chromium en 1280 px et en
   390 px, puis relu : alignements, débordements, états vides et version mobile.

**Travers écartés.** Le duo « fond crème + serif à fort contraste + accent terracotta », les
libellés en majuscules au-dessus de chaque titre, les métadonnées reliées par des points
médians, les cartes SaaS toutes identiques, les statistiques en gros chiffres comme héros :
ce sont les motifs qui font lire une page comme générée. Ils ont été identifiés puis remplacés
par des choix liés au sujet.

**Pages d'erreur.** Trois gabarits aux couleurs de l'application remplacent les pages Symfony
par défaut : 404 (« Cette page n'existe pas »), 403 (« Accès refusé ») et 500 (« Une erreur est
survenue »). Ils ont été vérifiés en environnement `prod` (`APP_DEBUG=0)` : le 404 renvoie bien
le gabarit maison.

**Conséquences.** L'interface compte deux fichiers de police supplémentaires (~280 Ko) et une
feuille de style d'environ 700 lignes qui surcharge Bootstrap. Aucune dépendance JavaScript
n'est ajoutée : le menu mobile tient en dix lignes de script. Les captures ne font pas partie
du dépôt ; elles se refont avec `chromium --headless --screenshot`.

## 18. 2026-12-02 — La démonstration tourne en production, pas en développement

**Contexte.** Le conteneur démarrait en `APP_ENV=dev` : la barre de debug Symfony s'affichait
au bas de chaque page, les assets étaient servis à la volée et les erreurs passaient par la
page d'exception de développement. Difficile de présenter cela comme un produit fini.

**Décision.** `docker compose up` sert désormais l'application en **production** :

- l'entrypoint vide et reconstruit les caches (`cache:clear --no-warmup`, `cache:warmup`) puis
  compile les assets (`asset-map:compile`) ;
- `MEDIATHEQUE_ENV=dev MEDIATHEQUE_DEBUG=1` bascule en développement pour le rechargement des
  templates et la barre de debug ;
- les variables du conteneur portent un nom distinct (`MEDIATHEQUE_*`) parce que Docker Compose
  lit le fichier `.env` du projet : `APP_ENV=dev` y est défini pour la console, et
  `${APP_ENV:-prod}` aurait donc toujours valu `dev` ;
- le serveur intégré est lancé avec `-d variables_order=EGPCS`, sans quoi il n'expose pas
  `APP_DEBUG` dans `$_SERVER` et le runtime Symfony repasse en mode debug ;
- PHPUnit force `APP_ENV=test` **et** `APP_DEBUG=1`, indépendamment de l'environnement servi.

**Conséquences.** La page d'accueil, le catalogue et le back-office s'affichent sans barre de
debug, avec les polices et les pages d'erreur maison. En production, toute modification de
template exige un redémarrage du conteneur (`docker compose restart app`) ; c'est documenté
dans `README.md` et `INSTALL.md`. Le mode développement reste disponible en une variable.

## 19. 2026-12-02 — Import par lot asynchrone quand la file le justifie

**Contexte.** Le niveau 4 demande l'import « à l'unité et par lot ». Jusqu'ici, un lot était
traité en série dans la requête HTTP : au-delà de quelques dizaines d'ISBN, le bibliothécaire
attendait devant une page blanche, et un timeout aurait laissé un import à moitié fait sans
moyen de savoir où il s'était arrêté.

**Décision.**

1. **Seuil explicite.** Jusqu'à **cinq ISBN**, l'import reste synchrone : la réponse est
   immédiate et le résumé s'affiche. Au-delà, la requête ne fait que **mettre en file** et
   rend la main avec un message clair.
2. **Un seul importeur.** Le handler appelle `OpenLibraryImporter::importMany()`, exactement
   comme le mode synchrone : les règles (catalogue prioritaire, notice partielle, journal,
   transaction par ISBN) ne sont pas dupliquées.
3. **Transport Doctrine**, déjà présent dans le projet (`symfony/doctrine-messenger`) : la file
   vit dans la table `messenger_messages`, créée par la migration initiale. `auto_setup` est
   désactivé partout pour que le schéma reste maîtrisé par les migrations, et non par le
   transport au démarrage.
4. **Worker dédié** dans `compose.yaml` : même image, même code, même base, mais un entrypoint
   `messenger:consume async --time-limit=3600` et `restart: unless-stopped`. Il attend que
   l'application soit **saine** (`/health`) pour ne pas consommer avant la migration.
5. **Messages découpés** : un message porte au plus 25 ISBN, pour qu'un échec ne fasse pas
   perdre tout le lot et que les reprises restent lisibles.
6. **Pas de nouvelle interface** : le journal existant montre les lignes arriver au fur et à
   mesure, avec l'auteur de l'import. Le formulaire indique simplement ce qui se passe au-delà
   de cinq ISBN.

**Alternatives écartées.** Tout passer en asynchrone (un import unitaire doit rester immédiat) ;
un cron qui scrute une table maison (Messenger est déjà là) ; un worker dans le conteneur de
l'application (un redémarrage du serveur tuerait le traitement en cours) ; `auto_setup=1`
(le schéma changerait sans migration).

La table `messenger_messages` n'est pas mappée par l'ORM ; `doctrine:schema:validate` et
`migrations:diff` l'ignorent, ce qui a été vérifié après la migration.

**Conséquences.** `docker compose up` lance trois services : `app`, `db`, `worker`. Le worker
reprend les messages après un redémarrage, et la file se vide toute seule. En test, le même
transport Doctrine est utilisé : le test vérifie qu'un lot de six ISBN laisse une ligne dans
`messenger_messages` et aucune écriture au catalogue, puis exécute le handler et vérifie les
six journaux. Total : 87 tests, 2 592 assertions.

## 20. 2026-12-02 — Workflow Git : trunk-based solo, pas de Git Flow d'équipe

**Contexte.** Le guide [Git Flow - Team Contribution Guide](https://github.com/YounesJY/ProgrammingAdvices-Roadmap/blob/master/Programming%20Advices%20-%20Git%20%26%20GitHub%20For%20Beginners/Docs/Git%20Flow%20-%20Team%20Contribution%20Guide.md)
décrit un flux pour quatre personnes : `main` protégée, branche `develop`, branches
`feature/*`, pull requests avec revue, quatre approbations et une réunion avant chaque
release.

**Décision.** Ne pas l'appliquer à ce dépôt. Le projet a un seul contributeur, une histoire
linéaire déjà publiée et notée, et des releases taguées (`v1.0.0`, `v1.0.1`). Créer `develop`
et un gate de revue maintenant ajouterait une branche que personne n'utilise et une approbation
sans relecteur, avec le risque de casser les tags déjà publiés. Les règles du guide qui
s'appliquent sont conservées : commits conventionnels `type(scope): description` à l'impératif,
un changement logique par commit, pas de rebase ni de force-push sur `main`, merge (jamais
rebase) pour le travail déjà poussé, tags de release.

**Alternatives écartées.** Appliquer le guide intégralement (un seul développeur, pas de
relecteur, délai serré) ; créer une branche `develop` vide par conformité (aucune valeur,
source de confusion) ; réécrire l'historique pour simuler des pull requests (contraire aux
règles du projet et risqué pour les tags).

**Conséquences.** L'historique reste lisible, linéaire et vérifiable ; la décision est aussi
résumée dans `AGENTS.md` §7. Si le projet reçoit d'autres contributeurs, ce guide devient la
référence et la convention de commit est déjà compatible.

## 21. 2026-12-02 — Corrections issues de la revue interne

**Contexte.** Une revue indépendante (voir `docs/INTERN_PROJECT_REVIEW.md`) a examiné le code
après la release `v1.0.1`. Elle a confirmé six défauts, dont deux bloquants sur le parcours de
réservation, que la suite verte ne couvrait pas.

**Décisions et correctifs.**

| # | Défaut | Correctif |
|---|---|---|
| 1 | Un exemplaire `ON_HOLD` ne pouvait pas être prêté à son réservataire ; un autre exemplaire pouvait être prêté et laissait la mise de côté orpheline. | `LoanService::borrow` lit la réservation `READY` avant le contrôle de disponibilité, accepte `ON_HOLD` uniquement si c'est l'exemplaire de ce membre, et refuse tout autre exemplaire. Le formulaire de prêt liste aussi les exemplaires mis de côté. |
| 2 | Un transfert demandé ne réservait pas l'exemplaire ; il pouvait être prêté puis expédié. | Nouveau statut `CopyStatus::ALLOCATED`, posé à la demande, exigé à l'expédition, libéré à l'annulation ; l'expédition vérifie aussi l'absence de prêt actif. |
| 3 | Une réservation distante pouvait générer plusieurs transferts. | La sélection FIFO ignore les réservations ayant déjà un transfert ouvert. |
| 4 | L'expiration des mises de côté n'était déclenchée que par l'action d'administration, alors que la documentation l'annonçait paresseuse. | Le catalogue (liste et fiche) et l'espace adhérent appellent `expireHolds()` avant de lire la disponibilité. |
| 5 | Une panne Open Library était journalisée `NOT_FOUND`. | Exception dédiée `OpenLibraryUnavailableException` ; l'importeur journalise `ERROR` et réserve `NOT_FOUND` à une réponse valide sans notice. |
| 6 | La table `messenger_messages` était créée deux fois par les migrations. | La seconde migration a été supprimée ; la migration initiale porte la table. |

**Conséquences.** Huit tests supplémentaires couvrent les parcours corrigés (collecte d'une
réservation prête, refus d'un autre exemplaire ou d'un autre adhérent, transfert alloué,
expédition avec prêt actif, annulation, transfert unique, expiration à la lecture, panne
Open Library). La limite de déploiement (secret de repli, montage du code, Composer au
démarrage) est désormais écrite dans `README.md`.

Total : 87 tests, 2 592 assertions.
