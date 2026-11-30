<?php

namespace App\Database;

use PDO;
use PDOException;

class DatabaseConnection
{
    private ?PDO $connection = null;

    public function __construct(
        private string $host,
        private string $port,
        private string $database,
        private string $username,
        private string $password
    ) {}
    public function getConnection(): PDO
    {
        if ($this->connection === null) {
            $dsn = "mysql:host={$this->host};port={$this->port};dbname={$this->database};charset=utf8mb4";
            $this->connection = new PDO($dsn, $this->username, $this->password, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            ]);
        }
        return $this->connection;
    }

    public function getErrorMessage(PDOException $e): string
    {
        $code = $e->errorInfo[1] ?? $e->getCode();

        return match ((int) $code) {
            2002    => "Database server is not running. Please start MySQL.",
            1045    => "Database username or password is incorrect.",
            1049    => "Database '{$this->database}' does not exist.",
            default => "Database connection failed.",
        };
    }
}
