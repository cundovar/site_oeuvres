---
status: pending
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
