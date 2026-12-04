<?php

declare(strict_types=1);

namespace App\Api;

/**
 * Erreur renvoyée au client sous la forme {"error":{"code","message","fields"?}}.
 */
class ErreurApi extends \RuntimeException
{
    /**
     * @param array<string, list<string>> $champs
     */
    public function __construct(
        private readonly string $codeErreur,
        public readonly int $statutHttp,
        string $message,
        public readonly array $champs = [],
    ) {
        parent::__construct($message);
    }

    public function code(): string
    {
        return $this->codeErreur;
    }
}
