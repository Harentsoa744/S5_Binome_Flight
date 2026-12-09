<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Model\UtilisateurModel;
use App\Utils\Config;
use PDO;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class UtilisateurModelTest extends TestCase
{
    private string $databasePath;
    private UtilisateurModel $model;

    protected function setUp(): void
    {
        $databasePath = tempnam(sys_get_temp_dir(), 'users-test-');
        if ($databasePath === false) {
            throw new RuntimeException('Unable to create the test database.');
        }
        $this->databasePath = $databasePath;
        $pdo = new PDO('sqlite:' . $this->databasePath);
        $pdo->exec(
            "CREATE TABLE utilisateurs (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                nom TEXT NOT NULL,
                email TEXT NOT NULL,
                mot_de_passe TEXT NOT NULL,
                role TEXT NOT NULL,
                date_creation TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
            )"
        );
        $pdo->exec(
            "INSERT INTO utilisateurs (nom, email, mot_de_passe, role)
             VALUES ('Gestionnaire', 'gestionnaire@example.test', 'hash', 'user')"
        );

        $this->model = new UtilisateurModel(new Config([
            'database' => [
                'driver' => 'sqlite',
                'file_path' => $this->databasePath,
            ],
        ]));
        unset($pdo);
    }

    protected function tearDown(): void
    {
        unset($this->model);
        gc_collect_cycles();
        if (is_file($this->databasePath)) {
            unlink($this->databasePath);
        }
    }

    public function testAdminCanListUsersAndUpdateTheirRole(): void
    {
        $users = $this->model->trouverTous();
        self::assertCount(1, $users);
        self::assertSame('user', $users[0]['role']);

        self::assertTrue($this->model->modifierRole($users[0]['id'], 'gestionnaire'));
        self::assertSame('gestionnaire', $this->model->trouverTous()[0]['role']);
    }
}
