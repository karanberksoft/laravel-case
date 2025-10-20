<?php

namespace ORM;

use PDO;
use PDOException;

class Database
{
    private static ?PDO $connection = null;
    private static array $config = [];

    public static function configure(array $config): void
    {
        self::$config = $config;
        
        self::$connection = null;
    }

    public static function connection(): PDO
    {
        if (self::$connection instanceof PDO) {
            return self::$connection;
        }

        $driver = self::$config['driver'] ?? getenv('DB_CONNECTION') ?: 'sqlite';

        try {
            if ($driver === 'sqlite') {
                $database = self::$config['database'] ?? getenv('DB_DATABASE') ?: ':memory:';
                $dsn = "sqlite:" . $database;
                self::$connection = new PDO($dsn);
            } elseif ($driver === 'mysql') {
                $host = self::$config['host'] ?? getenv('DB_HOST') ?: '127.0.0.1';
                $port = self::$config['port'] ?? getenv('DB_PORT') ?: '3306';
                $database = self::$config['database'] ?? getenv('DB_DATABASE') ?: '';
                $username = self::$config['username'] ?? getenv('DB_USERNAME') ?: 'root';
                $password = self::$config['password'] ?? getenv('DB_PASSWORD') ?: '';
                $charset = self::$config['charset'] ?? 'utf8mb4';
                $dsn = "mysql:host={$host};port={$port};dbname={$database};charset={$charset}";
                self::$connection = new PDO($dsn, $username, $password, [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                ]);
            } else {
                throw new PDOException("Unsupported DB driver: {$driver}");
            }

            
            self::$connection->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            self::$connection->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            throw new PDOException('Database connection failed: ' . $e->getMessage(), (int)$e->getCode());
        }

        return self::$connection;
    }

    public static function beginTransaction(): void
    {
        self::connection()->beginTransaction();
    }

    public static function commit(): void
    {
        self::connection()->commit();
    }

    public static function rollBack(): void
    {
        self::connection()->rollBack();
    }
}


