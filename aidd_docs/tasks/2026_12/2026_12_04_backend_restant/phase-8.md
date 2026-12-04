---
status: partial
---

# Instruction : Validation et préparation de production

## Architecture projection

> ✅ créer · ✏️ modifier · ❌ supprimer

```txt
✏️ .github/workflows/ci.yml — tests backend avec MySQL isolé
✏️ docs/guide/ci-cd.md, docs/guide/developpement.md et docs/guide/verifications.md — procédures réelles
✏️ back/ et compose.yaml — ajustements nécessaires après diagnostic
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

### `1)` Validation et préparation de production

> Réaliser la phase en conservant le travail existant.

1. Ajouter en CI les migrations sur base vide et avec données, les tests PHPUnit et les contrôles de contrat, sans secrets de production.
2. Tester les parcours API bout en bout avec comptes et données fictifs : public, administration, refus, médias et contact.
3. Définir avec l’utilisateur la topologie, HTTPS, secrets, SMTP, durée des sessions, journalisation, seconde étape et exploitation ; distinguer ce qui est préparé de ce qui est déployé.
4. Décrire et éprouver une sauvegarde et restauration sur environnement isolé, ainsi que la supervision ; compiler VitePress et rapporter les vérifications impossibles.

## Test acceptance criteria

| Task | Acceptance criteria |
| --- | --- |
| 1 | La CI vérifie les parcours retenus et les procédures de mise en service et de restauration ont été validées en environnement isolé. |
