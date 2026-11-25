<?php

namespace Tests\Support;

use Illuminate\Cache\DatabaseStore;
use Illuminate\Cache\Repository;
use Illuminate\Database\Connection;
use Illuminate\Database\MySqlConnection;
use PDO;
use RuntimeException;

final class RateLimitTestDatabase
{
    private const string DATABASE = 'dataella_test';

    private const string CACHE_PREFIX = 'dataella-auth-throttle-tests:';

    private static ?Connection $connection = null;

    public static function verifyDatabaseAndCacheTables(): void
    {
        $connection = self::connection();
        $database = (string) $connection->selectOne('SELECT DATABASE() AS selected_database')->selected_database;

        if ($database !== self::DATABASE) {
            throw new RuntimeException('Las pruebas de concurrencia solo pueden usar dataella_test.');
        }

        $tables = $connection->select(
            "SELECT table_name FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name IN ('cache', 'cache_locks')",
        );
        $tableNames = array_map(fn (object $table): string => $table->table_name, $tables);

        if (! in_array('cache', $tableNames, true) || ! in_array('cache_locks', $tableNames, true)) {
            throw new RuntimeException('dataella_test requiere las tablas cache y cache_locks; no se ejecutan migraciones automáticamente.');
        }
    }

    public static function repository(): Repository
    {
        self::verifyDatabaseAndCacheTables();

        return new Repository(new DatabaseStore(
            self::connection(),
            'cache',
            self::CACHE_PREFIX,
            'cache_locks',
        ));
    }

    private static function connection(): Connection
    {
        if (self::$connection !== null) {
            return self::$connection;
        }

        $pdo = new PDO(
            'mysql:host=127.0.0.1;port=3306;dbname='.self::DATABASE.';charset=utf8mb4',
            'root',
            '',
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
        );
        $database = $pdo->query('SELECT DATABASE()')->fetchColumn();

        if ($database !== self::DATABASE) {
            throw new RuntimeException('Las pruebas de concurrencia solo pueden usar dataella_test.');
        }

        self::$connection = new MySqlConnection($pdo, self::DATABASE);

        return self::$connection;
    }
}
