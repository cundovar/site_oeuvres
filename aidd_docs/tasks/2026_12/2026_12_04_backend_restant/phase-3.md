---
status: partial
---

# Instruction : Variantes d’images et traitement vidéo

## Architecture projection

> ✅ créer · ✏️ modifier · ❌ supprimer

```txt
✅ back/src/Service/ et configuration — génération et suivi des traitements
✏️ back/src/Entity/Media.php et back/migrations/ — état et références des variantes
✅ back/tests/ — contrôles du traitement
✏️ compose.yaml et docs/guide/ — dépendances et exploitation si nécessaires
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

### `1)` Variantes d’images et traitement vidéo

> Réaliser la phase en conservant le travail existant.

1. Confirmer les formats, dimensions, capacités d’hébergement, limites de stockage et stratégie de traitement ; les valeurs Penpot restent des objectifs à valider.
2. Générer les dérivés d’image retenus et les métadonnées ; définir les états et la reprise après échec.
3. Concevoir puis implémenter le traitement vidéo retenu, son affiche et son suivi, sans bloquer indéfiniment une requête HTTP ; documenter les dépendances nécessaires.
4. Tester succès, échec, reprise, fichiers corrompus et nettoyage sur des médias synthétiques ; mesurer les ressources disponibles.

## Test acceptance criteria

| Task | Acceptance criteria |
| --- | --- |
| 1 | Les variantes retenues sont produites et leurs états de réussite ou d’échec sont consultables et testés. |

## Décisions et réalisation, 4 décembre 2026

Décidé par l'utilisateur : les variantes d'images sont produites à la volée par Next.js, le backend ne servant que l'original ; cibles AVIF puis WebP, largeurs 480/960/1440/1920 et 240/320/480 ; métadonnées EXIF retirées à la réception ; traitement vidéo reporté avec les films (phase 4).

Réalisé : retrait des métadonnées (`NettoyeurMetadonnees`, JPEG, PNG et WebP, en PHP pur et sans réencodage, profil ICC conservé), branché dans le dépôt ; configuration de l'optimisation d'images et des réécritures `/api`, `/api/admin` et `/medias` dans `front/next.config.ts`.

Sans objet par décision : génération et stockage de dérivés côté backend, états de traitement d'image et reprise après échec. Reporté en phase 4 : tout le traitement vidéo, son affiche et son suivi. Non mesuré : les capacités de l'hébergement, qui n'est pas choisi.
