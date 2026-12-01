# Sujet 2 — Gestion d'un restaurant : carte, cuisine et stocks

## Contexte

Un restaurant de 60 couverts fait évoluer sa carte au fil des saisons. Les commandes circulent sur papier entre la salle et la cuisine, et les stocks se suivent « à l'œil ». Résultat : des ruptures en plein service, du gaspillage, et un gérant qui ne connaît pas la marge réelle de ses plats.

Le gérant veut un outil unique, de la carte jusqu'aux achats.

## Ce que veut le client

- Gérer la carte : plats, menus composés, prix.
- Décrire la recette de chaque plat : ingrédients, quantités, et préparations de base réutilisées dans plusieurs plats (sauces, pâtes, fonds…).
- Prendre les commandes en salle et les transmettre en cuisine.
- Suivre les stocks et les achats auprès des fournisseurs.
- Connaître la marge de chaque plat.

---

## Niveau 1 — Modéliser

Concevez le modèle de données du domaine, créez les migrations et des données de démonstration réalistes (une carte d'une vingtaine de plats, une cinquantaine d'ingrédients, quelques fournisseurs). Proposez un back-office permettant de gérer les principaux objets.

## Niveau 2 — Faire respecter les règles

- Chaque plat servi décrémente automatiquement les stocks des ingrédients concernés.
- Un plat devient indisponible à la commande quand un ingrédient vient à manquer.
- Les unités sont gérées proprement (kg, g, litre, pièce…).
- Inventaire physique avec calcul des écarts.
- Tests automatisés couvrant ces règles.

## Niveau 3 — En faire un produit

- Comptes et rôles : serveur, cuisine, gérant.
- Écran de prise de commande en salle et écran cuisine avec le statut de chaque plat.
- Tableau de bord : marge par plat, plats les plus vendus, suggestions de réapprovisionnement.

## Niveau 4 — S'ouvrir au monde

Rattachez les produits achetés à leur fiche **Open Food Facts** (API gratuite, recherche par code-barres) pour afficher les allergènes de chaque plat sur la carte.

## Niveau 5 — Livrer

Environnement Docker prêt à l'emploi et `INSTALL.md` (voir la démarche).

---

## Questions à trancher

Répondez-y dans `docs/DECISIONS.md`, en justifiant vos choix.

- Le coût d'un plat déjà servi change-t-il si le prix d'achat d'un ingrédient évolue ?
- Comment enregistrer les pertes (casse, péremption, erreur en cuisine) ?
- Un menu « entrée + plat + dessert au choix » est-il un plat comme les autres ?
- Le stock d'un ingrédient peut-il devenir négatif ?
- Que faire quand l'information allergène est absente ou incohérente ?
