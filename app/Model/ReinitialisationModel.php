<?php

declare(strict_types=1);

namespace App\Model;

use App\Utils\Config;
use App\Utils\DatabaseFactory;
use PDO;
use Throwable;

final class ReinitialisationModel
{
    public const DUREE_JETON = 1800;     // 30 minutes
    public const FENETRE_LIMITE = 3600;  // 1 heure
    public const MAX_PAR_EMAIL = 3;

    private PDO $db;

    public function __construct(Config $config)
    {
        $this->db = DatabaseFactory::create($config);
    }

    public function limiteAtteinte(string $email, ?int $maintenant = null): bool
    {
        $depuis = self::date(($maintenant ?? time()) - self::FENETRE_LIMITE);
        $stmt = $this->db->prepare(
            'SELECT COUNT(*) FROM password_resets
             WHERE email = :email AND created_at >= :depuis'
        );
        $stmt->execute([':email' => strtolower(trim($email)), ':depuis' => $depuis]);
        return (int) $stmt->fetchColumn() >= self::MAX_PAR_EMAIL;
    }

    public function enregistrerDemande(
        string $email,
        ?int $utilisateurId,
        ?int $maintenant = null
    ): ?string
    {
        $maintenant ??= time();
        $email = strtolower(trim($email));
        $maintenantDate = self::date($maintenant);

        $this->db->beginTransaction();
        try {
            if ($utilisateurId === null) {
                $insere = $this->db->prepare(
                    'INSERT INTO password_resets
                     (email, user_id, token_hash, expires_at, used_at, created_at)
                     VALUES (:email, NULL, NULL, NULL, NULL, :cree)'
                );
                $insere->execute([':email' => $email, ':cree' => $maintenantDate]);
                $this->db->commit();
                return null;
            }

            $invalide = $this->db->prepare(
                'UPDATE password_resets SET used_at = :maintenant
                 WHERE user_id = :id AND used_at IS NULL'
            );
            $invalide->execute([':maintenant' => $maintenantDate, ':id' => $utilisateurId]);

            $jeton = bin2hex(random_bytes(32));
            $insere = $this->db->prepare(
                'INSERT INTO password_resets
                 (email, user_id, token_hash, expires_at, used_at, created_at)
                 VALUES (:email, :id, :empreinte, :expire, NULL, :cree)'
            );
            $insere->execute([
                ':email' => $email,
                ':id' => $utilisateurId,
                ':empreinte' => self::empreinte($jeton),
                ':expire' => self::date($maintenant + self::DUREE_JETON),
                ':cree' => $maintenantDate,
            ]);
            $this->db->commit();
            return $jeton;
        } catch (Throwable $exception) {
            $this->db->rollBack();
            throw $exception;
        }
    }

    public function jetonValide(string $jeton, ?int $maintenant = null): bool
    {
        $stmt = $this->db->prepare(
            'SELECT 1 FROM password_resets
             WHERE token_hash = :empreinte AND used_at IS NULL AND expires_at > :maintenant'
        );
        $stmt->execute([
            ':empreinte' => self::empreinte($jeton),
            ':maintenant' => self::date($maintenant ?? time()),
        ]);

        return $stmt->fetchColumn() !== false;
    }

    /** Consomme le jeton ET change le mot de passe, dans une seule transaction. */
    public function reinitialiser(string $jeton, string $nouveauMotDePasse, ?int $maintenant = null): bool
    {
        $maintenant = self::date($maintenant ?? time());
        $empreinte = self::empreinte($jeton);

        $this->db->beginTransaction();
        try {
            // UPDATE atomique : un seul appel peut réussir, même si deux requêtes arrivent ensemble
            $consomme = $this->db->prepare(
                'UPDATE password_resets SET used_at = :utilise
                 WHERE token_hash = :empreinte AND used_at IS NULL AND expires_at > :maintenant'
            );
            $consomme->execute([':utilise' => $maintenant, ':empreinte' => $empreinte, ':maintenant' => $maintenant]);
            if ($consomme->rowCount() !== 1) {
                $this->db->rollBack();

                return false;
            }

            $lecture = $this->db->prepare('SELECT user_id FROM password_resets WHERE token_hash = :empreinte');
            $lecture->execute([':empreinte' => $empreinte]);
            $userIdValue = $lecture->fetchColumn();
            if (!is_int($userIdValue) && !is_string($userIdValue)) {
                $this->db->rollBack();
                return false;
            }
            $utilisateurId = (int) $userIdValue;
            if ($utilisateurId < 1) {
                $this->db->rollBack();
                return false;
            }

            $miseAJour = $this->db->prepare('UPDATE utilisateurs SET mot_de_passe = :hash WHERE id = :id');
            $miseAJour->execute([
                ':hash' => password_hash($nouveauMotDePasse, PASSWORD_DEFAULT),
                ':id' => $utilisateurId,
            ]);
            $this->db->commit();

            return true;
        } catch (Throwable $exception) {
            $this->db->rollBack();
            throw $exception;
        }
    }

    private static function empreinte(string $jeton): string
    {
        return hash('sha256', $jeton);
    }

    private static function date(int $horodatage): string
    {
        return gmdate('Y-m-d H:i:s', $horodatage);   // UTC, même format que CURRENT_TIMESTAMP
    }
}