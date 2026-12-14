<?php

declare(strict_types=1);

namespace App\Utils;

use RuntimeException;

/** Envoi SIMULÉ : écrit le message dans app/log/mails.log (dossier exclu de Git). */
final class LogMailer
{
    private string $fichier;

    public function __construct(string $fichier = '')
    {
        $this->fichier = $fichier !== '' ? $fichier : dirname(__DIR__) . '/log/mails.log';
    }

    public function envoyer(string $destinataire, string $sujet, string $corps): void
    {
        $dossier = dirname($this->fichier);
        if (!is_dir($dossier) && !mkdir($dossier, 0775, true) && !is_dir($dossier)) {
            throw new RuntimeException('Journal des e-mails inaccessible.');
        }

        $entree = sprintf("[%s UTC]\nÀ : %s\nObjet : %s\n\n%s\n----\n", gmdate('Y-m-d H:i:s'), $destinataire, $sujet, $corps);
        if (file_put_contents($this->fichier, $entree, FILE_APPEND | LOCK_EX) === false) {
            throw new RuntimeException('Impossible d’écrire le journal des e-mails.');
        }
    }
}