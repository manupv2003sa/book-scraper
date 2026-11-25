# Book Scraper

A PHP application that scrapes book catalogue and product information from [Books to Scrape](https://books.toscrape.com/), then stores the collected data in a MySQL database.

The project includes a browser-based dashboard for running scraping jobs and monitoring their progress. It is built with PHP, object-oriented programming, Composer autoloading, PDO, and PHPUnit.

## Features

- Scrape a selected number of catalogue pages.
- Scrape all available catalogue pages.
- Scrape books from a selected category.
- Read catalogue and individual product pages.
- Extract book information such as title, price, availability, rating, image URL, product URL, UPC, product type, tax details, review count, description, and category.
- Resolve relative product, image, and pagination URLs.
- Store books and categories in MySQL.
- Avoid duplicate book records using the book UPC.
- Track insert, update, unchanged, and save-failure results.
- Display scraping progress and processing statistics in the browser.
- Request that an active scraping job stop.
- Log scraping activity and errors.
- Unit-test parsing and application components with PHPUnit.

> The scraper targets the Books to Scrape demo website. Changes to that website's HTML structure may require parser updates.

## Tech Stack

| Technology | Purpose |
|---|---|
| PHP 8.5.12 | Application language (development environment) |
| Composer | Dependency management and PSR-4 autoloading |
| MySQL | Persistent book and category storage |
| PDO | Database access |
| PHPUnit 13.4.8 | Automated tests (development environment) |
| Bootstrap 5.3.3 | Browser interface styling |
| JavaScript | Browser-side scraping controls and progress updates |
| XAMPP | Local Apache and MySQL development environment |

## Requirements

- PHP 8.5 or a compatible version supported by the installed dependencies
- Composer
- MySQL or MariaDB
- Apache (or another PHP-capable web server)
- PHP extensions required by the project, including PDO MySQL, cURL, and DOM
- Internet access to reach Books to Scrape

Check your PHP version and enabled extensions:

```bash
php -v
php -m
```

## Installation

### 1. Clone the repository

```bash
git clone https://github.com/manupv/book-scraper.git
cd book-scraper
```

If you are using XAMPP on Windows, the project can be placed under:

```text
C:\xampp\htdocs\book-scraper
```

### 2. Install Composer dependencies

```bash
composer install
```

This installs the packages recorded in `composer.lock` and generates the Composer autoloader.

### 3. Configure environment variables

Create a `.env` file in the project root. Use the project's `.env.example` as a reference if it is present.

Example database configuration:

```dotenv
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=book_scraper
DB_USERNAME=root
DB_PASSWORD=
```

Update the values to match your local MySQL configuration.

**Do not commit `.env` to Git.** It may contain database credentials. Keep `.env.example` free of real passwords and secrets.

### 4. Create the database

Create a MySQL database named `book_scraper` (or use the database name configured in `.env`).

The database must contain the tables and columns expected by the project's `BookRepository` and `CategoryRepository`. Use the SQL schema supplied with the project, if available. If no schema file is included, the schema must be created to match those repositories before running the application.

### 5. Run the application

With XAMPP:

1. Start Apache and MySQL from the XAMPP Control Panel.
2. Place the project in `C:\xampp\htdocs\book-scraper`.
3. Open the application in your browser using the project's public entry point. For a standard XAMPP setup this is:

```text
http://localhost/book-scraper/public/
```

If your Apache virtual host or document root is configured differently, use the corresponding URL. The web server's document root should point to the project's `public` directory where practical.

## Using the Scraper

From the browser dashboard:

1. Open the application.
2. Choose the scraping mode.
3. For a page-based scrape, enter a valid page count or choose the scrape-all option.
4. For a category scrape, select a category.
5. Start scraping.
6. Monitor the progress and processing statistics.
7. Use the stop control if you need to request that the active scrape stop.

The dashboard's progress information distinguishes scraping outcomes and database persistence outcomes. Depending on the selected mode, the displayed statistics include expected books, processed books, successful and failed books, pages processed, inserted, updated, unchanged, and save-failed counts.

A stop request asks the running scraper to stop; it does not undo books that have already been saved.

## Running Tests

Run the test suite from the project root:

```bash
composer test
```

Or run PHPUnit directly:

```bash
vendor/bin/phpunit
```

The parser unit tests use HTML input and do not need to make live HTTP requests. Keep database integration tests isolated from your normal development database.

A previously verified parser test run in the development environment completed with:

```text
OK (8 tests, 36 assertions)
```

That result describes the test run at that point in development; run the commands above to verify the current checkout.

## Project Structure

The following is a high-level guide to the main areas of the application. Exact filenames may vary as the project evolves.

```text
book-scraper/
├── bin/                  # Command-line entry points, if configured
├── public/               # Browser-accessible application
│   ├── index.php         # Dashboard
│   ├── scrape.php        # Browser scraping endpoint and progress response
│   └── ...               # Other pages and browser assets
├── src/
│   ├── Database/         # Database connection
│   ├── Http/              # HTTP client
│   ├── Logging/           # Application logging
│   ├── Models/            # Book data models
│   ├── Parsers/           # Catalogue and product HTML parsing
│   ├── Repositories/      # Book and category database operations
│   ├── Scrapers/          # Scraping workflow and category book counter
│   └── Support/           # URL and other support utilities
├── tests/                 # PHPUnit tests
├── storage/               # Runtime files, including stop requests
├── logs/                  # Application logs
├── vendor/                # Composer dependencies (generated)
├── bootstrap.php          # Application bootstrap
├── composer.json
├── composer.lock
└── phpunit.xml
```

## How It Works

At a high level, the scraping workflow is:

1. The browser sends a scraping request with the selected mode and options.
2. The application validates the request.
3. The scraper requests a catalogue page through the HTTP client.
4. The parser extracts book summaries from the catalogue HTML.
5. The scraper requests each book's product page.
6. The parser extracts the detailed product information.
7. Relative product and image URLs are resolved.
8. The category repository finds or creates the category.
9. The book repository inserts a new book or updates an existing record.
10. The scraper records success, failure, and persistence statistics.
11. The browser retrieves progress information and updates the dashboard.

The scraper, parser, HTTP client, URL resolver, and repositories have separate responsibilities so that scraping logic is not duplicated in the browser endpoint.

## Logging and Runtime Files

- Scraping logs are written under `logs/` (the current browser endpoint configures `logs/scraper.log`).
- Browser progress is communicated through the scrape endpoint and its progress data file.
- A stop-request file under `storage/` is used by the browser stop workflow.

These are runtime files. Ensure the web-server process has the required write permissions, and do not commit generated logs or temporary runtime state.

## Development Notes

- Application classes use the `App\` namespace and Composer PSR-4 autoloading.
- Database access is handled through PDO and repository classes.
- Money values should remain strings/decimal values rather than binary floating-point values.
- Book UPC is used to identify an existing book and prevent duplicate records.
- Keep credentials in `.env`, not in source code.
- Do not commit `vendor/`, generated logs, temporary files, or runtime stop/progress files.
- Commit `composer.lock` so dependency versions remain reproducible.

## Troubleshooting

**Composer reports a missing PHP extension**

Enable the required extension in the PHP configuration used by your terminal and web server, then restart Apache if necessary.

**Database connection fails**

Check that MySQL is running and that `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, and `DB_PASSWORD` in `.env` match your local setup.

**The dashboard cannot write progress or log files**

Check that the web-server user has write permission for the relevant runtime directories and files.

**The scraper stops finding books or details**

The source website may have changed its HTML. Review the parser selectors against the current catalogue and product page markup.

**Tests pass in the terminal but fail in the browser**

The command-line PHP configuration and Apache PHP configuration may load different `php.ini` files or extensions. Check both environments.

## Acknowledgements

- Data source: [Books to Scrape](https://books.toscrape.com/)
- UI framework: [Bootstrap](https://getbootstrap.com/)
- Test framework: [PHPUnit](https://phpunit.de/)

## License

Add the project's chosen license here before distributing the repository. No license is assumed by this README.
