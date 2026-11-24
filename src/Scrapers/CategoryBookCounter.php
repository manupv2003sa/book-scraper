<?php

namespace App\Scrapers;

use App\Http\HttpClient;
use App\Parsers\BookParser;
use App\Support\UrlResolver;
use RuntimeException;

class CategoryBookCounter
{
    private HttpClient $httpClient;
    private BookParser $bookParser;
    private UrlResolver $urlResolver;

    public function __construct(
        HttpClient $httpClient,
        BookParser $bookParser,
        UrlResolver $urlResolver
    ) {
        $this->httpClient = $httpClient;
        $this->bookParser = $bookParser;
        $this->urlResolver = $urlResolver;
    }

    public function countBooks(string $categoryUrl): int
    {
        $totalBooks = 0;
        $currentUrl = $categoryUrl;

        // Prevent visiting the same page repeatedly.
        $visitedPages = [];

        while ($currentUrl !== null) {

            // Check for pagination loops.
            if (isset($visitedPages[$currentUrl])) {
                throw new RuntimeException(
                    'Pagination loop detected: ' . $currentUrl
                );
            }

            $visitedPages[$currentUrl] = true;

            // Fetch current category page.
            $response = $this->httpClient->get(
                $currentUrl
            );

            $html = $response->getBody();

            // Extract actual book listings.
            $books = $this->bookParser->parseListing(
                $html
            );

            // Count books on current page.
            $totalBooks += count($books);

            // Find next pagination URL.
            $nextPageUrl = $this->bookParser->getNextPageUrl(
                $html
            );

            // Stop when no next page exists.
            if (empty($nextPageUrl)) {
                break;
            }

            // Resolve next page URL.
            $currentUrl = $this->urlResolver->resolve(
                $nextPageUrl,
                $currentUrl
            );
        }

        return $totalBooks;
    }
}
