<?php

declare(strict_types=1);

namespace App\Service;

use App\Api\RessourceIntrouvable;
use App\Entity\Media;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response;

/**
 * Construit la réponse qui sert un fichier de média. Le chemin de stockage
 * reste interne : il n'apparaît ni dans l'URL ni dans les en-têtes.
 */
final class ServiceFichiersMedias
{
    public function __construct(private readonly StockageMedias $stockage)
    {
    }

    /**
     * @param bool $cachePublic vrai pour la route publique, dont les réponses
     *                          peuvent être mises en cache par les
     *                          intermédiaires ; faux pour l'aperçu
     *                          administrateur, qui dépend d'une session
     */
    public function reponse(Media $media, bool $cachePublic): Response
    {
        if (!$this->stockage->fichierExiste($media)) {
            throw new RessourceIntrouvable();
        }

        $reponse = new BinaryFileResponse($this->stockage->chemin($media));
        $reponse->headers->set('Content-Type', $media->getMimeType());
        $reponse->setContentDisposition(
            HeaderUtils::DISPOSITION_INLINE,
            $this->stockage->nomPublic($media),
        );
        $reponse->headers->set('X-Content-Type-Options', 'nosniff');

        if ($cachePublic) {
            $reponse->setPublic();
            $reponse->setMaxAge(31536000);
            $reponse->headers->addCacheControlDirective('immutable');
        } else {
            $reponse->setPrivate();
            $reponse->headers->addCacheControlDirective('no-store');
        }

        return $reponse;
    }
}
