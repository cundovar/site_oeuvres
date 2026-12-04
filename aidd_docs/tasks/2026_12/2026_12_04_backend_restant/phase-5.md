---
status: pending
---

# Instruction : Textes des pages fixes et réglages

## Architecture projection

> ✅ créer · ✏️ modifier · ❌ supprimer

```txt
✅ back/src/Entity/ et back/migrations/ — textes et réglages
✅ back/src/Controller/ et back/src/Service/ — lecture publique et modification admin
✅ back/tests/ — validation, traduction et autorisation
✏️ docs/guide/ — clés éditables et configuration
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

### `1)` Textes des pages fixes et réglages

> Réaliser la phase en conservant le travail existant.

1. Inventorier les pages fixes et leurs clés de texte à partir des maquettes ; distinguer textes éditables et données calculées.
2. Définir les champs français et anglais, limites de longueur, valeurs par défaut et règles d’activation de langue ; conserver le menu convenu.
3. Modéliser l’identité, les paramètres et médias de partage retenus ; exposer des routes publiques en lecture et administrateur en écriture.
4. Tester les champs inconnus, textes trop longs, traduction facultative et contrôle des accès ; aucun constructeur de pages ni création de pages libres.

## Test acceptance criteria

| Task | Acceptance criteria |
| --- | --- |
| 1 | Les textes et réglages autorisés sont modifiables par l’administration et lisibles publiquement selon la langue active. |
