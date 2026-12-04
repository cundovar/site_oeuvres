---
objective: "Compléter et vérifier les domaines backend nécessaires au site public et à son administration après l’API des œuvres."
status: in_progress
---

# Plan : backend restant du site d’art

## Overview

| Field | Value |
| --- | --- |
| **Goal** | Livrer par domaines les médias, films, textes fixes, réglages et messages, puis préparer l’exploitation. |
| **Source** | Demande de l’utilisateur, maquettes Penpot, `docs/guide/modele-metier.md`, `docs/guide/contrat-api.md` et état du dépôt. |

L’API œuvres, séries et catégories est en cours de réalisation dans l’arbre de travail ; son achèvement et sa revue sont un préalable, pas un acquis. Préserver les changements non commités. Ce plan couvre le backend et les contrats, pas la réalisation des écrans front. Une intégration front peut commencer dès qu’un domaine et son contrat sont vérifiés.

## Phases

| # | Phase | File | État |
| --- | --- | --- | --- |
| 1 | Préparer et vérifier le socle | [phase-1.md](./phase-1.md) | Terminée le 4 décembre 2026 |
| 2 | Stockage et API des médias | [phase-2.md](./phase-2.md) | Terminée le 4 décembre 2026 |
| 3 | Variantes d’images et traitement vidéo | [phase-3.md](./phase-3.md) | Images faites ; transcodage écarté en phase 4 |
| 4 | Films et sous-titres | [phase-4.md](./phase-4.md) | Terminée le 4 décembre 2026 |
| 5 | Textes des pages fixes et réglages | [phase-5.md](./phase-5.md) | En attente de décisions |
| 6 | Messages et contact | [phase-6.md](./phase-6.md) | En attente de décisions |
| 7 | Fonctions métier complémentaires | [phase-7.md](./phase-7.md) | En attente de décisions |
| 8 | Validation et préparation de production | [phase-8.md](./phase-8.md) | Tâche 1 faite (CI) ; reste en attente |

## Decisions

| Decision | Why |
| --- | --- |
| Français au lancement, champs traduisibles prévus en français et anglais | Décision documentée pour le projet. |
| Pages fixes, textes modifiables sans constructeur | Décision explicite de l’utilisateur. |
| Opérations d’administration protégées côté Symfony | Les droits et le CSRF ne reposent pas sur l’interface. |
| Médias et données de test isolés | Éviter toute modification de données existantes pendant les vérifications. |

Les seuils d’upload, choix d’encodage et hébergement, règles de publication, conservation des messages, corbeille et configuration de production sont à confirmer avant l’étape concernée. L’absence de réponse n’est pas une validation. Chaque phase peut être découpée en lots plus petits et doit tenir compte de la disponibilité des dépendances précédentes.

## Avancement au 4 décembre 2026

La phase 1 est terminée. L'API des œuvres, séries et catégories commencée par GLM a été relue, corrigée et vérifiée : cinq défauts bloquants ont été réparés (type de client inexistant dans le socle de tests, fermetures `static` utilisant `$this` dans deux contrôleurs publics, alias DQL dupliqué sur le filtre par série, aide de test manquante, slug accentué attendu alors que le contrat ne l'autorise pas). Une valeur refusée n'est plus écrite sur l'entité avant le 422. La suite PHPUnit passe (73 tests), le schéma est en phase avec les entités, les migrations ont été éprouvées à l'aller et au retour sur une base jetable avec et sans données, et `docs/guide/contrat-api.md` décrit maintenant l'API réelle au lieu d'une proposition.

De la phase 8, seule la tâche 1 est faite : la CI exécute les migrations et PHPUnit sur un MySQL jetable.

La phase 2 est terminée. L'utilisateur a tranché le 4 décembre 2026 : stockage sur disque local hors de `public/` servi par Symfony, URL publiques opaques `/medias/{id}/{nom}` sans rapport avec le chemin interne, images JPEG, PNG et WebP jusqu'à 15 Mo (vidéo repoussée avec les films), et suppression refusée en 409 tant qu'une œuvre utilise le média, en nommant les œuvres en cause. Le type est vérifié sur le contenu réel du fichier, un média n'est servi publiquement que s'il illustre une œuvre publique, et l'image Docker a été corrigée car `upload_max_filesize` valait 2 Mo, ce qui rendait la limite de 15 Mo inatteignable. 106 tests passent, dont `MediasApiTest` et `StockageMediasTest`.

Le volet images de la phase 3 est terminé. L'utilisateur a tranché le 4 décembre 2026 : les variantes sont produites à la volée par Next.js et le backend ne sert que l'original, en AVIF puis WebP aux largeurs 480/960/1440/1920 et 240/320/480 ; les métadonnées EXIF sont retirées à la réception, le profil ICC étant conservé. Ce choix supprime d'un coup les dérivés stockés, les états de traitement et la reprise après échec que la phase prévoyait. Le conteneur n'ayant aucune extension d'image, le nettoyage des métadonnées est écrit en PHP pur au niveau du conteneur de fichier, sans réencodage. 114 tests passent.

La phase 4 est terminée. L'utilisateur a tranché le 4 décembre 2026 : la vidéo est hébergée par le site et servie telle quelle, sans transcodage, ce qui écarte définitivement ffmpeg et la file d'attente que la phase 3 avait reportés ; les sous-titres sont des fichiers WebVTT par langue ; le film suivant se déduit de l'ordre d'affichage, donc aucune référence à maintenir ; la fiche porte synopsis, année, durée saisie et crédits. Les maquettes Penpot étant inaccessibles, le modèle vient de ces réponses et non des maquettes. 144 tests passent.

Les phases 5 à 7 et le reste de la phase 8 commencent toutes par une décision de l'utilisateur (inventaire des pages fixes et de leurs clés de texte, politique de conservation des messages, règles de fusion et de purge, topologie de production). Ces décisions ne sont pas prises ; aucune n'a été inventée.
