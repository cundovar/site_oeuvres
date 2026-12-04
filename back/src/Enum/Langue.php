<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Langues du site. Le français est la langue de lancement ; l'anglais est
 * prévu dans le modèle mais son activation publique reste à décider.
 */
enum Langue: string
{
    case Francais = 'fr';
    case Anglais = 'en';
}
