# Sujet 1 — Billetterie d'une salle de spectacle

## Contexte

Une salle de spectacle de 400 places accueille concerts, pièces de théâtre et conférences. Les billets se vendent aujourd'hui au guichet et par téléphone, avec un suivi sur papier. Résultat : des places vendues deux fois et aucune vision claire du remplissage.

La direction veut une billetterie en ligne, utilisée aussi par le guichet.

## Ce que veut le client

- Décrire la salle et ses places (numérotées, regroupées en zones ou catégories) et réutiliser cette description d'un événement à l'autre.
- Programmer des événements, chacun avec une ou plusieurs représentations.
- Proposer plusieurs tarifs (plein, réduit, groupe, invitation…).
- Vendre en ligne et au guichet.
- Suivre les ventes, les recettes et le remplissage.

---

## Niveau 1 — Modéliser

Concevez le modèle de données du domaine, créez les migrations et des données de démonstration réalistes (une salle, plusieurs événements, des ventes). Proposez un back-office permettant de gérer les principaux objets.

## Niveau 2 — Faire respecter les règles

- Une place se vend une seule fois par représentation, y compris quand deux clients achètent au même moment.
- Une place choisie reste réservée temporairement le temps de finaliser l'achat.
- Annulation de commande et remboursement.
- Tests automatisés couvrant ces règles.

## Niveau 3 — En faire un produit

- Comptes et rôles : client, guichetier, administrateur.
- Parcours d'achat complet, avec choix des places sur un plan de salle.
- Billet téléchargeable avec QR code.
- Tableau de bord : remplissage par représentation et par zone, recettes par tarif.

## Niveau 4 — S'ouvrir au monde

Synchronisez les ventes dans une feuille **Google Sheets** partagée avec la direction (API Google Sheets, gratuite avec un projet Google Cloud). La feuille se met à jour sans intervention manuelle.

## Niveau 5 — Livrer

Environnement Docker prêt à l'emploi et `INSTALL.md` (voir la démarche).

---

## Questions à trancher

Répondez-y dans `docs/DECISIONS.md`, en justifiant vos choix.

- Le prix d'un billet déjà vendu change-t-il si le tarif est modifié ensuite ?
- Une représentation peut-elle utiliser une configuration de salle différente (par exemple une fosse debout pour un concert) ?
- Que devient une place dont le paiement n'aboutit pas ?
- Que se passe-t-il pour les billets vendus si une représentation est annulée ?
- Qui a le droit de vendre à quel tarif ?
