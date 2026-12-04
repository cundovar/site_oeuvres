<?php

declare(strict_types=1);

namespace App\Api;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Met en forme les erreurs métier de l'API : {"error":{"code","message","fields"?}}.
 */
final class EcouteurExceptions implements EventSubscriberInterface
{
    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::EXCEPTION => ['surException', 20]];
    }

    public function surException(ExceptionEvent $evenement): void
    {
        $erreur = $evenement->getThrowable();
        if (!$erreur instanceof ErreurApi) {
            return;
        }

        $contenu = ['error' => [
            'code' => $erreur->code(),
            'message' => $erreur->getMessage(),
        ]];
        if ($erreur->champs !== []) {
            $contenu['error']['fields'] = $erreur->champs;
        }

        $evenement->setResponse(new JsonResponse($contenu, $erreur->statutHttp));
    }
}
