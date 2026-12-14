<?php

declare(strict_types=1);

namespace App\Controller;

trait AfficheErreurs
{
    protected function erreur(int $code, string $message = ''): void
    {
        $this->app->response()->status($code);
        $this->app->render('erreur', [
            'code' => $code,
            'titre' => match ($code) {
                400 => 'Requête invalide',
                403 => 'Accès refusé',
                404 => 'Page introuvable',
                default => 'Une erreur est survenue',
            },
            'message' => $message,
            'utilisateur' => $this->session->get('utilisateur'),
            'csrf_token' => method_exists($this, 'csrfToken') ? $this->csrfToken() : '',
        ]);
    }
}
