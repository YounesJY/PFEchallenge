# Traces d'usage de l'IA — Réseau de médiathèques (Sujet 4)

Ce dossier accompagne le rendu du PFE Challenge 2026 (sujet 4 : gestion d'un réseau de
médiathèques). Il documente **comment l'assistant IA a été utilisé**, afin que le travail
puisse être relu et évalué sans faire confiance à un résumé.

## Outil et modèle

- **Outil :** OpenCode (agent de développement en terminal), sessions exportées depuis l'API
  de session.
- **Modèle :** `deepseek-flash` (fournisseur DeepSeek), variante par défaut.
- **Période :** 1er–2 décembre 2026.
- **Mode de travail :** une tranche fonctionnelle par session (modélisation, règles métier,
  produit, import externe, livraison), avec revue humaine entre deux tranches.

## Contenu de l'archive

| Fichier | Contenu |
|---|---|
| `LISEZMOI.md` | ce document |
| `sessions/ses_*.json` | export complet de la session de développement (messages, appels d'outils, décisions) |
| `config/AGENTS.md` | consignes permanentes données à l'agent (invariants du domaine, règles Git, commandes) |
| `config/agents/*.md` | définitions des sous-agents projet (`domain-architect`, `reviewer`, `symfony-tester`) |
| `config/cli.json` | configuration locale de l'outil (thème, affichage) |

## Ce qui a été assaini

L'export a été produit avec l'option `--sanitize` d'OpenCode :

- les secrets et variables sensibles sont remplacés par des marqueurs ;
- les chemins absolus de la machine de développement sont neutralisés ;
- aucun contenu de `.env.local`, de jeton d'API ou de mot de passe réel n'est présent ;
- les adresses de démonstration (`@mediatheque.test`) et le mot de passe `password` sont des
  données de fixtures publiques, sans valeur d'authentification réelle.

## Ce que l'IA a fait — et ce qu'elle n'a pas fait

**Délégué à l'agent :** génération du squelette Symfony, des entités et énumérations, des
services métier, des contrôleurs et gabarits, des fixtures, des tests et de la documentation ;
exécution des commandes Docker (migrations, fixtures, PHPUnit, lint) et lecture des erreurs.

**Décidé et vérifié par l'humain :** le choix du sujet et du périmètre, les invariants du
domaine (catalogue à trois niveaux, réservation sur l'œuvre, file FIFO calculée, pénalités de
suspension, Open Library « propose seulement »), les arbitrages documentés dans
`docs/DECISIONS.md`, et la validation de chaque diff avant commit.

**Traces de cette vérification :** l'historique Git du dépôt (un commit par tranche
fonctionnelle, chacun signalant l'assistance IA) et `docs/DECISIONS.md`, qui consigne les
corrections trouvées lors de l'exécution réelle — mot réservé MySQL, dates immuables, page
adhérent en erreur, compte de démonstration inutilisable.

## Relire une trace

Le fichier JSON contient un objet `info` (identifiants, modèle, coût, jetons) puis la liste des
messages. Chaque message porte des `parts` : texte de l'assistant, appels d'outils et leurs
résultats. Les décisions structurantes se retrouvent dans les messages de planification et dans
les diffs d'outils, pas seulement dans les réponses finales.
