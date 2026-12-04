---
status: pending
---

# Instruction : Messages et contact

## Architecture projection

> ✅ créer · ✏️ modifier · ❌ supprimer

```txt
✅ back/src/Entity/ et back/migrations/ — messages
✅ back/src/Controller/ et back/src/Service/ — réception et gestion
✅ back/tests/ — consentement, confidentialité et accès
✏️ docs/guide/ — contrat, conservation et exploitation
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

### `1)` Messages et contact

> Réaliser la phase en conservant le travail existant.

1. Faire préciser les champs, catégories, consentements, durée de conservation, destination et réponse au visiteur ; ne pas inventer une politique de confidentialité.
2. Définir le contrat public de dépôt et l’administration des états, notes internes et export si retenu ; aucune réponse envoyée à la place de l’artiste sans décision explicite.
3. Implémenter validation, limitation des abus, gestion des erreurs et contrôle d’accès ; limiter l’exposition des données personnelles et des journaux.
4. Tester dépôt, états, permissions, cas invalides, conservation et purge selon la politique confirmée.

## Test acceptance criteria

| Task | Acceptance criteria |
| --- | --- |
| 1 | Un message valide est reçu et consultable uniquement par une personne autorisée conformément aux règles confirmées. |
