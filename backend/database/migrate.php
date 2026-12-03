<?php

declare(strict_types=1);

use App\Core\Database;

require dirname(__DIR__) . '/vendor/autoload.php';

$pdo = Database::fromEnv();
Database::migrate($pdo);
echo 'Migrated (' . Database::driver($pdo) . ").\n";
