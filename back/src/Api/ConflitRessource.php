<?php

declare(strict_types=1);

namespace App\Api;

final class ConflitRessource extends ErreurApi
{
    /**
     * @param array<string, list<string>> $champs détail facultatif du conflit
     */
    public function __construct(string $message = 'Conflit avec l’état actuel de la ressource.', array $champs = [])
    {
        parent::__construct('CONFLICT', 409, $message, $champs);
    }
}
