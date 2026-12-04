# Vérifications du projet

Choisir les contrôles adaptés aux changements réalisés. Les commandes ci-dessous sont à lancer depuis la racine du dépôt, sauf indication contraire. Les installations nécessitent les versions et outils indiqués dans le [guide de développement](/guide/developpement).

## Front Next.js

Après installation des dépendances avec `cd front && npm ci`, lancer depuis la racine :

```bash
cd front
npm run lint
npm run build
```

Le lint vérifie le code et la compilation vérifie notamment les types. Pour une modification d'interface, contrôler également les pages et interactions concernées dans un navigateur, sur ordinateur et sur mobile quand c'est pertinent.

## Back Symfony

Après installation des dépendances avec `cd back && composer install --no-interaction`, lancer depuis la racine :

```bash
cd back
composer validate --strict --no-check-publish
composer check-platform-reqs
find src config public bin -type f -name '*.php' -print0 | xargs -0 -r -n1 php -l
php bin/console lint:yaml config
php bin/console lint:container
```

Ces commandes vérifient le manifeste, la plateforme PHP, la syntaxe et la configuration. Pour vérifier le comportement du modèle de données et de l'authentification, lancer les tests PHPUnit dans le conteneur :

```bash
docker compose exec back php vendor/bin/phpunit
```

Ces tests utilisent une base `oeuvres_test` isolée, créée par le script `docker/mysql/initdb/01-oeuvres-test.sql` lors du premier démarrage de MySQL et par le premier lancement des tests. Ils ne touchent pas aux données de développement :

- `PersistanceOeuvresTest` : persistance et invariants du modèle ;
- `SecuriteAdministrationTest` : parcours de sécurité de l'administration, e-mails capturés en local ;
- `ApiPubliqueTest` : routes publiques, visibilité, filtres et pagination ;
- `AdministrationOeuvresApiTest` et `AdministrationSeriesCategoriesApiTest` : cycle de vie, validation et conflits des routes d'administration ;
- `AccesAdministrationApiTest` : refus des routes d'administration sans session ;
- `MediasApiTest` : dépôt, URL publiques, accès au fichier, refus de type et de suppression ;
- `StockageMediasTest` : validation du dépôt au niveau du service, dépassement de taille compris ;
- `NettoyeurMetadonneesTest` : retrait des métadonnées par format, et contenu inattendu laissé intact ;
- `FilmsApiTest` : films et sous-titres, publication, film suivant, mise à la une, service des fichiers et requêtes par plage.

Les tests de médias déposent de vrais fichiers dans `back/var/medias-test`, distinct du stockage de développement `back/var/medias`, et le vident après chaque test.

La CI lance ces tests dans le travail « Tests Symfony et migrations », avec un service MySQL 8.4 jetable ; voir [CI et déploiement](/guide/ci-cd).

Pour contrôler les migrations sur une base vide puis avec des données, sans toucher aux bases de développement et de test, créer une base jetable et la cibler par `DATABASE_URL` :

```bash
docker compose exec database mysql -uroot -proot_local -e "CREATE DATABASE IF NOT EXISTS \`oeuvres_cycle\` CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci; GRANT ALL PRIVILEGES ON \`oeuvres_cycle\`.* TO 'oeuvres'@'%'; FLUSH PRIVILEGES;"
```

```bash
docker compose exec -e DATABASE_URL="mysql://oeuvres:oeuvres_local@database:3306/oeuvres_cycle?serverVersion=8.4.0&charset=utf8mb4" back sh -c 'php bin/console doctrine:migrations:migrate --no-interaction && php bin/console doctrine:schema:validate'
```

Insérer ensuite quelques lignes, revenir d'une version (`doctrine:migrations:migrate "DoctrineMigrations\VersionAAAAMMJJHHMMSS"`), remonter et revalider le schéma. Supprimer la base jetable après contrôle :

```bash
docker compose exec database mysql -uroot -proot_local -e "DROP DATABASE \`oeuvres_cycle\`;"
```

Pour l'interface d'administration, contrôler également dans un navigateur le parcours lien e-mail (avec Mailpit), mot de passe, refus sans session et déconnexion, au clavier et sur écran étroit.

## Docker

Depuis la racine, avec Docker et Docker Compose disponibles :

```bash
docker compose config --quiet
docker compose build
```

Pour vérifier le démarrage et les services : `docker compose up --build`, puis consulter les adresses indiquées dans le [guide de développement](/guide/developpement). Pour les arrêter : `docker compose down`.

## Documentation

Après installation des dépendances avec `cd docs && npm ci`, lancer depuis la racine :

```bash
cd docs
npm run build
```

La compilation vérifie notamment les liens internes ; relire aussi le contenu pour confirmer qu'il correspond au projet.

## CI et limites

Le workflow `.github/workflows/ci.yml` exécute ces contrôles techniques sur GitHub après installation des dépendances, ainsi que les tests PHPUnit et les migrations sur une base MySQL jetable. Les contrôles visuels, les interactions et l'exactitude de la documentation nécessitent une vérification adaptée au changement.
