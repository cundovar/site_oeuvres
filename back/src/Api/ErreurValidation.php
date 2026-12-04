<?php

declare(strict_types=1);

namespace App\Api;

final class ErreurValidation extends ErreurApi
{
    /**
     * @param array<string, list<string>> $champs
     */
    public function __construct(array $champs, string $message = 'Données invalides.')
    {
        parent::__construct('VALIDATION_FAILED', 422, $message, $champs);
    }
}
