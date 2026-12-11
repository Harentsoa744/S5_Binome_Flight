<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

class UserInterfaceTest extends TestCase
{
    private Environment $twig;

    protected function setUp(): void
    {
        $this->twig = new Environment(
            new FilesystemLoader(dirname(__DIR__, 2) . '/app/views'),
            ['cache' => false]
        );
    }

    public function testFlashMessageHasAccessibleTextAndStatus(): void
    {
        $html = $this->twig->render('layout.twig', [
            'base_url' => '/',
            'csrf_token' => '',
            'utilisateur' => null,
            'flash' => ['type' => 'success', 'message' => 'Le produit a été ajouté.'],
        ]);

        self::assertStringContainsString('role="status"', $html);
        self::assertStringContainsString('aria-live="polite"', $html);
        self::assertStringContainsString('✓', $html);
        self::assertStringContainsString('Le produit a été ajouté.', $html);
    }

    public function testProductDetailLinkKeepsListFiltersAndPage(): void
    {
        $html = $this->twig->render('produits/_liste.twig', [
            'pagination' => [
                'total' => 1,
                'produits' => [[
                    'id' => 23,
                    'nom' => 'Soupe',
                    'description' => '',
                    'prix' => 1000,
                    'image' => null,
                    'disponible' => 1,
                    'categorie' => 'Plats',
                ]],
                'pages' => 2,
                'page' => 2,
            ],
            'filtres' => [
                'q' => 'soupe',
                'categorie' => 3,
                'tri' => 'nom',
                'ordre' => 'asc',
            ],
            'base_url' => '/',
            'utilisateur' => null,
        ]);

        self::assertStringContainsString(
            '/produits/23?q=soupe&amp;categorie=3&amp;tri=nom&amp;ordre=asc&amp;page=2',
            $html
        );
    }

    public function testOrderDetailLinkKeepsListFilters(): void
    {
        $html = $this->twig->render('commandes/index.twig', [
            'commandes' => [[
                'id' => 42,
                'customer_name' => 'Client',
                'email' => 'client@example.test',
                'created_at' => '2026-12-11 09:00:00',
                'status' => 'draft',
                'total' => 2500,
            ]],
            'filtres' => [
                'q' => '',
                'statut' => 'draft',
                'debut' => '2026-12-01',
                'fin' => '2026-12-11',
                'tri' => 'date',
                'ordre' => 'asc',
            ],
            'utilisateur' => ['role' => 'user'],
            'base_url' => '/',
        ]);

        self::assertStringContainsString(
            '/commandes/42?q=&amp;statut=draft&amp;debut=2026-12-01&amp;fin=2026-12-11&amp;tri=date&amp;ordre=asc',
            $html
        );
    }
}
