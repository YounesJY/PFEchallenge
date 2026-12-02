# Modèle de données — Réseau de médiathèques

> Document de référence du modèle de données (niveau 1). Les règles métier qui s'appuient dessus sont décrites dans `docs/DECISIONS.md` et implémentées dans `src/Service/` au niveau 2.

## 1. Périmètre et volumétrie

Le réseau décrit par le sujet comporte **deux médiathèques de quartier**, environ **8 000 documents** (livres, bandes dessinées, DVD) et **1 500 adhérents**. Le modèle doit tenir cette volumétrie, mais les données de démonstration restent volontairement plus modestes (~300 œuvres, ~700 exemplaires) : le sujet demande « quelques centaines de documents », et un jeu de données léger garde `docker compose up` rapide et lisible.

Trois notions sont distinguées en permanence :

| Notion | Entité | Ce qu'elle représente |
|---|---|---|
| L'œuvre | `Work` | Le contenu intellectuel (« *Dune* », « *Astérix — Le Tour de Gaule* »), indépendamment de son édition |
| L'édition | `Edition` | Une publication datée et identifiable par son ISBN, chez un éditeur |
| L'exemplaire | `Copy` | L'objet physique, avec une cote, un état, et une localisation |

## 2. Diagramme ERD

```mermaid
erDiagram
    SITE ||--o{ COPY : "detient"
    SITE |o--o{ COPY : "possede"
    SITE |o--o{ MEMBER : "rattachement"
    SITE ||--o{ LOAN : "caisse"
    SITE ||--o{ TRANSFER : "depart"
    SITE ||--o{ TRANSFER : "arrivee"
    SITE ||--o{ RESERVATION : "retrait"

    CATEGORY |o--o{ WORK : "classe"
    CATEGORY |o--o{ CATEGORY : "sous-genre"

    WORK ||--o{ EDITION : "a pour editions"
    EDITION ||--o{ COPY : "exemplaires"

    CONTRIBUTOR ||--o{ WORK_CONTRIBUTION : "contribue"
    WORK ||--o{ WORK_CONTRIBUTION : "auteurs"
    CONTRIBUTOR ||--o{ EDITION_CONTRIBUTION : "contribue"
    EDITION ||--o{ EDITION_CONTRIBUTION : "trad-illus"

    SUBSCRIPTION_PLAN |o--o{ MEMBER : "formule"
    MEMBER ||--o{ LOAN : "emprunte"
    COPY ||--o{ LOAN : "est prete"
    MEMBER ||--o{ RESERVATION : "reserve"
    WORK ||--o{ RESERVATION : "est reserve"
    EDITION |o--o{ RESERVATION : "edition preferee"
    COPY |o--o{ RESERVATION : "mise de cote"
    RESERVATION |o--o| LOAN : "aboutit a"
    COPY ||--o{ TRANSFER : "circule"
    RESERVATION |o--o{ TRANSFER : "declenche"
    MEMBER |o--o{ TRANSFER : "demande"
    MEMBER ||--o{ PENALTY : "encourt"
    LOAN |o--o{ PENALTY : "origine"
    MEMBER |o--o| USER : "compte"

    SITE {
        int id PK
        string code UK
        string name
        string city
        bool isActive
    }
    CATEGORY {
        int id PK
        string slug UK
        string name
        int parent_id FK
    }
    WORK {
        int id PK
        string title
        string mediaType
        int category_id FK
        smallint firstPublicationYear
        string slug UK
        string openLibraryWorkKey UK
    }
    EDITION {
        int id PK
        int work_id FK
        string isbn13 UK
        string publisher
        smallint publicationYear
        string language
        string metadataSource
        bool needsReview
        json rawOpenLibraryPayload
        string openLibraryEditionKey UK
    }
    COPY {
        int id PK
        int edition_id FK
        int site_id FK
        int owningSite_id FK
        string inventoryCode UK
        string status
        string copy_condition
        bool isLoanable
    }
    CONTRIBUTOR {
        int id PK
        string kind
        string firstName
        string lastName
        string displayName
        string openLibraryKey UK
    }
    WORK_CONTRIBUTION {
        int id PK
        int work_id FK
        int contributor_id FK
        string role
        smallint position
    }
    EDITION_CONTRIBUTION {
        int id PK
        int edition_id FK
        int contributor_id FK
        string role
        smallint position
    }
    SUBSCRIPTION_PLAN {
        int id PK
        string code UK
        smallint maxConcurrentLoans
        smallint loanDurationDays
        smallint maxRenewals
        smallint renewalDurationDays
        smallint maxConcurrentReservations
    }
    MEMBER {
        int id PK
        string cardNumber UK
        string email UK
        int homeSite_id FK
        int subscriptionPlan_id FK
        date subscriptionStartDate
        date subscriptionEndDate
        string status
    }
    LOAN {
        int id PK
        int copy_id FK
        int member_id FK
        int site_id FK
        int reservation_id FK
        datetime dueAt
        datetime returnedAt
        smallint renewCount
        string status
    }
    RESERVATION {
        int id PK
        int work_id FK
        int member_id FK
        int pickupSite_id FK
        int preferredEdition_id FK
        int copy_id FK
        string status
        datetime requestedAt
        datetime readyAt
        datetime holdsUntil
    }
    TRANSFER {
        int id PK
        int copy_id FK
        int fromSite_id FK
        int toSite_id FK
        string status
        string reason
        int reservation_id FK
        datetime requestedAt
        datetime receivedAt
    }
    PENALTY {
        int id PK
        int member_id FK
        int loan_id FK
        string type
        smallint suspensionDays
        datetime endsAt
        string status
    }
    USER {
        int id PK
        string email UK
        json roles
        int member_id FK
    }
```

> L'ERD utilise les noms de propriétés PHP. Une seule colonne diverge volontairement :
> `condition` est un mot réservé MySQL 8, la colonne s'appelle donc `copy_condition`
> (voir `docs/DECISIONS.md` §16).

## 3. Catalogue à trois niveaux : Œuvre / Édition / Exemplaire

C'est la décision structurante du sujet (« œuvres, éditions, et exemplaires répartis entre les deux sites »).

- `Work` porte le titre, le genre, la langue d'origine, l'année de première publication. Les **réservations** et les **statistiques** (taux de rotation, top emprunts) s'appuient sur l'œuvre : un adhérent réserve *le titre*, pas un tirage précis.
- `Edition` porte l'ISBN, l'éditeur, l'année d'édition, la langue, la pagination, la couverture. C'est l'objet de la fiche Open Library (niveau 4). `isbn13` est **unique** (MySQL autorise plusieurs `NULL`) : c'est la clé d'import, pas un identifiant technique.
- `Copy` porte la cote physique (`inventoryCode`, unique), le site, l'état, la disponibilité. **La disponibilité n'existe qu'au niveau de l'exemplaire.**

Conséquence assumée : deux éditions d'un même roman partagent une `Work` et deux `Edition`. Voir `docs/DECISIONS.md` (Q1).

Pas d'entité `Publisher` au niveau 1 : Open Library renvoie des variantes non normalisées (« Gallimard », « [Gallimard] », « Gallimard Jeunesse »). Un champ `string(180)` indexé sur `Edition` suffit et évite un chantier de normalisation qui n'apporte aucune règle métier. C'est un écart documenté (§14).

## 4. Sites et circulation des exemplaires

Deux sites, mais **aucun code ne teste « site A » ou « site B »** : `Site` est une table, et les règles s'appliquent à *un* site quelconque.

`Copy` porte deux relations vers `Site` :

- `site` — **localisation actuelle** : c'est là que l'exemplaire est physiquement, donc là qu'on peut le prêter.
- `owningSite` — **propriétaire** : c'est là qu'il doit revenir (retour, rééquilibrage, `TransferReason.RETURN_TO_OWNER`).

Sans `owningSite`, « faire circuler les exemplaires d'un site à l'autre » n'a pas d'état de retour possible. Les deux colonnes sont `NOT NULL` et en `RESTRICT`.

`Transfer` matérialise un mouvement : `REQUESTED` → `IN_TRANSIT` → `RECEIVED`. Dès `REQUESTED`, l'exemplaire passe `IN_TRANSIT` : un seul engagement possible, pas de double prêt d'un exemplaire déjà promis à un autre site.

## 5. Contributeurs et rôles

Besoin : auteurs multiples, traducteurs, illustrateurs, scénaristes, réalisateurs. Un champ texte `author` ne tient ni l'ordre des auteurs, ni les rôles, ni Open Library (qui renvoie des tableaux).

Deux tables de jointure, avec un **rôle** et une **position** :

- `WorkContribution` — rôles au niveau de l'œuvre : `AUTHOR`, `CO_AUTHOR`, `SCRIPTWRITER`, `ARTIST`, `DIRECTOR`. L'ordre des auteurs compte (affichage, citations).
- `EditionContribution` — rôles au niveau de l'édition : `TRANSLATOR`, `ILLUSTRATOR`, `PREFACER`, `POSTFACER`, `NARRATOR`, `EDITOR_SCIENTIFIC`. Un traducteur ou un illustrateur appartient à *une édition*, pas au texte original.

Unicité `(œuvre|édition, contributeur, rôle)` : pas de doublon, mais un même contributeur peut être à la fois auteur et préfacier. Aucun `CHECK` polymorphe, donc aucune dérive de schéma.

`Contributor` ne contraint pas l'unicité du nom : les homonymes existent, et les notices Open Library utilisent parfois des initiales.

## 6. Adhérents et formules

`SubscriptionPlan` est la **seule** source des quotas et des durées :

| Champ | Rôle (niveau 2) |
|---|---|
| `maxConcurrentLoans` | nombre de prêts simultanés |
| `loanDurationDays` | durée initiale d'un prêt |
| `maxRenewals` / `renewalDurationDays` | prolongations autorisées et durée |
| `maxConcurrentReservations` | réservations simultanées |
| `annualFee` | tarif (informatif, aucun encaissement) |

`Member` porte sa formule **courante** (`subscriptionPlan`, `subscriptionStartDate`, `subscriptionEndDate`) et un `status` (`ACTIVE`, `SUSPENDED`, `EXPIRED`). Un historique d'abonnements serait plus propre mais n'apporte rien aux règles demandées ; c'est un écart documenté (§14).

`homeSite` est **informatif** : le réseau est réseau, un adhérent peut emprunter et réserver partout. Ce qui engage, c'est `Reservation.pickupSite`.

## 7. Prêts

`Loan` relie un `Copy`, un `Member`, et le `Site` de la caisse (utile aux statistiques par site). Champs de pilotage :

- `loanedAt`, `dueAt` (indexé), `returnedAt` ;
- `renewCount`, `lastRenewedAt` ;
- `status` : `ACTIVE`, `RETURNED`, `LOST`.

**`OVERDUE` n'est pas stocké.** Un prêt est en retard si `status = ACTIVE && dueAt < now`. Un état stocké exigerait une tâche planifiée, absente d'une machine fraîchement installée. `Penalty` matérialise les conséquences.

Aucun `work_id` dénormalisé sur `Loan` : la jointure `Loan → Copy → Edition → Work` reste triviale à 8 000 exemplaires, et une donnée dénormalisée finit toujours par diverger.

## 8. Réservations et file d'attente

`Reservation` cible une **`Work`** (décision Q1/Q2) :

- `member`, `work`, `pickupSite` (obligatoire), `preferredEdition` (indice facultatif), `copy` (exemplaire mis de côté quand la réservation est prête) ;
- `status` : `PENDING`, `READY`, `FULFILLED`, `CANCELLED`, `EXPIRED` ;
- `requestedAt` (clé FIFO), `readyAt`, `holdsUntil` (indexé), `notifiedAt`, `fulfilledAt`, `cancelledAt`, `cancelReason`.

**Pas de colonne `position`.** Le rang se calcule :

```sql
SELECT COUNT(*) FROM reservation r2
WHERE r2.work_id = :work AND r2.status = 'PENDING'
  AND (r2.requested_at < r.requested_at
       OR (r2.requested_at = r.requested_at AND r2.id < r.id))
```

Une position stockée doit être renumérotée à chaque annulation ou expiration (écritures en cascade, courses possibles) ; le `COUNT` s'appuie sur l'index `(work_id, status, requested_at)` et reste O(log n).

La mise de côté expire au bout de **3 jours** (`holdsUntil = readyAt + 3j`). L'expiration est évaluée paresseusement (`holdsUntil < now`) et par la commande `app:reservations:expire-holds` : aucune horloge externe n'est nécessaire.

## 9. Pénalités et blocage

`Penalty` : `type` (`LATE_RETURN`, `DAMAGED_COPY`, `LOST_COPY`, `OTHER`), `loan` d'origine (facultatif), `suspensionDays`, `amount` (informatif), `startsAt`, `endsAt` (indexé), `status` (`ACTIVE`, `SERVED`, `WAIVED`).

Le blocage d'un adhérent est **dérivé** (`ACTIVE` et `endsAt` dans le futur), pas un booléen à maintenir. Unicité `(loan, type)` pour éviter de facturer deux fois le même incident.

## 10. Transferts inter-sites

`Transfer` : `copy`, `fromSite`, `toSite`, `status`, `reason` (`RESERVATION_HOLD`, `REBALANCING`, `MEMBER_REQUEST`, `RETURN_TO_OWNER`), `reservation` et `requestedByMember` facultatifs, horodatages.

Effet sur l'exemplaire : `REQUESTED` → `IN_TRANSIT` immédiat ; `RECEIVED` → `copy.site = toSite`, puis `ON_HOLD` si une réservation attend sur place, sinon `AVAILABLE`.

## 11. Énumérations et machines à états

```text
CopyStatus        AVAILABLE | ON_HOLD | LOANED | IN_TRANSIT | DAMAGED | LOST | WITHDRAWN
CopyCondition     NEW | GOOD | WORN | POOR
LoanStatus        ACTIVE | RETURNED | LOST
ReservationStatus PENDING | READY | FULFILLED | CANCELLED | EXPIRED
TransferStatus    REQUESTED | IN_TRANSIT | RECEIVED | CANCELLED
MediaType         BOOK | COMIC | DVD
MemberStatus      ACTIVE | SUSPENDED | EXPIRED
ContributorKind   PERSON | ORGANIZATION
MetadataSource    MANUAL | OPEN_LIBRARY | OPEN_LIBRARY_PARTIAL
```

Les énumérations sont des `enum` PHP sauvegardées en `string(16)` (lisible en SQL, pas de `TINYINT` opaque).

### Exemplaire

```text
AVAILABLE  --prêt-->                    LOANED
AVAILABLE  --mise de côté-->            ON_HOLD
ON_HOLD    --prêt (réservataire)-->     LOANED
ON_HOLD    --expiration-->              AVAILABLE (ou au suivant)
LOANED     --retour, file vide-->       AVAILABLE
LOANED     --retour, file non vide-->   ON_HOLD
LOANED     --retour, état POOR-->       DAMAGED
LOANED     --perte déclarée-->          LOST
AVAILABLE|ON_HOLD|DAMAGED --expédition--> IN_TRANSIT
IN_TRANSIT --réception-->               AVAILABLE|ON_HOLD
DAMAGED    --réparation-->              AVAILABLE
DAMAGED|LOST --réforme-->               WITHDRAWN
LOST       --retrouvé-->                AVAILABLE
```

`LOANED` est gelé : ni transfert, ni réforme, ni modification directe de statut dans le back-office.

### Prêt

```text
nouveau --prêt--> ACTIVE   (quota, exemplaire disponible ou réservé pour moi, pas de pénalité active, formule valide)
ACTIVE  --prolongation--> ACTIVE   (renewCount < formule, aucune réservation PENDING/READY sur l'œuvre, pas de pénalité active)
ACTIVE  --retour--> RETURNED
ACTIVE  --perte--> LOST
```

### Réservation

```text
nouveau --réserver--> PENDING  (quota de réservations, pas de doublon PENDING/READY sur la même œuvre)
PENDING --exemplaire disponible--> READY  (copy ON_HOLD, holdsUntil = readyAt + 3j)
PENDING|READY --annulation--> CANCELLED
READY   --prêt--> FULFILLED
READY   --échéance--> EXPIRED
```

### Transfert et pénalité

```text
REQUESTED --expédition--> IN_TRANSIT --réception--> RECEIVED
REQUESTED --annulation--> CANCELLED
Penalty: ACTIVE --échéance|traitement--> SERVED ; ACTIVE --geste--> WAIVED
```

## 12. Contraintes d'unicité et index

| Contrainte | Ce qu'elle empêche / apporte |
|---|---|
| `Site.code` UK | deux sites homonymes dans les imports |
| `Work.slug` UK | URLs de catalogue ambiguës (niveau 3) |
| `Edition.isbn13` UK | doublons d'édition à l'import Open Library |
| `Copy.inventoryCode` UK | deux exemplaires avec la même cote |
| `(work_id, position)` sur les contributions | ordre d'affichage stable et rapide |
| `(copy_id, status)` sur `Loan` | requêtes « ce document est-il prêté ? » |
| `(member_id, status)` sur `Loan` / `Penalty` | quota et blocage en une requête |
| `(work_id, status, requested_at)` sur `Reservation` | calcul du rang FIFO |
| `Copy (site_id, status)` | disponibilité par site, gratuite |
| `Reservation.holdsUntil` | balayage des mises de côté expirées |
| `Loan.reservation_id` UK | un prêt ne sert qu'une réservation |

Pas de `CHECK` ni de colonne générée : `doctrine:schema:validate` doit rester vert (une contrainte SQL non modélisée apparaît comme une dérive). Les invariants correspondants sont tenus par les services et couverts par les tests.

## 13. Conventions Doctrine

- `datetime_immutable` pour tous les horodatages ; `date` pour les dates civiles.
- Montants en `decimal(8,2)`, jamais en `float`.
- Longueurs de chaînes explicites.
- Clés étrangères d'historique en `RESTRICT` (`Loan`, `Reservation`, `Transfer`) : on ne supprime pas un adhérent qui a emprunté. `CASCADE` uniquement pour les contributions (dépendantes de l'œuvre/édition) et les pénalités d'un adhérent.
- Énumérations PHP + colonne `string`, hydratées par `enumType`.
- Entités sans logique de transition : elles exposent des prédicats (`Copy::isAvailable()`), les services écrivent les états.

## 14. Ce que le modèle ne couvre pas (écarts assumés)

| Écart | Raison |
|---|---|
| Pas d'entité `Publisher` | Normalisation Open Library non fiable ; aucun impact sur les règles demandées |
| Pas d'historique d'abonnement | Les règles ne portent que sur la formule courante ; un historique serait du remplissage |
| Réservation au niveau de l'œuvre, pas de l'exemplaire | File utilisable quand un tirage précis ne revient pas ; l'édition préférée reste un indice |
| `amount` de pénalité informatif | Décision : suspension, pas d'encaissement (voir DECISIONS.md) |
| Pas d'`OVERDUE` stocké | État dérivé, aucun planificateur requis |
| Pas de notifications e-mail réelles | Niveau 3+ ; `notifiedAt` enregistre l'intention |
| Pas de `CHECK`/colonne générée | Compatibilité `doctrine:schema:validate` |
