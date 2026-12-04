# Contrat de l’API des œuvres

Ce document décrit l’API **implémentée** pour les œuvres, séries, catégories, médias et films : routes publiques en lecture et routes d’administration. Le [contrat d’authentification](/guide/authentification) décrit les routes de session. Les pages éditoriales et les messages ne sont pas couverts ici et feront l’objet de contrats distincts.

## Conventions

- Base : `/api` ; JSON UTF-8 ; dates au format ISO 8601 avec fuseau UTC. Identifiants internes numériques ; slugs uniques par type de contenu. Les représentations publiques sont identifiées par slug ; les mutations administrateur par identifiant.
- Champs JSON en camelCase. Les écritures déclarent `Content-Type: application/json`. `PATCH` modifie les seuls champs fournis ; `null` efface un champ facultatif, un tableau remplace la liste entière. Les champs absents restent inchangés.
- Format de slug : `^[a-z0-9]+(?:-[a-z0-9]+)*$`, 180 caractères au plus. Lettres ASCII minuscules, chiffres et tirets simples ; ni accent, ni majuscule, ni espace, ni tiret initial, final ou doublé. Les slugs sont conservés indépendamment du titre.
- Listes : `page` (défaut 1), `limit` (défaut 20, maximum 100). Valeurs invalides ou hors bornes : 400. Réponse : `{"items": [], "pagination": {"page": 1, "limit": 20, "total": 0, "pages": 0}}`. Page au-delà du dernier élément : liste vide et métadonnées exactes. Ordre stable : ordre métier croissant puis identifiant croissant.
- Textes publics en français. Les champs français et anglais sont disponibles à l’administration ; l’anglais est facultatif. Aucune route ne sert encore de contenu anglais : l’activation de la langue reste à définir.
- Statuts : 200 lecture ou modification, 201 création avec `Location`, 204 suppression ou action sans contenu, 400 syntaxe ou paramètres invalides, 401 session absente, 403 droits ou CSRF insuffisants, 404 ressource introuvable ou non publique, 409 conflit de slug, 422 données syntaxiquement valides mais non conformes aux règles métier.
- Erreur métier : `{"error":{"code":"VALIDATION_FAILED","message":"Données invalides.","fields":{"titreFr":["Ce champ est requis."]}}}`. `fields` détaille les erreurs 422 et, pour un conflit de suppression de média, nomme les œuvres en cause. Codes utilisés : `INVALID_REQUEST` (400), `NOT_FOUND` (404), `CONFLICT` (409), `VALIDATION_FAILED` (422). Aucun détail interne ni chemin de stockage n’est exposé.
- Les réponses d’authentification et de refus d’accès conservent la forme `{"message": "…"}` du contrat d’authentification, antérieure à cette API : un 401 sur une route d’administration renvoie `{"message":"Session requise."}`. Cette différence de forme entre erreurs de session et erreurs métier est connue et devra être tranchée avant l’intégration du front.

## Accès et sécurité

Les routes publiques sont anonymes et en lecture seule. Les routes `/api/admin/*` requièrent une session avec `ROLE_ADMIN`, imposée par le pare-feu Symfony et `access_control` : sans session, toute route d’administration répond 401, y compris en lecture. Les mutations (`POST`, `PATCH`, `DELETE`) requièrent en plus le jeton CSRF obtenu sur `GET /api/admin/csrf` et transmis dans l’en-tête `X-CSRF-Token` ; un jeton absent ou invalide donne 403. Le front ne constitue pas une protection. Les réponses publiques n’exposent ni brouillon, ni date de suppression, ni identifiant interne de média, ni informations de session.

## Publication et visibilité

- Une œuvre apparaît dans l’index public si elle est publiée, non supprimée et `visibleIndex = true`. Une œuvre publiée et non supprimée dont `visibleIndex = false` reste accessible par son slug : c’est le comportement implémenté.
- Une série apparaît dans son index si elle est publiée, `visibleIndex = true` et contient au moins une œuvre publique. Une série publiée mais absente de l’index reste accessible par son slug si elle contient une œuvre publique ; une série sans œuvre publique n’est pas publique. Une œuvre publique est une œuvre publiée et non supprimée, même absente de l’index.
- Une catégorie figure dans les filtres publics si `dansFiltres = true` et qu’elle est associée à au moins une œuvre visible dans l’index. Son compteur ne comprend que ces œuvres.
- Publier une œuvre exige un titre français non vide, un slug valide et une image associée dont le texte alternatif français n’est pas vide ; sinon 422. Publier une série exige un titre français non vide, un slug valide et au moins une œuvre publique.
- Une œuvre en corbeille n’est jamais publique et ne peut pas être publiée (422, champ `corbeille`). La mise à la corbeille ne change pas le statut : restaurer une œuvre qui était publiée la rend donc immédiatement publique de nouveau. **Aucune purge automatique n’existe** : rien n’est supprimé définitivement après 30 jours.

## Routes publiques

| Méthode et route | Résultat et paramètres |
| --- | --- |
| `GET /api/oeuvres` | Œuvres de l’index ; filtres facultatifs `serie` (slug), `categorie` (identifiant), `annee` (entier), `q` (titre français, correspondance partielle), pagination. |
| `GET /api/oeuvres/{slug}` | Détail d’une œuvre publique ou 404. |
| `GET /api/series` | Séries de l’index avec nombre d’œuvres publiques et période calculée ; pagination. |
| `GET /api/series/{slug}` | Série publique et ses œuvres publiques ordonnées par `ordreSerie`, puis identifiant. |
| `GET /api/categories` | Catégories visibles dans les filtres et nombre d’œuvres de l’index ; pagination. |
| `GET /api/films` | Films de l’index ; pagination. |
| `GET /api/films/{slug}` | Fiche d’un film publié, avec sa vidéo, ses sous-titres et le film suivant. |

Une œuvre publique renvoie `slug`, `titre`, `presentation`, `annee`, `serie` (slug et titre, ou `null` si la série n’est pas publiée), `categories` (id et nom, ordonnées par identifiant), `media` (`url` et `alt`, ou `null`), `ficheTechnique` (`procede`, `iterations`, `tirage`, `format`, `edition`), `prixSurDemande`, `prix` (chaîne décimale ou `null`), `nombreRestant` et `seo` (`titre` et `description`, ou `null` si aucune surcharge). Une série renvoie `slug`, `titre`, `introduction`, `periode` (`debut` et `fin`, ou `null`), `nombreOeuvres`, `pieceMaitresse` (slug ou `null` si elle n’est pas publique) et `reperes` (`procede`, `tirage`, `exposition`) ; le détail ajoute `oeuvres`. Une catégorie renvoie `id`, `nom` et `nombreOeuvres`.

L’URL de média renvoyée est opaque : `{prefixe}/{id}/{nom-lisible.ext}`, par exemple `/medias/482/vue-atelier.jpg`. Elle ne contient aucun fragment du chemin de stockage, et seul l’identifiant résout le fichier : le nom final est lisible pour les visiteurs et les moteurs, mais indifférent au serveur. Le stockage interne peut donc être réorganisé sans invalider les adresses déjà diffusées.

## Routes d’administration

| Méthode et route | Effet |
| --- | --- |
| `GET /api/admin/oeuvres` | Liste paginée ; filtres `statut`, `serieId`, `categorieId`, `annee`, `q`, `corbeille`. Hors corbeille par défaut. |
| `POST /api/admin/oeuvres` | Créer un brouillon ; 201, `Location` et la représentation créée. |
| `GET /api/admin/oeuvres/{id}` | Lire la fiche complète, y compris traductions, statut et données de corbeille. |
| `PATCH /api/admin/oeuvres/{id}` | Modifier les champs autorisés ; aucune publication implicite. |
| `POST /api/admin/oeuvres/{id}/publier` | Vérifier les règles de publication et publier ; 422 si invalides. |
| `POST /api/admin/oeuvres/{id}/depublier` | Repasser en brouillon. |
| `DELETE /api/admin/oeuvres/{id}` | Placer en corbeille ; 204 ; opération idempotente. |
| `POST /api/admin/oeuvres/{id}/restaurer` | Sortir de la corbeille ; 204 ; opération idempotente. |
| `GET /api/admin/series`, `GET /api/admin/series/{id}` | Liste paginée et fiche complète. |
| `POST /api/admin/series`, `PATCH /api/admin/series/{id}` | Créer un brouillon ou modifier une série. |
| `POST /api/admin/series/{id}/publier`, `POST /api/admin/series/{id}/depublier` | Changer le statut après validation. |
| `DELETE /api/admin/series/{id}` | Supprimer la série définitivement, détacher ses œuvres sans les supprimer et retirer la pièce maîtresse ; 204. |
| `GET /api/admin/categories`, `GET /api/admin/categories/{id}` | Liste paginée et fiche complète. |
| `POST /api/admin/categories`, `PATCH /api/admin/categories/{id}` | Créer ou modifier une catégorie. |
| `DELETE /api/admin/categories/{id}` | Supprimer la catégorie et ses associations définitivement, sans supprimer les œuvres ; 204. |
| `GET /api/admin/medias` | Liste paginée, du plus récent au plus ancien. |
| `POST /api/admin/medias` | Déposer un fichier (`multipart/form-data`) ; 201, `Location` et la fiche créée. |
| `GET /api/admin/medias/{id}` | Fiche du média : dimensions, taille, type, textes alternatifs et URL. |
| `PATCH /api/admin/medias/{id}` | Modifier `altFr` et `altEn` ; corps JSON. |
| `DELETE /api/admin/medias/{id}` | Supprimer le média et son fichier ; 204, ou 409 s’il est encore utilisé. |
| `GET /api/admin/medias/{id}/fichier` | Aperçu du fichier pour l’administration, quel que soit l’état des œuvres. |
| `GET /api/admin/films` | Liste paginée ; filtres `statut` et `q`. |
| `POST /api/admin/films` | Créer un brouillon ; 201 et `Location`. |
| `GET /api/admin/films/{id}`, `PATCH /api/admin/films/{id}` | Lire et modifier la fiche complète. |
| `POST /api/admin/films/{id}/publier`, `POST /api/admin/films/{id}/depublier` | Changer le statut après validation. |
| `DELETE /api/admin/films/{id}` | Supprimer le film et ses sous-titres définitivement ; 204. |
| `POST /api/admin/films/{id}/sous-titres/{langue}` | Déposer une piste WebVTT (`multipart`) ; remplace celle de la langue. |
| `DELETE /api/admin/films/{id}/sous-titres/{langue}` | Retirer la piste de cette langue ; 204. |

Les séries et les catégories n’ont pas de corbeille : leur suppression est immédiate et définitive.

Les champs d’une œuvre modifiables sont `slug`, `titreFr`, `titreEn`, `presentationFr`, `presentationEn`, `annee`, `serieId`, `categorieIds`, `mediaId`, `visibleIndex`, `miseEnAvant`, `ordreIndex`, `ordreSerie`, les champs techniques (`procedeFr`, `procedeEn`, `iterations`, `tirageFr`, `tirageEn`, `format`, `edition`), `prixSurDemande`, `prix`, `nombreTotal`, `nombreRestant` et les surcharges SEO françaises et anglaises décrites dans le [modèle métier](/guide/modele-metier). Une création exige `slug` et `titreFr` ; les autres champs sont facultatifs selon leur nullabilité et les règles de publication. Les relations inconnues renvoient 422 ; une œuvre a au plus une série et plusieurs catégories. `prix` est une chaîne décimale d’au plus deux décimales ; `nombreTotal` et `nombreRestant` sont des entiers positifs ou nuls. La mise en avant remplace l’œuvre précédemment mise en avant dans la même transaction, l’unicité étant garantie par un index en base.

Une série accepte `slug`, `titreFr`, `titreEn`, `introductionFr`, `introductionEn`, `visibleIndex`, `ordreIndex`, `pieceMaitresseId` et les repères traduits (`procedeFr`, `procedeEn`, `tirageFr`, `tirageEn`, `expositionFr`, `expositionEn`) ; la pièce maîtresse doit appartenir à la série, sinon 422. L’ordre des œuvres se modifie par leurs `ordreSerie`, une œuvre à la fois. Une catégorie accepte `nomFr`, `nomEn` et `dansFiltres`. Les identifiants, dates et statuts ne sont pas modifiables par `PATCH` ; une valeur refusée n’est jamais écrite, même partiellement.

## Médias

Décisions du 4 décembre 2026, implémentées.

**Stockage.** Les fichiers sont rangés sur le disque du serveur dans `app.media_dir` (`back/var/medias`), **hors de `public/`** : le serveur web ne les sert jamais directement. Symfony lit le fichier et le renvoie, ce qui permet de contrôler l’accès. Le chemin interne est engendré côté serveur sous la forme `AAAA/MM/{32 caractères hexadécimaux}.{ext}` ; il ne dérive ni du nom fourni par le client ni de son contenu, et n’est jamais exposé. Le nom d’origine est conservé pour l’affichage dans l’administration, mais n’intervient dans aucun chemin.

**Types et tailles.** Seules les images sont acceptées dans ce lot : JPEG, PNG et WebP, 15 Mo au plus par fichier (`app.media_max_bytes`). Le type est déterminé par le **contenu réel** du fichier, puis confirmé par la lecture de ses dimensions : un fichier renommé en `.jpg` ou annoncé `image/jpeg` à tort est refusé en 422 et n’est pas conservé. La vidéo n’est pas acceptée ; elle dépend des décisions d’encodage et d’hébergement encore ouvertes.

**Métadonnées.** Les métadonnées sont retirées à la réception : EXIF, XMP, IPTC, commentaires et horodatages. Une photographie prise au téléphone porte souvent les coordonnées GPS du lieu de prise de vue, donc potentiellement l’adresse de l’atelier ; elles ne doivent pas se retrouver dans un fichier téléchargeable. Le **profil de couleur ICC est conservé**, car le retirer modifierait le rendu des couleurs de l’œuvre. Le nettoyage travaille sur le conteneur du fichier, sans décoder ni réencoder l’image : la qualité est intacte et aucune extension de traitement d’images n’est nécessaire. Le fichier stocké est donc le fichier nettoyé, et `taille` reflète cette version ; un contenu dont la structure est inattendue est conservé tel quel plutôt que corrompu.

Le dépôt se fait en `multipart/form-data` : le fichier dans le champ `fichier`, et facultativement `altFr` et `altEn`. Un dépôt sans fichier renvoie 400. Dépasser la taille maximale renvoie 422 avec le champ `fichier`. **Le serveur applicatif doit autoriser des corps de requête suffisants** : l’image Docker fixe `upload_max_filesize=15M` et `post_max_size=20M` ; un hébergement de production doit faire au moins autant, sinon le dépôt échoue avant d’atteindre Symfony.

**Accès public.** `GET /medias/{id}/{nom}` sert le fichier uniquement si le média illustre au moins une œuvre **publique**, c’est-à-dire publiée et hors corbeille. Un média rattaché seulement à un brouillon ou à une œuvre en corbeille répond 404, comme l’œuvre elle-même : rien d’un travail non publié ne fuit par l’URL de son image. L’administration dispose de `GET /api/admin/medias/{id}/fichier` pour voir le fichier dans tous les cas. Les réponses publiques sont mises en cache un an et marquées `immutable`, l’aperçu administrateur est privé et non stocké.

**Variantes d’images.** Décision du 4 décembre 2026 : **le backend ne produit aucun dérivé**. Il sert l’original nettoyé, et les variantes sont produites à la volée par Next.js, qui dispose de son propre cache. L’API n’expose donc aucune URL de variante, aucun état de traitement et aucune reprise après échec, et le stockage ne contient qu’un fichier par média. Les cibles d’affichage retenues, configurées dans `front/next.config.ts`, sont AVIF puis WebP en repli, aux largeurs 480, 960, 1440 et 1920 pour les images pleine largeur, et 240, 320 et 480 pour les images contraintes par leur conteneur. Le serveur Next doit pouvoir joindre `/medias` sur le backend : une réécriture est prévue à cet effet. Si le service des fichiers passe un jour par un cache ou un serveur web, ou si un client autre que Next consomme l’API, des dérivés côté serveur pourront être ajoutés sans changer les URL existantes.

**Réutilisation et suppression.** Un même média peut illustrer plusieurs œuvres. Sa suppression est **refusée en 409** tant qu’une œuvre le référence, y compris une œuvre en corbeille ; la réponse indique le nombre d’œuvres concernées et liste leurs slugs dans `fields.oeuvres`. Il faut donc détacher le média (`PATCH` de l’œuvre avec `mediaId: null`) avant de le supprimer. Ce refus protège les œuvres publiées, qui ne peuvent pas rester publiées sans image. Une fois le média libre, la suppression retire l’enregistrement puis le fichier ; un enregistrement dont le fichier a disparu reste supprimable, et sa lecture répond 404.

Rappel : publier une œuvre exige un texte alternatif français non vide sur son média. Ce texte est porté par le média, donc partagé par toutes les œuvres qui l’utilisent.

## Films

Décisions du 4 décembre 2026, implémentées.

**Hébergement et lecture.** Le fichier vidéo est hébergé par le site et servi **tel quel, sans transcodage**. L’artiste dépose un MP4 déjà prêt pour le web (H.264 et AAC), par la même route que les autres médias : le type est déterminé sur le contenu réel, et un média vidéo ne peut pas illustrer une œuvre, de même qu’une image ne peut pas servir de vidéo à un film (422 dans les deux cas). La taille maximale est de 500 Mo (`app.video_max_bytes`), ce qui tient dans une seule requête ; au-delà il faudrait un dépôt fractionné, qui n’existe pas. Les fichiers sont servis avec `Accept-Ranges: bytes` et honorent les requêtes par plage, donc la navigation dans la vidéo fonctionne. Il n’y a **ni variante de qualité, ni débit adaptatif, ni affiche extraite automatiquement** : l’affiche est une image déposée séparément.

**Métadonnées vidéo.** Contrairement aux images, les métadonnées d’un MP4 ne sont **pas retirées** : aucun outil du conteneur ne sait le faire sans réencoder. Un fichier exporté par un logiciel de montage peut donc contenir un nom d’auteur, un logiciel ou une date. À vérifier à la source si c’est un sujet.

**Champs.** Un film porte `slug`, `titreFr`, `titreEn`, `synopsisFr`, `synopsisEn`, `annee`, `dureeSecondes`, `creditsFr`, `creditsEn`, `afficheId`, `videoId`, `visibleIndex`, `miseEnAvant` et `ordreIndex`. La durée est **saisie à la main**, en secondes strictement positives : sans outil vidéo, elle ne peut pas être lue dans le fichier. Il n’y a pas de surcharges SEO ni de bloc « sélections et festivals ».

**Publication.** Publier un film exige un titre français, un slug valide, une affiche dont le texte alternatif français n’est pas vide, et un fichier vidéo ; sinon 422 sur `afficheId` ou `videoId`. Un film publié et `visibleIndex` figure dans l’index ; publié mais masqué, il reste accessible par son slug. Un brouillon répond 404, et sa vidéo comme ses sous-titres ne sont pas servis. **Un seul film est à la une**, le précédent étant retiré dans la même transaction, l’unicité étant garantie par un index en base. Les films **n’ont pas de corbeille** : leur suppression est immédiate et définitive, comme pour les séries et les catégories ; elle retire les pistes de sous-titres et leurs fichiers, mais conserve l’affiche et la vidéo, qui appartiennent à la médiathèque.

**Film suivant.** Il est **déduit de l’ordre d’affichage public** et n’est pas stocké : la fiche renvoie `suivant` (slug et titre), c’est-à-dire le film qui suit dans l’index, en revenant au premier après le dernier. Changer `ordreIndex` change donc la suite sans rien saisir, et dépublier un film le retire de la chaîne sans laisser de référence cassée. `suivant` vaut `null` s’il n’y a qu’un seul film public.

**Sous-titres.** Une piste **WebVTT** par langue, `fr` et `en`, déposée en `multipart/form-data` sur une route propre au film ; le contenu réel doit commencer par `WEBVTT`, sinon 422. Déposer pour une langue déjà présente remplace la piste et son fichier. Les pistes sont servies sur `/sous-titres/{id}/{langue}.vtt`, uniquement si leur film est publié, avec le type `text/vtt`. Une langue hors `fr` et `en` n’est pas une route et répond 404. La taille est limitée à 1 Mo (`app.sous_titre_max_bytes`).

## Ce que cette API ne fait pas

Ces opérations ne sont ni implémentées ni contractées : textes des pages fixes et réglages, messages de contact, fusion de catégories, réordonnancement groupé, règles de concurrence associées et purge automatique de la corbeille. Le **transcodage vidéo** n’existe pas, par décision : les champs `duree`, `etatTraitement`, `progressionTraitement` et `erreurTraitement` du média restent inutilisés, la durée affichée étant celle saisie sur le film. Les dérivés d’images ne figurent pas ici non plus : ils relèvent du front, par décision.

Restent également à trancher : l’activation de la langue anglaise, la forme unique des erreurs de session et des erreurs métier, la stratégie de sauvegarde du répertoire des médias, et le service des fichiers par un cache ou un serveur web en production, qui pourra remplacer la lecture par PHP sans changer les URL. Ce dernier point devient plus sensible avec la vidéo : servir plusieurs centaines de mégaoctets par PHP n’est pas une solution de production durable, et aucune mesure de charge n’a été faite.
