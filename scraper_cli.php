<?php

require_once __DIR__ . '/bootstrap.php';

$lockFile = __DIR__ .'/storage/scraper.lock';

$lockHandle=fopen($lockFile,'c');

if($lockHandle === false){
    exit("Error :unable to open scraper lock file.\n");
}

if(!flock($lockHandle, LOCK_EX | LOCK_NB)){
    fclose($lockHandle);
    exit("Another CLI scraper is already running\n");
}

$stopFile = __DIR__ . '/storage/stop-request.txt';

if (file_exists($stopFile) && !unlink($stopFile)) {
    flock($lockHandle, LOCK_UN);
    fclose($lockHandle);

    exit("Error: Unable to remove previous stop request.\n");
}


register_shutdown_function(function() use ($lockHandle){
    flock($lockHandle,LOCK_UN);

    fclose($lockHandle);
});

use App\Repositories\BookRepository;
use App\Database\DatabaseConnection;
use App\Logging\Logger;
use App\Http\HttpClient;
use App\Support\UrlResolver;
use App\Parsers\BookParser;
use App\Repositories\CategoryRepository;
use App\Scrapers\Scraper;
use App\Config\Config;


$options = getopt('', ['pages:', 'all', 'help']);

if (isset($options['help'])) {

    echo "Usage:\n";
    echo "  php scraper_cli.php --pages=5\n";
    echo "  php scraper_cli.php --all\n";
    echo "  php scraper_cli.php --help\n";

    exit(0);
}

if (isset($options['pages']) && isset($options['all'])) {
    exit("Error: Use either --pages or --all, not both.\n");
}

if (!isset($options['pages']) && !isset($options['all'])) {
    exit("Error: Specify --pages=N or --all.\n");
}

if (isset($options['all'])) {
    $maxPages = null;
} else {

    $maxPages = filter_var( $options['pages'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

    if ($maxPages === false) {
        exit("Error: Pages must be a positive integer.\n");
    }
}

echo "Requested pages: " . ($maxPages ?? 'ALL') . "\n";


$logger = new Logger(__DIR__ . '/logs/scraper.log');

$baseUrl = Config::BASE_URL;

$db = new DatabaseConnection(
    $_ENV['DB_HOST'],
    $_ENV['DB_PORT'],
    $_ENV['DB_DATABASE'],
    $_ENV['DB_USERNAME'],
    $_ENV['DB_PASSWORD']
);

$pdo = $db->getConnection();

$httpClient = new HttpClient($logger);

$urlResolver = new UrlResolver($baseUrl);

$bookParser = new BookParser();

$categoryRepository = new CategoryRepository($pdo);

$bookRepository = new BookRepository($pdo);

$scraper = new Scraper(
    $logger,
    $httpClient,
    $bookParser,
    $urlResolver,
    $categoryRepository,
    $bookRepository
);


$scraper->setProgressCallback(function (array $stats) {

    echo "\r\033[K";

    echo sprintf(
        "Pages: %d | Processed: %d | Inserted: %d | Updated: %d | Unchanged: %d | Failed: %d",
        $stats['pagesProcessed'],
        $stats['totalProcessed'],
        $stats['inserted'],
        $stats['updated'],
        $stats['unchanged'],
        $stats['failed']
    );

    flush();
});

$startTime = microtime(true);

try {

    $scraper->scrape($maxPages);

    $stats = $scraper->getStats();

    $duration = round(microtime(true) - $startTime, 2);

    echo "\n\n";
    echo "========== SCRAPING SUMMARY ==========\n";

    echo "Pages processed : {$stats['pagesProcessed']}\n";
    echo "Books processed : {$stats['totalProcessed']}\n";
    echo "Successful      : {$stats['successful']}\n";
    echo "Failed          : {$stats['failed']}\n";
    echo "Inserted        : {$stats['inserted']}\n";
    echo "Updated         : {$stats['updated']}\n";
    echo "Unchanged       : {$stats['unchanged']}\n";
    echo "Save failures   : {$stats['saveFailed']}\n";
    echo "Execution time  : {$duration} seconds\n";

    echo "======================================\n";


    if (!empty($stats['errors'])) {

        echo "\nFailed books:\n";

        foreach ($stats['errors'] as $error) {

            echo "- " . $error['title'] . "\n";
            echo "  Reason: " . $error['message'] . "\n";
        }
    }

    if ($stats['scrapeError'] !== null) {

        echo "\nScraping completed with errors: ";
        echo $stats['scrapeError'] . "\n";

        exit(1);
    } elseif ($stats['stopped']) {

        echo "\nScraping stopped by user.\n";

        exit(2);
    } elseif ($stats['failed'] > 0) {

        echo "\nScraping completed with some failed books.\n";

        exit(1);
    } else {

        echo "\nScraping completed successfully.\n";
    }
} catch (Throwable $e) {

    $duration = round(microtime(true) - $startTime, 2);

    echo "\n\nScraping failed: " . $e->getMessage() . "\n";
    echo "Execution time: {$duration} seconds\n";

    exit(1);
}
