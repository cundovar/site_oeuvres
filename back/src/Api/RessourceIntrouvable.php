<?php

declare(strict_types=1);

namespace App\Api;

final class RessourceIntrouvable extends ErreurApi
{
    public function __construct(string $message = 'Ressource introuvable.')
    {
        parent::__construct('NOT_FOUND', 404, $message);
    }
}
