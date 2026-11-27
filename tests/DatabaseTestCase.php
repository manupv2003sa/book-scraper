<?php

namespace Tests;

use App\Database\DatabaseConnection;
use App\Models\Book;
use Dotenv\Dotenv;
use PDO;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use RuntimeException;

/**
 * Base class for every test that touches the database.
 *
 * - Connects to the TEST database (.env.testing), never the real one.
 * - Empties the tables before each test so tests don't affect each other.
 */
abstract class DatabaseTestCase extends TestCase
{
    protected static ?PDO $pdo = null;

    
public static function setUpBeforeClass(): void
{
    if (self::$pdo !== null) {
        return;
    }

    $dotenv = Dotenv::createImmutable(__DIR__ . '/..', '.env.testing');
    $dotenv->load();

    // Validate required environment variables.
    $requiredVariables = [
        'DB_HOST',
        'DB_PORT',
        'DB_DATABASE',
        'DB_USERNAME',
        'DB_PASSWORD',
    ];

    foreach ($requiredVariables as $variable) {
        if (!isset($_ENV[$variable])) {
            throw new RuntimeException(
                "Missing required testing environment variable: {$variable}"
            );
        }
    }

    // Allow only the dedicated testing database.
    if ($_ENV['DB_DATABASE'] !== 'book_scraper_test') {
        throw new RuntimeException(
            'Refusing to run tests: Only book_scraper_test is allowed.'
        );
    }

    $database = new DatabaseConnection(
        $_ENV['DB_HOST'],
        $_ENV['DB_PORT'],
        $_ENV['DB_DATABASE'],
        $_ENV['DB_USERNAME'],
        $_ENV['DB_PASSWORD']
    );

    $pdo = $database->getConnection();

    // Verify the actual connected database.
    $connectedDatabase = $pdo->query('SELECT DATABASE()')->fetchColumn();

    if ($connectedDatabase !== 'book_scraper_test') {
        throw new RuntimeException(
            'Refusing to run tests: Connected to an unexpected database.'
        );
    }

    self::$pdo = $pdo;
}


   
protected function setUp(): void
{
    parent::setUp();

    try {
        self::$pdo->exec('SET FOREIGN_KEY_CHECKS = 0');

        self::$pdo->exec('TRUNCATE TABLE books');
        self::$pdo->exec('TRUNCATE TABLE categories');
    } finally {
        self::$pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
    }
}

    protected function makeBook(array $overrides = []): Book
    {
        $data = array_merge([
            'upc'          => 'UPC-001',
            'title'        => 'Test Book',
            'price'        => '10.00',
            'availability' => 'In stock',
            'rating'       => 3,
            'imageUrl'     => 'media/image.jpg',
            'productUrl'   => 'catalogue/test-book_1/index.html',
            'productType'  => 'Books',
            'priceExclTax' => '10.00',
            'priceInclTax' => '12.00',
            'tax'          => '2.00',
            'numReviews'   => 5,
            'description'  => 'A test book description.',
            'categoryId'   => null,
        ], $overrides);

        $reflection = new ReflectionClass(Book::class);
        $book = $reflection->newInstanceWithoutConstructor();

        foreach ($data as $property => $value) {
            $reflection->getProperty($property)->setValue($book, $value);
        }

        return $book;
    }
}
