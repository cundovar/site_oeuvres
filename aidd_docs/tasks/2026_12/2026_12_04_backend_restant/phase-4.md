---
status: done
---

# Instruction : Films et sous-titres

## Architecture projection

> ✅ créer · ✏️ modifier · ❌ supprimer

```txt
✅ back/src/Entity/ et back/migrations/ — films et sous-titres
✅ back/src/Controller/, back/src/Repository/ et back/src/Service/ — API films
✅ back/tests/ — publication, relations et accès
✏️ docs/guide/ — modèle et contrat films
```

## Test Scope

```mermaid
---
title: Test scope
---
journey
  section Setup
    Préparer une base et des fichiers fictifs isolés => prérequis disponibles: 5: cli
  section Happy path
    Réaliser les tâches de la phase => résultat observable conforme aux critères: 5: cli
  section Teardown
    Supprimer les seules données de test temporaires => environnement de test nettoyé: 5: cli
```

## Tasks to do

### `1)` Films et sous-titres

> Réaliser la phase en conservant le travail existant.

1. Définir le modèle et les champs localisés selon les maquettes, les relations vidéo, affiche et sous-titres par langue, et le comportement du film suivant.
2. Définir les règles de publication et de mise à la une unique ; déterminer la visibilité pendant l’encodage et les limites de fichiers de sous-titres.
3. Ajouter migrations et API publiques et administrateur avec validations, contrôles d’accès et ordre stable.
4. Tester édition, publication, accès anonyme, mise à la une, fichiers manquants et changement de film suivant.

## Test acceptance criteria

| Task | Acceptance criteria |
| --- | --- |
| 1 | Un film valide peut être administré et consulté publiquement selon ses règles de publication. |

## Décisions et réalisation, 4 décembre 2026

Décidé par l'utilisateur : le fichier vidéo est hébergé par le site et servi tel quel, sans transcodage ; les sous-titres sont des fichiers WebVTT, un par langue ; le film suivant est déduit de l'ordre d'affichage ; la fiche porte un synopsis, une année, une durée et des crédits, sans bloc « sélections et festivals ».

Réalisé : entités `Film` et `SousTitre` et leur migration, dépôt vidéo et WebVTT dans le stockage existant, API publique et d'administration avec publication, mise à la une unique, suppression et pistes de sous-titres, service des fichiers avec requêtes par plage. Les maquettes Penpot n'étaient pas accessibles (aucun connecteur configuré) : le modèle vient des réponses de l'utilisateur, pas des maquettes.

Sans objet par décision : visibilité pendant l'encodage, états de traitement, reprise après échec, affiche extraite automatiquement. Limite connue : les métadonnées d'un MP4 ne sont pas retirées, faute d'outil, et la charge de diffusion n'a pas été mesurée.
