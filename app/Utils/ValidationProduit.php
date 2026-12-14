<?php

declare(strict_types=1);

namespace App\Utils;

final class ValidationProduit
{
    /**
     * @param array<string,mixed> $input
     * @param callable(int):bool $categorieExiste
     * @return array<string,string>
     */
    public static function valider(array $input, callable $categorieExiste): array
    {
        $erreurs = [];
        $nom = isset($input['nom']) && is_string($input['nom']) ? trim($input['nom']) : '';
        $prixTexte = isset($input['prix']) && is_string($input['prix']) ? $input['prix'] : '';
        $stockTexte = isset($input['stock']) && is_string($input['stock']) ? $input['stock'] : '';
        $categorieTexte = isset($input['categorie_id']) && is_string($input['categorie_id'])
            ? trim($input['categorie_id'])
            : '';

        if ($nom === '' || strlen($nom) > 160) {
            $erreurs['nom'] = 'Le nom du produit est obligatoire (160 caractères maximum).';
        }

        $prix = filter_var($prixTexte, FILTER_VALIDATE_FLOAT);
        if ($prix === false || !is_finite((float) $prix) || (float) $prix > 1000000000 || (float) $prix < 0) {
            $erreurs['prix'] = 'Saisissez un prix valide, positif ou nul, inférieur à 1 milliard.';
        }

        $stock = filter_var($stockTexte, FILTER_VALIDATE_INT);
        if ($stock === false || $stock < 0) {
            $erreurs['stock'] = 'Saisissez un stock entier positif ou nul.';
        }

        if ($categorieTexte !== '') {
            $categorieId = filter_var($categorieTexte, FILTER_VALIDATE_INT);
            if ($categorieId === false || $categorieId < 1 || !$categorieExiste($categorieId)) {
                $erreurs['categorie_id'] = 'Sélectionnez une catégorie valide.';
            }
        }

        return $erreurs;
    }
}
