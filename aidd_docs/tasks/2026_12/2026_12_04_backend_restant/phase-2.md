---
status: done
---

# Instruction : Stockage et API des médias

## Architecture projection

> ✅ créer · ✏️ modifier · ❌ supprimer

```txt
✏️ back/src/Entity/Media.php et back/migrations/ — métadonnées et schéma si nécessaire
✅ back/src/Controller/ et back/src/Service/ — gestion des médias
✅ back/tests/ — dépôt, accès et suppressions
✏️ docs/guide/ — contrat et exploitation des médias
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

### `1)` Stockage et API des médias

> Réaliser la phase en conservant le travail existant.

1. Définir avec l’utilisateur les types et tailles acceptés, le lieu de stockage, les URL publiques, les règles de réutilisation et de suppression ; conserver les sources selon les décisions prises.
2. Concevoir le contrat des routes privées et publiques, limiter les accès, valider le contenu réel et les noms, générer des chemins internes sûrs, protéger les mutations et gérer les échecs.
3. Implémenter le dépôt, la lecture autorisée et la suppression suivant les relations existantes ; les fichiers de test restent isolés.
4. Tester types invalides, dépassement de taille, accès refusé, fichiers absents et références encore utilisées ; documenter les limites.

## Test acceptance criteria

| Task | Acceptance criteria |
| --- | --- |
| 1 | Un média autorisé est déposé, retrouvé et supprimé selon la politique retenue sans exposer de chemin interne. |
