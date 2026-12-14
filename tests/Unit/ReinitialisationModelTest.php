<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Model\ReinitialisationModel;
use App\Utils\Config;
use App\Utils\LogMailer;
use PDO;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class ReinitialisationModelTest extends TestCase
{
    private string $databasePath;
    private PDO $pdo;
    private ReinitialisationModel $model;

    protected function setUp(): void
    {
        $databasePath = tempnam(sys_get_temp_dir(), 'reset-test-');
        if ($databasePath === false) {
            throw new RuntimeException('Impossible de créer la base temporaire.');
        }
        $this->databasePath = $databasePath;
        $this->pdo = new PDO('sqlite:' . $this->databasePath);
        $this->pdo->exec('PRAGMA foreign_keys = ON');
        $this->pdo->exec(
            'CREATE TABLE utilisateurs (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                nom TEXT NOT NULL,
                email TEXT NOT NULL UNIQUE,
                mot_de_passe TEXT NOT NULL,
                role TEXT NOT NULL DEFAULT "user"
            )'
        );
        $migration = dirname(__DIR__, 2) . '/migrations/20261215000000_create_password_resets.sql';
        $sql = file_get_contents($migration);
        if (!is_string($sql)) {
            throw new RuntimeException('Impossible de lire la migration.');
        }
        $this->pdo->exec($sql);
        $this->pdo->exec(
            "INSERT INTO utilisateurs (nom, email, mot_de_passe, role)
             VALUES ('Utilisateur Test', 'test@example.test', '', 'user')"
        );
        $this->pdo->exec(
            "UPDATE utilisateurs SET mot_de_passe = '" .
            password_hash('AncienMot123', PASSWORD_DEFAULT) .
            "' WHERE email = 'test@example.test'"
        );

        $this->model = new ReinitialisationModel(new Config([
            'database' => [
                'driver' => 'sqlite',
                'file_path' => $this->databasePath,
            ],
        ]));
    }

    protected function tearDown(): void
    {
        unset($this->model);
        gc_collect_cycles();
        if (is_file($this->databasePath)) {
            unlink($this->databasePath);
        }
    }

    private function userId(): int
    {
        $stmt = $this->pdo->prepare(
            'SELECT id FROM utilisateurs WHERE email = :email'
        );
        $stmt->execute([':email' => 'test@example.test']);
        return (int) $stmt->fetchColumn();
    }

    public function testTokenIsHashedAndExpiresAtThirtyMinutes(): void
    {
        $maintenant = 1700000000;
        $jeton = $this->model->enregistrerDemande(
            'test@example.test',
            $this->userId(),
            $maintenant
        );
        self::assertIsString($jeton);

        $stmt = $this->pdo->prepare(
            'SELECT token_hash, expires_at FROM password_resets WHERE token_hash IS NOT NULL'
        );
        $stmt->execute();
        $ligne = $stmt->fetch(PDO::FETCH_ASSOC);
        self::assertIsArray($ligne);
        self::assertSame(hash('sha256', $jeton), $ligne['token_hash']);
        self::assertNotSame($jeton, $ligne['token_hash']);
        self::assertTrue($this->model->jetonValide($jeton, $maintenant + 1799));
        self::assertFalse($this->model->jetonValide($jeton, $maintenant + 1801));
    }

    public function testTokenIsSingleUseAndChangesPassword(): void
    {
        $maintenant = 1700000000;
        $jeton = $this->model->enregistrerDemande(
            'test@example.test',
            $this->userId(),
            $maintenant
        );
        self::assertIsString($jeton);
        self::assertTrue($this->model->reinitialiser($jeton, 'NouveauMot123', $maintenant + 10));
        self::assertFalse($this->model->reinitialiser($jeton, 'EncoreNouveau123', $maintenant + 11));
        self::assertFalse($this->model->jetonValide($jeton, $maintenant + 11));

        $stmt = $this->pdo->prepare(
            'SELECT mot_de_passe FROM utilisateurs WHERE email = :email'
        );
        $stmt->execute([':email' => 'test@example.test']);
        $hash = $stmt->fetchColumn();
        self::assertIsString($hash);
        self::assertTrue(password_verify('NouveauMot123', $hash));
        self::assertFalse(password_verify('AncienMot123', $hash));
    }

    public function testNewTokenInvalidatesPreviousToken(): void
    {
        $maintenant = 1700000000;
        $ancien = $this->model->enregistrerDemande(
            'test@example.test',
            $this->userId(),
            $maintenant
        );
        $nouveau = $this->model->enregistrerDemande(
            'test@example.test',
            $this->userId(),
            $maintenant + 60
        );
        self::assertIsString($ancien);
        self::assertIsString($nouveau);
        self::assertFalse($this->model->jetonValide($ancien, $maintenant + 61));
        self::assertTrue($this->model->jetonValide($nouveau, $maintenant + 61));
    }

    public function testRateLimitIsPerEmailAndUnknownAddressesCount(): void
    {
        $maintenant = 1700000000;
        self::assertNull($this->model->enregistrerDemande(
            'inconnu@example.test',
            null,
            $maintenant
        ));
        self::assertNull($this->model->enregistrerDemande(
            'inconnu@example.test',
            null,
            $maintenant + 10
        ));
        self::assertNull($this->model->enregistrerDemande(
            'inconnu@example.test',
            null,
            $maintenant + 20
        ));
        self::assertTrue($this->model->limiteAtteinte('inconnu@example.test', $maintenant + 30));
        self::assertFalse($this->model->limiteAtteinte('autre@example.test', $maintenant + 30));
        self::assertFalse($this->model->limiteAtteinte(
            'inconnu@example.test',
            $maintenant + 3630
        ));
    }

    public function testLogMailerWritesDestinationSubjectAndLink(): void
    {
        $fichier = tempnam(sys_get_temp_dir(), 'mail-test-');
        if ($fichier === false) {
            throw new RuntimeException('Impossible de créer le fichier temporaire.');
        }
        $mailer = new LogMailer($fichier);
        $mailer->envoyer(
            'test@example.test',
            'Réinitialisation',
            'Lien : http://localhost:8000/reinitialisation/abc'
        );
        $contenu = file_get_contents($fichier);
        self::assertIsString($contenu);
        self::assertStringContainsString('test@example.test', $contenu);
        self::assertStringContainsString('Réinitialisation', $contenu);
        self::assertStringContainsString('/reinitialisation/abc', $contenu);
        unlink($fichier);
    }
}
