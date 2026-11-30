<?php
require_once __DIR__ . '/../vendor/autoload.php';

use App\Database\DatabaseConnection;
use App\Repositories\BookRepository;
use App\Repositories\CategoryRepository;
use App\Scrapers\CategoryBookCounter;

use App\Parsers\BookParser;
use App\Http\HttpClient;
use App\Support\UrlResolver;
use App\Logging\Logger;
use App\Scrapers\Scraper;
use App\Config\Config;
use App\Scrapers\TotalBookCount;
require_once __DIR__ . '/../bootstrap.php';

// Database connection
$database = new DatabaseConnection(
    $_ENV['DB_HOST'],
    $_ENV['DB_PORT'],
    $_ENV['DB_DATABASE'],
    $_ENV['DB_USERNAME'],
    $_ENV['DB_PASSWORD']
);


try {
    $pdo = $database->getConnection();
} catch (PDOException $e) {
    error_log($e->getMessage());

    http_response_code(503);

    $errorMessage = $database->getErrorMessage($e);

  
    require __DIR__ . '/errors/database.php';

    exit;
}

$logger = new Logger(__DIR__ . '/../logs/scraper.log');

$baseUrl = Config::BASE_URL;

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


$categoryBookCount = new CategoryBookCounter($httpClient, $bookParser, $urlResolver);
$totalBookCount = new TotalBookCount( $httpClient, $bookParser, $urlResolver );


$categories = $categoryRepository->findAll();

$needsInitialization = empty($categories);

foreach ($categories as $category) {
    if (empty($category['url'])) {
        $needsInitialization = true;
        break;
    }
}

if ($needsInitialization) {
    // Fetch categories from the website
    $scrapedCategories = $scraper->scrapeCategories();

    // Save categories and their URLs
    foreach ($scrapedCategories as $item) {

        $id = $categoryRepository->findOrCreate($item['name']);

        $url = $urlResolver->resolve($item['url'], $baseUrl);

        $categoryRepository->updateUrl($id, $url);
    }

    // Fetch updated categories
    $categories = $categoryRepository->findAll();
}



// Get existing books
$books = $bookRepository->findAll();

$totalBooks = count($books);

// Page title
$pageTitle = 'Dashboard';

// Handle expected books AJAX request
if (
    isset($_GET['action']) &&
    $_GET['action'] === 'expected_books'
) {
    header('Content-Type: application/json');

    try {
        $categoryId = (int) ($_GET['category_id'] ?? 0);
        $category = $categoryRepository->findById($categoryId);
        $categoryUrl = $category['url'] ?? null;

        // Count books from website
        $totalBooksExpected = !empty($categoryUrl)
            ? $categoryBookCount->countBooks($categoryUrl)
            : 0;

        echo json_encode([
            'success' => true,
            'expectedBooks' => $totalBooksExpected
        ]);
    } catch (\Throwable $e) {
        http_response_code(500);
        echo json_encode([
            'success' => false,
            'message' => $e->getMessage()
        ]);
    }
    exit;
}


// Handle expected books request for Scrape All
if (
    isset($_GET['action']) &&
    $_GET['action'] === 'expected_all_books'
) {
    header('Content-Type: application/json');

    try {
        $catalogueUrl = $baseUrl . 'catalogue/page-1.html';

        $expectedBooks = $totalBookCount->calculate($catalogueUrl);

        echo json_encode([
            'success' => true,
            'expectedBooks' => $expectedBooks
        ]);

    } catch (\Throwable $e) {
        http_response_code(500);

        echo json_encode([
            'success' => false,
            'message' => $e->getMessage()
        ]);
    }

    exit;
}

ob_start();

?>

<html>

<body>
    <div class="container py-5">

        <div class="row g-4 align-items-start">

            <!-- Left Column: Dashboard and Database Overview -->
            <div class="col-lg-4">

                <!-- Dashboard Heading -->
                <div class="mb-4">
                    <h2 class="fw-bold">Dashboard</h2>
                    <p class="text-muted">
                        Manage your book scraping activities and database.
                    </p>
                </div>

                <!-- Total Books Card -->
                <div class="card shadow-sm border-0" style="min-height: 235px;">
                    <div class="card-body p-4">

                        <h6 class="text-muted">Total Books Stored</h6>

                        <h2 class="fw-bold" id="total-books">
                            <?= $totalBooks ?>
                        </h2>

                        <p class="text-muted mb-0">
                            Books available in database
                        </p>

                    </div>

                </div>

            </div>


            <!-- Right Column: Scraping Section -->

            <!-- Right Column: Scraping Section -->
            <div class="col-lg-8">
                <div class="card shadow-sm border-0">
                    <div class="card-body p-4">

                        <h4 class="mb-4">Start Scraping</h4>

                        <form id="scrapeForm">

                            <div class="row g-3">

                                <!-- Page-Based Scraping -->
                                <div class="col-md-6">
                                    <div class="border rounded p-3 h-100" id="pageMode"
                                        role="button">

                                        <h5>Page-Based Scraping</h5>
                                        <p class="text-muted">Scrape books from main catalogue.</p>

                                        <div class="mb-3">
                                            <label for="pages" class="form-label">Number of pages</label>
                                            <input type="number" class="form-control"
                                                id="pages" name="pages" min="1" value="5" required>


                                        </div>

                                        <div class="form-check">
                                            <input type="checkbox" class="form-check-input"
                                                id="scrape_all" name="scrape_all" value="1">
                                            <label class="form-check-label" for="scrape_all">
                                                Scrape all available pages
                                            </label>
                                        </div>

                                    </div>
                                </div>

                                <!-- Category-Based Scraping -->
                                <div class="col-md-6">
                                    <div class="border rounded p-3 h-100" id="categoryMode"
                                        role="button">

                                        <h5>Category-Based Scraping</h5>
                                        <p class="text-muted">Scrape books from a selected category.</p>

                                        <div class="mb-3">
                                            <label for="category" class="form-label">Select category</label>
                                            <select class="form-select" id="category"
                                                name="category" disabled>
                                                <option value="">Choose a category</option>
                                                <?php foreach ($categories as $category): ?>

                                                    <option value="<?= (int) $category['id'] ?>">
                                                        <?= htmlspecialchars($category['name']) ?>
                                                    </option>

                                                <?php endforeach; ?>
                                            </select>


                                        </div>

                                    </div>
                                </div>
                                <div class="form-text text-center mt-3">
                                    Expected books:
                                    <strong id="expectedBooks" class="text-primary fs-5"></strong>
                                </div>

                            </div>

                            <!-- Shared Buttons -->
                            <div class="d-flex gap-2 mt-4">

                                <button type="submit" class="btn btn-primary flex-grow-1"
                                    id="startButton">
                                    <i class="bi bi-play-circle"></i>
                                    Start Scraping
                                </button>

                                <button type="button" class="btn btn-danger flex-grow-1"
                                    id="stopButton" disabled>
                                    <i class="bi bi-stop-circle"></i>
                                    Stop Scraping
                                </button>

                            </div>

                            <!-- Shared Progress -->
                            <div id="progressSection" class="mt-4 d-none">

                                <h6 id="progressStatus">Scraping in progress...</h6>

                                <div class="progress mb-2" role="progressbar">
                                    <div id="progressBar"
                                        class="progress-bar progress-bar-striped progress-bar-animated"
                                        style="width: 0%">
                                        0%
                                    </div>
                                </div>

                                <p id="progressText" class="text-muted mb-0">
                                    Waiting to start...
                                </p>

                            </div>

                        </form>
                    </div>

                </div>
            </div>


        </div>

    </div>



    <!-- Scraping Report -->
    <div class="row">

        <div class="col-12">

            <div id="scrapingReport" class="card shadow-sm border-0 mt-4 d-none">

                <div class="card-body p-4">

                    <h5 class="mb-4">Scraping Report</h5>


                    <!-- Scraping Statistics -->
                    <div class="row g-3">

                        <div class="col-md-3">

                            <h6 class="text-muted">Expected Books</h6>

                            <h4 id="reportExpected">0</h4>

                        </div>


                        <div class="col-md-3">

                            <h6 class="text-muted">Pages Processed</h6>

                            <h4 id="reportPages">0</h4>

                        </div>


                        <div class="col-md-3">

                            <h6 class="text-muted">Successfully Scraped</h6>

                            <h4 class="text-success" id="reportSuccessful">
                                0
                            </h4>

                        </div>


                        <div class="col-md-3">

                            <h6 class="text-muted">Failed</h6>

                            <h4 class="text-danger" id="reportFailed">
                                0
                            </h4>

                        </div>

                    </div>


                    <hr class="my-4">


                    <!-- Database Saving Report -->
                    <h6 class="mb-3">Database Saving Report</h6>

                    <div class="row g-3">

                        <div class="col-md-3">
                            <p class="mb-1 text-muted">Inserted</p>
                            <h5 id="reportInserted">0</h5>
                        </div>

                        <div class="col-md-3">
                            <p class="mb-1 text-muted">Updated</p>
                            <h5 id="reportUpdated">0</h5>
                        </div>

                        <div class="col-md-3">
                            <p class="mb-1 text-muted">Unchanged</p>
                            <h5 id="reportUnchanged">0</h5>
                        </div>

                        <div class="col-md-3">
                            <p class="mb-1 text-muted">Save Failed</p>
                            <h5 class="text-danger" id="reportSaveFailed">0</h5>
                        </div>

                    </div>


                    <hr class="my-4">


                    <!-- Scraping Errors -->
                    <h6 class="mb-3">Scraping Errors</h6>

                    <div id="reportErrors">
                        No errors.
                    </div>

                </div>

            </div>

        </div>

    </div>

    </div>
<script src="assets/js/scraper.js?v=2" defer></script>
</body>

</html>
<?php

$content = ob_get_clean();

require_once __DIR__ . '/templates/baseLayout.php';
?>