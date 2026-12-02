# Design — Réseau de médiathèques

Ce document fixe l'identité visuelle et les règles à suivre pour tout écran ajouté.
Il complète `docs/DECISIONS.md` §17 (le pourquoi) : ici, le comment.

## Intention

L'interface suit la logique d'un **catalogue de bibliothèque**. La référence est la notice
imprimée : un titre, un auteur, une cote, une mention de site. On en reprend la densité, la
hiérarchie et la sobriété. Trois règles :

1. **Lisible** : le titre et la disponibilité se trouvent en une seconde.
2. **Factuel** : pas de slogan, pas de grand chiffre décoratif, pas d'emoji.
3. **Cohérent** : les mêmes composants partout, une seule feuille de style.

## Aperçus

| Accueil | Catalogue |
|---|---|
| ![Accueil](screenshots/home.png) | ![Catalogue](screenshots/catalogue.png) |

| Fiche d'une œuvre | Tableau de bord |
|---|---|
| ![Fiche](screenshots/work-detail.png) | ![Tableau de bord](screenshots/admin-dashboard.png) |

Ce qu'il faut y voir : la recherche ouvre l'accueil ; le catalogue est une liste de notices,
pas une grille de cartes ; la disponibilité est portée par une pastille de site ; la fiche
sépare la lecture (à gauche) de l'action (à droite) ; le back-office aligne six compteurs sur
une grille de trois colonnes.

## Palette

| Rôle | Valeur | Usage |
|---|---|---|
| Papier | `#eef0ec` | fond de page (gris froid, jamais crème) |
| Surface | `#ffffff` | en-tête, pied de page, panneaux, champs |
| Encre | `#15181a` | texte principal, titres |
| Encre douce | `#3b4240` | texte courant secondaire |
| Muet | `#5e6663` | métadonnées, aides, en-têtes de tableau |
| Filet | `#d3d8d2` / `#b4bcb5` | séparateurs, bordures de champs |
| Bleu tampon | `#1f4e79` | actions, liens, focus (une seule couleur d'accent) |
| Bleu de site | `#1f4e79` | pastille « Médiathèque du Centre » |
| Vert de site | `#3f6b3a` | pastille « Médiathèque du Nord » |
| Alerte | `#8d2f23` | erreurs, retards, suspensions |

Les couleurs de site identifient un site dans les listes, les stocks et les tableaux. Elles
restent réservées à cet usage.

## Typographie

| Usage | Famille | Taille | Détail |
|---|---|---|---|
| Titres | Literata 600 | 1,9–2,6 rem (h1), 1,5 rem (h2), 1,18 rem (h3) | interligne 1,15, approche −0,016 em |
| Lecture | Literata 400 | 1,02 rem | interligne 1,65, longueur ≤ 64 caractères |
| Interface | Public Sans 400/500 | 0,975 rem | interligne 1,55 |
| Métadonnées | Public Sans 400 | 0,8–0,9 rem | couleur muette |
| Données (ISBN, cote) | monospace système | 0,85 em | `code`, sur fond `#f1f3f0` |

Les deux familles sont **auto-hébergées** dans `assets/fonts/` (Literata, Public Sans) et
servies par AssetMapper : aucun CDN, aucun cookie tiers.

Règles :

- Pas de libellé au-dessus de chaque titre, pas de mot mis en avant dans un titre.
- Pas de majuscules forcées pour les libellés ou les en-têtes de tableau.
- Virgules pour les énumérations (« Livre, Roman, 1965 »), pas de points médians ni de tirets
  cadratins en série.
- Longueur de ligne inférieure à 80 caractères ; les blocs de lecture Literata peuvent aller
  à 64–70.

## Structure

- **Accueil** : une bande de recherche pleine largeur, puis deux colonnes — les œuvres les
  plus empruntées (liste numérotée, le classement est une vraie séquence) et les deux sites
  avec leurs coordonnées.
- **Catalogue** : une liste de notices (`record`), pas une grille de cartes. Colonne gauche :
  support/catégorie, titre, auteur, année. Colonne droite : disponibilité totale puis détail
  par site avec pastille.
- **Fiche** : colonne de lecture à gauche (titre, auteurs, résumé, éditions/exemplaires),
  panneau de disponibilité et de réservation à droite.
- **Espace adhérent** : en-tête, une ligne de chiffres en texte, puis des tableaux.
- **Back-office** : navigation latérale à gauche, contenu à droite ; les tableaux remplacent
  les cartes.
- **Connexion** : colonne étroite centrée ; les comptes de démonstration sont repliés dans un
  `<details>`.

## Composants

- **Cartes** : bordure 1 px, rayon 2 px, aucune ombre.
- **Panneaux** : fond blanc, bordure 1 px, padding 1,15–1,25 rem.
- **Boutons** : rayon 2 px, primaire en bleu tampon, secondaire en contour ; pas de bouton
  flottant ni d'ombre.
- **Badges** : rayon 2 px, fond teinté très clair, texte de la couleur sémantique.
- **Alertes** : bordure gauche de 3 px, fond blanc, pas d'arrondi.
- **Tableaux** : en-têtes en Public Sans 0,8 rem muet, filets horizontaux uniquement.
- **Vide** : un message qui explique et propose une action, jamais une illustration.

## À éviter

- Fond crème, serif à fort contraste et accent terracotta (le trio « généré par IA »).
- Emoji dans le logo, les titres ou les boutons.
- Dégradés, ombres portées, rayons > 4 px, effets de survol animés.
- Grilles de cartes identiques pour du contenu qui n'est pas homogène.
- Majuscules espacées au-dessus de chaque section, points médians, flèches `→` ajoutées aux
  liens.
- Statistiques en gros chiffres comme élément principal d'une page.

## Accessibilité et mouvement

- Contraste minimum 4,5:1 pour le texte (les valeurs ci-dessus le respectent).
- Focus visible : `outline: 2px solid #1f4e79`, décalage 2 px (`:focus-visible`).
- Aucune animation automatique ; le menu mobile est un simple basculement de classe.
- Cibles tactiles ≥ 32 px, tableaux lisibles à 390 px (défilement horizontal contenu).
- Audit Lighthouse (desktop, `/catalogue`) : accessibilité 100, bonnes pratiques 100, SEO 100.

## Fichiers et vérification

- `assets/styles/app.css` : jetons et composants, chargés après Bootstrap.
- `assets/fonts/` : Literata et Public Sans (woff2, sous-ensembles latin et latin-ext).
- `templates/` : la structure des pages ; éviter les styles en ligne, sauf largeur d'image.
- Captures : `chromium --headless --screenshot --window-size=1280,1000` et `390,900` sur
  `/`, `/catalogue`, `/catalogue/{id}`, `/connexion`, `/mon-compte`, `/admin`,
  `/admin/imports`, puis relecture visuelle.
