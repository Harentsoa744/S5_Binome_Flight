<?php

declare(strict_types=1);

use App\Utils\Config;
use App\Utils\DatabaseFactory;
use App\Utils\Env;

$projectRoot = dirname(__DIR__);

require $projectRoot . '/vendor/autoload.php';

Env::load($projectRoot . '/.env');
$fileConfig = require $projectRoot . '/app/config/config.php';
$environment = $_ENV;

foreach (array_keys(Config::ENV_MAP) as $environmentVariable) {
    $value = getenv($environmentVariable);
    if ($value !== false && $value !== '') {
        $environment[$environmentVariable] = $value;
    }
}

$config = new Config(Config::mergeEnv($fileConfig, $environment));
$db = DatabaseFactory::create($config);

$users = [
    [
        'nom' => 'Administrateur Demo',
        'email' => 'admin@flight.test',
        'password' => 'Admin1234',
        'role' => 'admin',
    ],
    [
        'nom' => 'Gestionnaire Demo',
        'email' => 'gestionnaire@flight.test',
        'password' => 'GestionDemo!2026',
        'role' => 'gestionnaire',
    ],
    [
        'nom' => 'Commercial Demo',
        'email' => 'commercial@flight.test',
        'password' => 'CommercialDemo!2026',
        'role' => 'commercial',
    ],
    [
        'nom' => 'Utilisateur Demo',
        'email' => 'utilisateur@flight.test',
        'password' => 'UserDemo!2026',
        'role' => 'user',
    ],
];

$findUser = $db->prepare('SELECT id FROM utilisateurs WHERE email = :email LIMIT 1');
$insertUser = $db->prepare(
    'INSERT INTO utilisateurs (nom, email, mot_de_passe, role)
     VALUES (:nom, :email, :mot_de_passe, :role)'
);

if (!$db->beginTransaction()) {
    throw new RuntimeException('Impossible de démarrer la transaction de création des utilisateurs.');
}

$inserted = 0;
$skipped = 0;

try {
    foreach ($users as $user) {
        $findUser->execute([':email' => $user['email']]);

        if ($findUser->fetchColumn() !== false) {
            $skipped++;
            continue;
        }

        $passwordHash = password_hash($user['password'], PASSWORD_DEFAULT);
        if ($passwordHash === false) {
            throw new RuntimeException('Impossible de générer le hash du mot de passe.');
        }

        $insertUser->execute([
            ':nom' => $user['nom'],
            ':email' => $user['email'],
            ':mot_de_passe' => $passwordHash,
            ':role' => $user['role'],
        ]);
        $inserted++;
    }

    if (!$db->commit()) {
        throw new RuntimeException('Impossible de valider la création des utilisateurs.');
    }
} catch (Throwable $exception) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }

    throw $exception;
}

printf(
    "Utilisateurs insérés : %d ; déjà présents (ignorés) : %d.\n",
    $inserted,
    $skipped
);
