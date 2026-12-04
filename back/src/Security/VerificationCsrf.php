<?php

declare(strict_types=1);

namespace App\Security;

use App\Security\AuthentificateurMotDePasse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

/**
 * Vérifie le jeton CSRF des mutations d'administration, transmis dans
 * l'en-tête X-CSRF-Token comme pour la déconnexion.
 */
final class VerificationCsrf
{
    public function __construct(private readonly CsrfTokenManagerInterface $jetons)
    {
    }

    public function verifier(Request $requete): void
    {
        $jeton = (string) $requete->headers->get('X-CSRF-Token', '');
        if (!$this->jetons->isTokenValid(new CsrfToken(AuthentificateurMotDePasse::ID_JETON, $jeton))) {
            throw new AccessDeniedException('Jeton CSRF invalide.');
        }
    }
}
