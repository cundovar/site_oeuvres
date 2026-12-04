---
status: pending
---

# Instruction : Fonctions métier complémentaires

## Architecture projection

> ✅ créer · ✏️ modifier · ❌ supprimer

```txt
✏️ back/src/Service/, back/src/Controller/ et back/migrations/ — règles retenues
✅ back/tests/ — fusion, classement et corbeille
✏️ docs/guide/contrat-api.md et docs/guide/modele-metier.md — état réel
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

### `1)` Fonctions métier complémentaires

> Réaliser la phase en conservant le travail existant.

1. Confirmer les règles de fusion des catégories, classement groupé, concurrence et restauration ou purge après 30 jours.
2. Ajouter les opérations retenues avec validation, transactions et protections adaptées ; ne pas inventer la purge ni supprimer des données existantes.
3. Tester fusion avec doublons, ordre stable, modifications concurrentes, restauration et échéance de purge sur données isolées.

## Test acceptance criteria

| Task | Acceptance criteria |
| --- | --- |
| 1 | Les opérations retenues préservent les relations et appliquent les règles confirmées sans perte inattendue. |
