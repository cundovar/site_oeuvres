# Modèle métier initial

Ce modèle est issu des écrans « Admin — Parcours » de Penpot et des décisions du projet. Les entités Symfony `Oeuvre`, `Serie`, `Categorie` et `Media`, leurs relations et la migration initiale sont implémentées depuis le 27 novembre 2026, avec des tests PHPUnit de persistance et d'invariants. Il n'existe encore ni administration, ni API, ni gestion des fichiers de médias : aucun champ décrit ci-dessous n'est modifiable depuis une interface.

## Œuvre

| Champ proposé | Type et règle envisagés |
| --- | --- |
| id | Identifiant technique entier |
| slug | Texte court unique, saisi en français ; sert d'identifiant public dans les URL (œuvres et séries) |
| titre_fr, titre_en | Texte court ; français requis à la publication, anglais facultatif |
| presentation_fr, presentation_en | Texte long facultatif, mise en forme limitée |
| annee | Entier facultatif |
| serie | Référence facultative vers une seule série ; retirer une œuvre de la série ne la supprime pas |
| categories | Plusieurs catégories, via une table de liaison ; suppression d'une catégorie sans suppression des œuvres |
| media | Référence facultative vers un média image ; texte alternatif requis à la publication à préciser selon le contexte |
| statut | Brouillon ou publié ; disponibilité des tirages distincte de la publication |
| visible_index, mise_en_avant | Booléens distincts du statut de publication ; une seule œuvre mise en avant sur le site : l'unicité est garantie par une contrainte d'unicité en base (colonne à trois états), le service `GestionOeuvre` désignant l'œuvre en avant |
| ordre_index, ordre_serie | Entiers distincts pour les deux ordres d'affichage |
| procede, iterations, tirage, format, edition | Données techniques facultatives ; les textes destinés au public prévoient français et anglais |
| prix_sur_demande | Booléen ; distingue un prix communiqué sur demande d'un montant chiffré |
| prix | Montant décimal facultatif en euros, deux décimales ; devise unique EUR pour ce premier lot |
| seo_titre_fr/en, seo_description_fr/en | Surcharges facultatives, sinon reprises du contenu |
| created_at, updated_at, deleted_at | Dates de création, modification et mise en corbeille facultative |

La maquette prévoit une corbeille de 30 jours : la mise en corbeille (`deleted_at`) et la restauration sont implémentées sur l'entité, mais la purge automatique ne l'est pas. L'œuvre mise en avant est unique sur le site ; l'application la désigne via le service `GestionOeuvre`, qui désactive les autres. Les conditions exactes de publication (champs requis) relèveront des formulaires d'administration, à venir.

## Série

| Champ proposé | Type et règle envisagés |
| --- | --- |
| id | Identifiant technique entier |
| slug | Texte court unique, saisi en français ; sert d'identifiant public dans les URL |
| titre_fr, titre_en | Texte court ; français requis à la publication, anglais facultatif |
| introduction_fr, introduction_en | Texte long facultatif |
| statut, visible_index, ordre_index | Publication, visibilité et ordre distincts |
| piece_maitresse | Référence facultative vers une œuvre appartenant à cette série ; invariant à contrôler par l'application |
| procede_fr/en, tirage_fr/en, exposition_fr/en | Repères éditoriaux facultatifs |
| created_at, updated_at | Dates de création et modification |

La période est calculée à partir des années connues des œuvres ; le nombre de pièces est calculé, ces valeurs ne sont pas stockées. Une série vide n'apparaît pas sur le site d'après la maquette. Supprimer une série est autorisé : la clé étrangère détache ses œuvres (`SET NULL`), qui restent enregistrées sans série, et efface la référence à la pièce maîtresse ; aucune œuvre n'est supprimée. Retirer une œuvre de sa série efface aussi la pièce maîtresse si elle la désignait ; désigner une pièce maîtresse hors de la série est refusé par l'entité.

## Catégorie

Identifiant, nom français et anglais facultatif, indicateur de présence dans les filtres publics et dates de création/modification. La relation avec les œuvres est plusieurs-à-plusieurs. La fusion prévue transfère les associations vers une catégorie cible avant suppression de la source ; ses règles de conflits de noms restent à définir.

## Média

Identifiant, type (image ou vidéo), chemin de stockage interne unique, nom original, type MIME, taille, largeur, hauteur et dates. Le dépôt, la lecture et la suppression sont implémentés pour les images depuis le 4 décembre 2026 : stockage hors de `public/`, chemin interne engendré par le serveur, URL publiques opaques et suppression refusée tant qu’une œuvre utilise le média. Voir le [contrat API](/guide/contrat-api). Les métadonnées EXIF, XMP et IPTC sont retirées à la réception, le profil de couleur ICC étant conservé. Pour une image : **aucun dérivé n’est stocké**, les variantes étant produites à la volée par le front (décision du 4 décembre 2026), si bien que le modèle n’a pas de table de variantes. Pour une vidéo : le dépôt est ouvert depuis le 4 décembre 2026 (MP4 jusqu’à 500 Mo, servi sans transcodage), mais les champs `duree`, `etat_traitement`, `progression_traitement` et `erreur_traitement` restent **inutilisés**, faute de traitement ; la durée affichée est celle saisie sur le film. Les métadonnées d’un MP4 ne sont pas retirées, aucun outil du conteneur ne sachant le faire sans réencoder. Les textes alternatifs français et anglais (alt_fr, alt_en) sont portés par le média ; si une image devait être réutilisée dans des contextes nécessitant des textes distincts, une table d'association par contexte sera étudiée.

## Film

Identifiant, slug unique, titre et synopsis français et anglais, année, durée en secondes saisie à la main, crédits français et anglais, affiche (image) et vidéo (média de type vidéo), statut de publication, visibilité dans l’index, mise à la une unique garantie par un index en base, ordre d’affichage et dates. Le film suivant n’est pas stocké : il se déduit de l’ordre d’affichage public. Un film n’a pas de corbeille ; le supprimer efface ses sous-titres et leurs fichiers, mais conserve ses médias. Voir le [contrat API](/guide/contrat-api).

## Sous-titre

Piste WebVTT rattachée à un film, au plus une par langue (contrainte d’unicité sur film et langue). Elle porte sa langue, son chemin de stockage interne unique, son nom d’origine, sa taille et ses dates. Supprimer le film supprime ses pistes en cascade.

## Périmètre suivant

Textes des pages fixes, réglages et messages seront modélisés séparément. Les comptes administrateurs sont déjà gérés hors de ce modèle, dans le cadre de l'[authentification](/guide/authentification). Les pages sont fixes et leurs textes modifiables ; le menu public comprend Œuvres, Séries, Films, À propos et Contact, et Séries figure aussi dans le pied de page. Les exemples de création de pages et de menu sans Séries dans Penpot ne reflètent pas ces décisions.

Décisions tranchées le 27 novembre 2026 et implémentées dans le schéma : identifiant public sous forme de slug unique par œuvre et par série ; prix modélisé par un booléen « sur demande » et un montant décimal facultatif en euros ; une seule œuvre mise en avant sur le site, avec unicité contrôlée par le service `GestionOeuvre` ; la suppression d'une série détache ses œuvres et efface sa pièce maîtresse ; textes alternatifs portés par le média. Le champ traduisible est une colonne par langue, conformément aux décisions du projet.

Les champs requis à la publication sont désormais tranchés et implémentés : titre français, slug valide et, pour une œuvre, image associée avec texte alternatif français ; une série exige au moins une œuvre publique. Voir le [contrat API](/guide/contrat-api). Restent à arbitrer ou à implémenter : purge automatique de la corbeille (30 jours), règles de conflits de noms pour la fusion des catégories, et transcodage vidéo, écarté par décision. Les exemples de valeurs affichés dans Penpot ne sont pas des données réelles.
