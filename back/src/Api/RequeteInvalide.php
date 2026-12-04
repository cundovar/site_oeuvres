<?php

declare(strict_types=1);

namespace App\Api;

final class RequeteInvalide extends ErreurApi
{
    public function __construct(string $message = 'Requête invalide.')
    {
        parent::__construct('INVALID_REQUEST', 400, $message);
    }
}
