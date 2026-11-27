<?php

require_once __DIR__ . '/vendor/autoload.php';

$dotenv = Dotenv\Dotenv::createImmutable(
    __DIR__,
    '.env.testing'
);

$dotenv->load();

try {
    $database = new App\Database\DatabaseConnection(
        $_ENV['DB_HOST'],
        $_ENV['DB_PORT'],
        $_ENV['DB_DATABASE'],
        $_ENV['DB_USERNAME'],
        $_ENV['DB_PASSWORD']
    );

    $pdo = $database->getConnection();

    echo "Database connection successful!";

    echo "\nConnected database: ";
    echo $pdo->query("SELECT DATABASE()")->fetchColumn();

} catch (PDOException $e) {
    echo "Database connection failed: " . $e->getMessage();
}