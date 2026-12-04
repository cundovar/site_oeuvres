---
status: done
---

# Instruction : Préparer et vérifier le socle

## Architecture projection

> ✅ créer · ✏️ modifier · ❌ supprimer

```txt
✏️ docs/guide/contrat-api.md — refléter l’API après revue
✏️ docs/guide/verifications.md — compléter les commandes réellement vérifiées
✏️ back/tests/ — corriger les tests du socle si nécessaire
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

### `1)` Préparer et vérifier le socle

> Réaliser la phase en conservant le travail existant.

1. Identifier le travail en cours sur la branche et préserver les fichiers modifiés par GLM ; ne pas supposer l’API des œuvres terminée.
2. Après livraison, revoir le contrat et les routes publiques et administrateur, puis vérifier les corrections et les permissions, les migrations sur base vide et avec données, et les tests MySQL sur une base isolée.
3. Vérifier la connexion par mot de passe et par lien e-mail, la déconnexion et les conditions réelles d’exécution ; consigner les limites et les décisions de production encore ouvertes.

## Test acceptance criteria

| Task | Acceptance criteria |
| --- | --- |
| 1 | Les tests du socle passent sur MySQL isolé et l’API des œuvres possède un contrat et une revue à jour. |
