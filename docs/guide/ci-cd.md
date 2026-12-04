# CI et déploiement

Le workflow GitHub Actions vérifie les pushs et les pull requests, et peut être lancé manuellement. Il exécute le lint et la compilation du front, les vérifications Composer et Symfony, les tests backend, la construction des images Docker et la compilation de la documentation.

Le travail « Tests Symfony et migrations » démarre un service MySQL 8.4 jetable et contrôle, dans cet ordre : les migrations sur une base vide suivies de `doctrine:schema:validate`, un aller-retour de migration avec des données insérées pour la circonstance, puis la suite PHPUnit. La base, l'utilisateur et `APP_SECRET` de ce travail sont des valeurs de CI ; aucun secret de production n'est employé et aucune donnée réelle n'est utilisée.

La CI vérifie la documentation techniquement, mais ne peut pas garantir que son contenu reflète tous les changements. Elle ne couvre pas les contrôles visuels ni les interactions d'interface.

Le déploiement reste à définir selon l'hébergement choisi. Les images Docker actuelles sont destinées au développement et ne constituent pas une configuration de production.
