<?php

declare(strict_types=1);

namespace App\Service;

use App\Api\RessourceIntrouvable;
use App\Entity\Media;
use App\Entity\SousTitre;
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
     * Sert une piste de sous-titres. Le type est fixé par le serveur : le
     * contenu a été validé au dépôt comme étant du WebVTT.
     */
    public function reponseSousTitre(SousTitre $sousTitre, bool $cachePublic): Response
    {
        $chemin = $sousTitre->getCheminStockage();
        if (!$this->stockage->fichierInterneExiste($chemin)) {
            throw new RessourceIntrouvable();
        }

        return $this->preparer(
            $this->stockage->cheminAbsolu($chemin),
            'text/vtt; charset=utf-8',
            $sousTitre->getLangue()->value . '.vtt',
            $cachePublic,
        );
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

        return $this->preparer(
            $this->stockage->chemin($media),
            $media->getMimeType(),
            $this->stockage->nomPublic($media),
            $cachePublic,
        );
    }

    /**
     * BinaryFileResponse honore les requêtes par plage, ce qui permet de
     * naviguer dans une vidéo servie telle quelle.
     */
    private function preparer(string $chemin, string $typeContenu, string $nomFichier, bool $cachePublic): Response
    {
        $reponse = new BinaryFileResponse($chemin);
        $reponse->headers->set('Content-Type', $typeContenu);
        $reponse->setContentDisposition(HeaderUtils::DISPOSITION_INLINE, $nomFichier);
        $reponse->headers->set('X-Content-Type-Options', 'nosniff');
        $reponse->headers->set('Accept-Ranges', 'bytes');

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
