
<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

use App\Repositories\BookRepository;
use App\Database\DatabaseConnection;
use App\Logging\Logger;
use App\Http\HttpClient;
use App\Support\UrlResolver;
use App\Parsers\BookParser;
use App\Repositories\CategoryRepository;
use App\Scrapers\Scraper;

require_once __DIR__ . '/../bootstrap.php';

$logger = new Logger(__DIR__ . '/../logs/scraper.log');

set_time_limit(1800);

$baseUrl = 'https://books.toscrape.com/';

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
$bookrepository = new BookRepository($pdo);

$scraper = new Scraper(
    $logger,
    $httpClient,
    $bookParser,
    $urlResolver,
    $categoryRepository,
    $bookrepository
);

$progressFile = __DIR__ . '/scrape-progress.json';
$stopFile = dirname(__DIR__) . '/storage/stop-request.txt';


// ==========================================
// GET: Return current scraping progress
// ==========================================

if ($_SERVER['REQUEST_METHOD'] === 'GET') {

    header('Content-Type: application/json');

    if (!file_exists($progressFile)) {

        echo json_encode([
            'status' => 'idle',
            'totalBooksExpected' => 0,
            'totalProcessed' => 0,
            'successful' => 0,
            'failed' => 0,
            'pagesProcessed' => 0,
            'inserted' => 0,
            'updated' => 0,
            'unchanged' => 0,
            'saveFailed' => 0,
            'errors' => [],
            'scrapeError' => null,
        ]);

        exit;
    }

    $content = file_get_contents($progressFile);

    if ($content === false) {

        http_response_code(500);

        echo json_encode([
            'status' => 'error',
            'message' => 'Unable to read scraping progress file'
        ]);

        exit;
    }

    echo $content;
    exit;
}


// ==========================================
// Validate HTTP method
// ==========================================

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {

    header('Content-Type: application/json');

    http_response_code(405);

    echo json_encode([
        'success' => false,
        'message' => 'Method Not Allowed'
    ]);

    exit;
}


// ==========================================
// Determine scraping mode
// ==========================================

$mode = $_POST['mode'] ?? 'pages';

if ($mode === 'pages') {

    $scrapeAll = isset($_POST['scrape_all'])
        && $_POST['scrape_all'] === '1';

    if ($scrapeAll) {

        $pages = null;

    } else {

        $pages = filter_input(
            INPUT_POST,
            'pages',
            FILTER_VALIDATE_INT
        );

        if ($pages === false || $pages === null || $pages < 1) {

            http_response_code(400);

            echo json_encode([
                'success' => false,
                'message' => 'Invalid page count'
            ]);

            exit;
        }
    }

} elseif ($mode === 'category') {

    $categoryId = filter_input(
        INPUT_POST,
        'category',
        FILTER_VALIDATE_INT
    );

    if ($categoryId === false || $categoryId === null || $categoryId < 1) {

        http_response_code(400);

        echo json_encode([
            'success' => false,
            'message' => 'Please select a valid category'
        ]);

        exit;
    }

} else {

    http_response_code(400);

    echo json_encode([
        'success' => false,
        'message' => 'Invalid scraping mode'
    ]);

    exit;
}


// ==========================================
// Initialize current scraping run
// ==========================================

$runId = preg_replace(
    '/[^A-Za-z0-9_-]/',
    '',
    $_POST['run_id'] ?? ''
);

if ($runId === '') {

    http_response_code(400);

    echo json_encode([
        'success' => false,
        'message' => 'Missing or invalid run ID'
    ]);

    exit;
}


// Determine expected books

if ($mode === 'category') {

    $totalBooksExpected = null;

} else {

    $totalBooksExpected = $pages !== null
        ? $pages * 20
        : 0;
}


// Clear previous stop request

if (file_exists($stopFile)) {
    unlink($stopFile);
}


// Initialize progress immediately

file_put_contents(
    $progressFile,
    json_encode([
        'status' => 'running',
        'runId' => $runId,
        'totalBooksExpected' => $totalBooksExpected,
        'totalProcessed' => 0,
        'successful' => 0,
        'failed' => 0,
        'pagesProcessed' => 0,
        'inserted' => 0,
        'updated' => 0,
        'unchanged' => 0,
        'saveFailed' => 0,
        'errors' => [],
        'scrapeError' => null,
    ], JSON_PRETTY_PRINT),
    LOCK_EX
);


// ==========================================
// Progress callback
// ==========================================

$scraper->setProgressCallback(
    function (array $stats) use (
        $progressFile,
        $totalBooksExpected,
        $runId
    ) {

        $progress = array_merge([

            'status' => 'running',
            'runId' => $runId,
            'totalBooksExpected' => $totalBooksExpected,

        ], $stats);

        file_put_contents(
            $progressFile,
            json_encode($progress, JSON_PRETTY_PRINT),
            LOCK_EX
        );
    }
);


// Execute scraping

try {

    // --------------------------------------
    // Category mode: Fetch category URLs
    // --------------------------------------

    if ($mode === 'category') {

// Fetch categories from website
$categories = $scraper->scrapeCategories();

// Check whether scraping was stopped
if (!$scraper->getStats()['stopped']) {

    // Save categories and their URLs
    foreach ($categories as $item) {

        $id = $categoryRepository->findOrCreate(
            $item['name']
        );

        $url = $urlResolver->resolve(
            $item['url'],
            $baseUrl
        );

        $categoryRepository->updateUrl(
            $id,
            $url
        );
    }
}

        // Find selected category
        $category = $categoryRepository->findById(
            $categoryId
        );

        if (!$category) {

            throw new RuntimeException(
                'Selected category was not found'
            );
        }

        $categoryUrl = $category['url'];

        if (empty($categoryUrl)) {

            throw new RuntimeException(
                'Category URL is not available'
            );
        }
    }


    // --------------------------------------
    // Start scraping
    // --------------------------------------

if (!$scraper->getStats()['stopped']) {

    if ($mode === 'pages') {

        $scraper->scrape($pages);

    } elseif ($mode === 'category') {

        $scraper->scrape(null, $categoryUrl);
    }
}

    // --------------------------------------
    // Get final scraping statistics
    // --------------------------------------

    $stats = $scraper->getStats();


    // --------------------------------------
    // Prepare final report
    // --------------------------------------

    $report = [

        'status' => $stats['scrapeError'] !== null
            ? 'error'
            : ($stats['stopped'] ? 'stopped' : 'completed'),

        'runId' => $runId,

        'totalBooksExpected' => $totalBooksExpected,

        'totalProcessed' => $stats['totalProcessed'],
        'successful' => $stats['successful'],
        'failed' => $stats['failed'],
        'pagesProcessed' => $stats['pagesProcessed'],

        'inserted' => $stats['inserted'],
        'updated' => $stats['updated'],
        'unchanged' => $stats['unchanged'],
        'saveFailed' => $stats['saveFailed'],

        'errors' => $stats['errors'],
        'scrapeError' => $stats['scrapeError'],
    ];


    // --------------------------------------
    // Save final progress
    // --------------------------------------

    file_put_contents(
        $progressFile,
        json_encode($report, JSON_PRETTY_PRINT),
        LOCK_EX
    );


    // Remove stop request file
    if (file_exists($stopFile)) {
        unlink($stopFile);
    }


    // --------------------------------------
    // Return final response
    // --------------------------------------

    echo json_encode([

        'success' => $report['status'] !== 'error',

        'status' => $report['status'],

        'message' => match ($report['status']) {

            'error' => 'Scraping failed while processing a catalogue page',

            'stopped' => 'Scraping stopped successfully',

            default => 'Scraping completed'
        }

    ]);

    exit;


} catch (Throwable $e) {

    $logger->error(
        'Scraping execution failed: ' . $e->getMessage()
    );

    http_response_code(500);


    // --------------------------------------
    // Prepare error report
    // --------------------------------------

    $errorReport = [

        'status' => 'error',

        'runId' => $runId,

        'totalBooksExpected' => $totalBooksExpected,

        'totalProcessed' => 0,
        'successful' => 0,
        'failed' => 0,
        'pagesProcessed' => 0,

        'inserted' => 0,
        'updated' => 0,
        'unchanged' => 0,
        'saveFailed' => 0,

        'errors' => [],

        'scrapeError' => $e->getMessage()

    ];


    // Save error progress

    file_put_contents(
        $progressFile,
        json_encode($errorReport, JSON_PRETTY_PRINT),
        LOCK_EX
    );


    // Remove stop request file
    if (file_exists($stopFile)) {
        unlink($stopFile);
    }


    echo json_encode([

        'success' => false,

        'status' => 'error',

        'message' => $e->getMessage()

    ]);

    exit;
}
