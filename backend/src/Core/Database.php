<?php

declare(strict_types=1);

namespace App\Core;

use PDO;

/**
 * Creates the PDO connection (SQLite by default, MySQL via DB_DSN) and runs the schema.
 */
final class Database
{
    public static function connect(string $dsn, ?string $user = null, ?string $password = null): PDO
    {
        $pdo = new PDO($dsn, $user, $password, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);

        if (self::driver($pdo) === 'sqlite') {
            $pdo->exec('PRAGMA foreign_keys = ON');
        }
        return $pdo;
    }

    public static function fromEnv(): PDO
    {
        $dsn = getenv('DB_DSN') ?: 'sqlite:' . dirname(__DIR__, 2) . '/database/jobtrack.sqlite';
        return self::connect($dsn, getenv('DB_USER') ?: null, getenv('DB_PASSWORD') ?: null);
    }

    public static function migrate(PDO $pdo): void
    {
        $file = dirname(__DIR__, 2) . '/database/schema.' . (self::driver($pdo) === 'mysql' ? 'mysql' : 'sqlite') . '.sql';
        $sql = file_get_contents($file);
        if ($sql === false) {
            throw new \RuntimeException("Cannot read schema file: $file");
        }
        foreach (array_filter(array_map('trim', explode(';', $sql))) as $statement) {
            $pdo->exec($statement);
        }
    }

    public static function driver(PDO $pdo): string
    {
        return (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    }
}
