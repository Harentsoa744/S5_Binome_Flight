<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Utils\ValidationProduit;
use PHPUnit\Framework\TestCase;

class ValidationProduitTest extends TestCase
{
    /**
     * @param array<string,string> $input
     * @return array<string,string>
     */
    private function erreurs(array $input): array
    {
        return ValidationProduit::valider(
            $input,
            static fn(int $id): bool => $id === 1
        );
    }

    public function testRejectsInvalidProductFields(): void
    {
        $base = [
            'nom' => 'Produit',
            'prix' => '1000',
            'stock' => '10',
            'categorie_id' => '1',
        ];

        self::assertArrayHasKey('nom', $this->erreurs([...$base, 'nom' => '']));
        self::assertArrayHasKey('nom', $this->erreurs([...$base, 'nom' => str_repeat('x', 161)]));
        self::assertArrayHasKey('prix', $this->erreurs([...$base, 'prix' => '-1']));
        self::assertArrayHasKey('prix', $this->erreurs([...$base, 'prix' => 'abc']));
        self::assertArrayHasKey('stock', $this->erreurs([...$base, 'stock' => '-1']));
        self::assertArrayHasKey('categorie_id', $this->erreurs([...$base, 'categorie_id' => '999']));
    }
}
